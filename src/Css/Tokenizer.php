<?php

declare(strict_types=1);

namespace Papyrus\Css;

/** Tokenizer following the shape of CSS Syntax Level 3. */
final class Tokenizer
{
    private const string NAME = '(?:--|-?(?:[a-zA-Z_\x80-\xff]|\\\\[^\n]))(?:[\w\x80-\xff-]|\\\\[^\n])*';

    /** @return list<Token> */
    public static function tokenize(string $css): array
    {
        $name = self::NAME;
        $pattern = '~(?<comment>/\*.*?(?:\*/|\z))'
            .'|(?<ws>[ \t\r\n\f]+)'
            .'|(?<string>"(?:\\\\.|[^"\\\\\n])*"|\'(?:\\\\.|[^\'\\\\\n])*\')'
            .'|(?<url>[uU][rR][lL]\([ \t\r\n\f]*[^"\' \t\r\n\f)][^)]*\))'
            .'|(?<num>[+-]?(?:\d+\.\d+|\.\d+|\d+)(?:[eE][+-]?\d+)?)(?<unit>%|'.$name.')?'
            .'|@(?<at>'.$name.')'
            .'|\#(?<hash>(?:[\w\x80-\xff-]|\\\\[^\n])+)'
            .'|(?<func>'.$name.')\('
            .'|(?<ident>'.$name.')'
            .'|(?<delim>.)~s';
        preg_match_all($pattern, $css, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        $tokens = [];
        foreach ($matches as $m) {
            $raw = $m[0];
            $tokens[] = match (true) {
                $m['comment'] !== null => null,
                $m['ws'] !== null => new Token('ws', ' '),
                $m['string'] !== null => new Token('string', $raw, self::unescape(substr($raw, 1, -1))),
                $m['url'] !== null => new Token('url', $raw, self::unescape(trim(substr($raw, 4, -1)))),
                $m['num'] !== null => self::numeric($raw, (float) $m['num'], $m['unit']),
                $m['at'] !== null => new Token('at', $raw, strtolower($m['at'])),
                $m['hash'] !== null => new Token('hash', $raw, self::unescape($m['hash'])),
                $m['func'] !== null => new Token('function', $raw, strtolower($m['func'])),
                $m['ident'] !== null => new Token('ident', $raw, self::unescape($m['ident'])),
                default => new Token($raw, $raw),
            };
        }

        return array_values(array_filter($tokens));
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
            default => new Token('dimension', $raw, strtolower($unit), $number),
        };
    }

    private static function unescape(string $text): string
    {
        if (! str_contains($text, '\\')) {
            return $text;
        }

        return (string) preg_replace_callback(
            '~\\\\(?:([0-9a-fA-F]{1,6})[ \t\r\n\f]?|(\n)|(.))~s',
            static function (array $m): string {
                if ($m[1] !== '') {
                    $code = (int) hexdec($m[1]);

                    return $code === 0 ? "\u{FFFD}" : (mb_chr($code, 'UTF-8') ?: "\u{FFFD}");
                }

                return $m[3] ?? '';
            },
            $text,
        );
    }
}
