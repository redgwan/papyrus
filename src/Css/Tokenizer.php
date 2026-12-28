<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\PapyrusException;

/** Tokenizer following the shape of CSS Syntax Level 3. */
final class Tokenizer
{
    private const string ESCAPE = '\\\\(?:[0-9a-fA-F]{1,6}[ \t\n]?+|[^\n0-9a-fA-F])';

    private const string NAME = '(?:--|-?(?:[a-zA-Z_\x80-\xff]|'.self::ESCAPE.'))(?:[\w\x80-\xff-]++|'.self::ESCAPE.')*+';

    /** @return list<Token> */
    public static function tokenize(string $css): array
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
        while ($offset < $length) {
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
            $tokens[] = match (true) {
                $m['ws'] !== null => $shared[' '] ??= new Token('ws', ' '),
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
                default => $shared[$raw] ??= new Token($raw, $raw),
            };
        }

        return $tokens;
    }

    /** @param list<Token> $tokens */
    public static function serialize(array $tokens): string
    {
        return trim(implode('', array_map(static fn (Token $t): string => $t->raw, $tokens)));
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
