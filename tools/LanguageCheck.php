<?php

declare(strict_types=1);

namespace Papyrus\Tools;

use Papyrus\BookWord;
use Papyrus\PapyrusException;
use Papyrus\Style\CounterFormat;

/** What is wrong with a data file of a language, in words for someone who knows little PHP. */
final class LanguageCheck
{
    /** @return list<string> */
    public static function problems(string $file): array
    {
        $code = (string) file_get_contents($file);
        if (str_starts_with($code, "\u{FEFF}")) {
            return ['the file starts with an invisible "byte order mark": save it as UTF-8 without BOM'];
        }
        if (! str_starts_with($code, '<?php')) {
            return ['the file must begin with <?php, with nothing before it, not even a space or an empty line'];
        }
        try {
            $tokens = \PhpToken::tokenize($code, TOKEN_PARSE);
        } catch (\ParseError $error) {
            return ["PHP cannot read the file: {$error->getMessage()} on line {$error->getLine()}. Look for a missing quote or comma there, or a ' inside a word (type ’ instead)"];
        }
        $doubled = self::doubled(array_values(array_filter($tokens, static fn (\PhpToken $t): bool => ! $t->isIgnorable())));
        if ($doubled !== []) {
            return $doubled;
        }
        $data = require $file;

        return is_array($data) ? self::entries($data) : ['the file gives nothing back: the list must start with "return ["'];
    }

    /**
     * PHP keeps the last of two equal keys without a word.
     *
     * @param  list<\PhpToken>  $tokens
     * @return list<string>
     */
    private static function doubled(array $tokens): array
    {
        $problems = [];
        $seen = [[]];
        foreach ($tokens as $i => $token) {
            if ($token->text === '[') {
                $seen[] = [];
            } elseif ($token->text === ']') {
                array_pop($seen);
            } elseif ($token->is(T_CONSTANT_ENCAPSED_STRING) && ($tokens[$i + 1] ?? null)?->is(T_DOUBLE_ARROW) === true) {
                $key = substr($token->text, 1, -1);
                $level = array_key_last($seen);
                if (isset($seen[$level][$key])) {
                    $problems[] = "\"$key\" is written twice, the second time on line $token->line";
                }
                $seen[$level][$key] = true;
            }
        }

        return $problems;
    }

    /**
     * @param  array<mixed>  $data
     * @return list<string>
     */
    private static function entries(array $data): array
    {
        $problems = [];
        foreach (['name' => 'string', 'native' => 'string', 'checked' => 'boolean', 'digits' => 'string', 'formats' => 'array', 'unsure' => 'array', 'words' => 'array'] as $key => $type) {
            if (! isset($data[$key]) || gettype($data[$key]) !== $type) {
                $problems[] = "\"$key\" is missing or is not a $type";
            }
        }
        foreach (array_diff(array_keys($data), ['name', 'native', 'checked', 'digits', 'formats', 'unsure', 'notes', 'words']) as $key) {
            $problems[] = "\"$key\" is not an entry of a language file";
        }
        $formats = (array) ($data['formats'] ?? []);
        $notes = $data['notes'] ?? [];
        if (! is_array($notes) || array_filter($notes, static fn (mixed $note): bool => ! is_string($note) || str_contains($note, '|')) !== []) {
            $problems[] = '"notes" is a list of short texts without "|"';
        }
        foreach (['digits' => $data['digits'] ?? 'decimal', ...$formats] as $key => $format) {
            try {
                CounterFormat::check(is_string($format) ? $format : '?');
            } catch (PapyrusException) {
                $problems[] = "$key: \"".(is_string($format) ? $format : '?').'" is not a number format';
            }
        }
        foreach ([...array_keys($formats), ...(array) ($data['unsure'] ?? [])] as $key) {
            if (BookWord::tryFrom((string) $key) === null) {
                $problems[] = "formats and unsure: \"$key\" is not a word Papyrus knows";
            }
        }
        foreach ((array) ($data['words'] ?? []) as $key => $entry) {
            $word = BookWord::tryFrom((string) $key);
            if ($word === null) {
                $problems[] = "words: \"$key\" is not a word Papyrus knows";

                continue;
            }
            $texts = (array) $entry;
            $pattern = $texts[is_array($entry) ? 1 : 0] ?? null;
            if (is_array($entry) && (! $word->takesNumber() || count($entry) !== 2)) {
                $problems[] = "words: \"$key\" is a pair; only a word with a number may be [word, pattern]";
            } elseif (! is_string($pattern) || array_filter($texts, static fn (mixed $t): bool => ! is_string($t) || trim($t) !== $t || $t === '') !== []) {
                $problems[] = "words: \"$key\" is empty or starts or ends with a space";
            } elseif (substr_count($pattern, '{n}') !== ($word->takesNumber() ? 1 : 0)) {
                $problems[] = "words: \"$key\" ".($word->takesNumber() ? 'needs {n} once' : 'takes no number');
            } elseif ($word->takesNumber() && ! is_array($entry) && preg_match('/^(\{n\} ?\p{L}[^{}]*|[^{}]*[\p{L}\p{M}] ?\{n\})$/u', $pattern) !== 1) {
                $problems[] = "words: \"$key\": the word cannot be told from the pattern; write ['word', 'pattern']";
            } elseif (class_exists(\Normalizer::class) && ! array_all($texts, static fn (string $t): bool => \Normalizer::isNormalized($t))) {
                $problems[] = "words: \"$key\" is not in the normal form NFC";
            }
        }

        return $problems;
    }
}
