<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Budget;
use Papyrus\PapyrusException;

/** Tokenizer following the shape of CSS Syntax Level 3. */
final class Tokenizer
{
    private const string ESCAPE = '\\\\(?:[0-9a-fA-F]{1,6}[ \t\n]?+|[^\n0-9a-fA-F])';

    private const string NAME = '(?:--|-?(?:[a-zA-Z_\x80-\xff]|'.self::ESCAPE.'))(?:[\w\x80-\xff-]++|'.self::ESCAPE.')*+';

    /** Bytes from which a stylesheet's own memory counts */
    private const int LONG = 1 << 20;

    private const int MAX_SHARED = 10_000;

    /**
     * @return list<Token>
     *
     * @throws PapyrusException beyond $maxTokens
     */
    public static function tokenize(string $css, int $maxTokens = PHP_INT_MAX): array
    {
        // Measured: one long url(), such as a font written into the style, is held five times for a moment.
        if (strlen($css) > self::LONG) {
            Budget::need(4 * strlen($css));
        }
        // A name made of escapes costs PCRE a few steps per byte, more than the default limit allows.
        $limit = (string) ini_get('pcre.backtrack_limit');
        ini_set('pcre.backtrack_limit', (string) max((int) $limit, 8 * strlen($css)));
        try {
            return self::scan($css, $maxTokens);
        } finally {
            ini_set('pcre.backtrack_limit', $limit);
        }
    }

    /** @return list<Token> */
    private static function scan(string $css, int $maxTokens): array
    {
        if (str_starts_with($css, "\xEF\xBB\xBF")) {
            $css = substr($css, 3);
        }
        $css = str_replace(["\r\n", "\r", "\f", "\0"], ["\n", "\n", "\n", "\u{FFFD}"], $css);
        $name = self::NAME;
        // Every repetition is possessive, so long tokens cannot exhaust PCRE's limits.
        $pattern = '~\G(?:(?<ws>[ \t\n]++)'
            .'|(?<quote>["\'])(?<text>(?:[^\\\\\n"\']++|\\\\.|(?!\k<quote>)["\'])*+)(?<close>\k<quote>|\\\\?\z)?+'
            .'|(?<cdo><!--)|(?<cdc>-->)'
            .'|[uU][rR][lL]\([ \t\n]*+(?!["\'])(?<url>[^)\\\\]*+(?:\\\\.[^)\\\\]*+)*+)(?:\\\\?\z|\))'
            .'|(?<num>[+-]?(?:\d++(?:\.\d++)?+|\.\d++)(?:[eE][+-]?\d++)?+)(?<unit>%|'.$name.')?+'
            .'|@(?<at>'.$name.')'
            .'|\#(?<hash>(?:[\w\x80-\xff-]++|'.self::ESCAPE.')++)'
            .'|(?<func>'.$name.')\('
            .'|(?<ident>'.$name.')'
            .'|(?<delim>.))~s';

        $tokens = [];
        $shared = [];
        $length = strlen($css);
        $offset = 0;
        for ($step = 0; $offset < $length; $step++) {
            if (($step & 1023) === 0) {
                Budget::check();
                if (count($tokens) > 1000) {
                    // The list doubles when it is full.
                    Budget::need(32 * count($tokens));
                }
            }
            // Comments are skipped by hand: one full of "*" would exhaust PCRE's match limit.
            if (substr_compare($css, '/*', $offset, 2) === 0) {
                $close = strpos($css, '*/', $offset + 2);
                $offset = $close === false ? $length : $close + 2;

                continue;
            }
            if (preg_match($pattern, $css, $m, PREG_UNMATCHED_AS_NULL, $offset) !== 1) {
                throw new PapyrusException('Could not tokenize CSS: '.preg_last_error_msg());
            }
            $raw = $m[0];
            $offset += strlen($raw);
            // Equal source text means an equal token, so short repeats share one object.
            $key = $m['ws'] !== null ? ' ' : $raw;
            $token = $shared[$key] ?? null;
            if ($token === null) {
                $token = match (true) {
                    $m['ws'] !== null => new Token('ws', ' '),
                    $m['quote'] !== null => $m['close'] === null
                        ? new Token('bad-string', $raw)
                        : new Token('string', $raw, self::unescape((string) $m['text'])),
                    $m['cdo'] !== null => new Token('cdo', $raw),
                    $m['cdc'] !== null => new Token('cdc', $raw),
                    $m['url'] !== null => self::url($raw, $m['url']),
                    $m['num'] !== null => self::numeric($raw, (float) $m['num'], $m['unit']),
                    $m['at'] !== null => new Token('at', $raw, strtolower(self::unescape($m['at']))),
                    $m['hash'] !== null => new Token('hash', $raw, self::unescape($m['hash'])),
                    $m['func'] !== null => new Token('function', $raw, strtolower(self::unescape($m['func']))),
                    $m['ident'] !== null => new Token('ident', $raw, self::unescape($m['ident'])),
                    default => new Token($raw, $raw),
                };
                if (strlen($key) <= 32 && $token->type !== 'string' && $token->type !== 'bad-string' && count($shared) < self::MAX_SHARED) {
                    $shared[$key] = $token;
                }
            }
            if (count($tokens) >= $maxTokens) {
                throw new PapyrusException("Stylesheet is too large: more than $maxTokens CSS tokens");
            }
            $tokens[] = $token;
        }

        return $tokens;
    }

    /** @param list<Token> $tokens */
    public static function serialize(array $tokens): string
    {
        // Only whitespace tokens are trimmed: an escaped space at the end belongs to its name.
        return implode('', array_map(static fn (Token $t): string => $t->raw, Parser::trim($tokens)));
    }

    private static function numeric(string $raw, float $number, ?string $unit): Token
    {
        return match ($unit) {
            null => new Token('number', $raw, '', $number),
            '%' => new Token('percentage', $raw, '%', $number),
            default => new Token('dimension', $raw, strtolower(self::unescape($unit)), $number),
        };
    }

    private static function url(string $raw, string $body): Token
    {
        $valid = preg_match('~^((?:[^\\\\ \t\n"\'(\x00-\x08\x0B\x0E-\x1F\x7F]++|'.self::ESCAPE.')*+)[ \t\n]*+$~D', $body, $m);

        return $valid === 1 ? new Token('url', $raw, self::unescape($m[1])) : new Token('bad-url', $raw);
    }

    private static function unescape(string $text): string
    {
        if (! str_contains($text, '\\')) {
            return $text;
        }

        $result = preg_replace_callback(
            '~\\\\(?:([0-9a-fA-F]{1,6})[ \t\n]?|(\n)|(.))~s',
            static function (array $m): string {
                if ($m[1] !== '') {
                    $code = (int) hexdec($m[1]);

                    return $code === 0 ? "\u{FFFD}" : (mb_chr($code, 'UTF-8') ?: "\u{FFFD}");
                }

                return $m[3] ?? '';
            },
            $text,
        );

        return $result ?? throw new PapyrusException('Could not unescape CSS: '.preg_last_error_msg());
    }
}
