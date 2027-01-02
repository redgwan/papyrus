<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Css;

use Papyrus\Budget;
use Papyrus\Css\Token;
use Papyrus\Css\Tokenizer;
use Papyrus\PapyrusException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TokenizerTest extends TestCase
{
    /** @return iterable<string, array{string, string, string, float}> */
    public static function single(): iterable
    {
        yield 'integer' => ['12', 'number', '', 12.0];
        yield 'fraction' => ['.5', 'number', '', 0.5];
        yield 'positive' => ['+3', 'number', '', 3.0];
        yield 'negative fraction' => ['-.5', 'number', '', -0.5];
        yield 'exponent' => ['1e3', 'number', '', 1000.0];
        yield 'negative exponent' => ['25E-2', 'number', '', 0.25];
        yield 'dimension' => ['10PX', 'dimension', 'px', 10.0];
        yield 'em is not an exponent' => ['2em', 'dimension', 'em', 2.0];
        yield 'exponent with unit' => ['1e2px', 'dimension', 'px', 100.0];
        yield 'escaped unit' => ['1\\70x', 'dimension', 'px', 1.0];
        yield 'percentage' => ['-50%', 'percentage', '%', -50.0];
        yield 'double-quoted string' => ['"a\'b"', 'string', "a'b", 0.0];
        yield 'single-quoted string' => ["'a\"b'", 'string', 'a"b', 0.0];
        yield 'string escapes' => ['"\\41 \\"\\\\"', 'string', 'A"\\', 0.0];
        yield 'line continuation' => ["\"a\\\r\nb\"", 'string', 'ab', 0.0];
        yield 'unterminated string at end' => ['"abc', 'string', 'abc', 0.0];
        yield 'backslash at end of string' => ['"abc\\', 'string', 'abc', 0.0];
        yield 'escaped ident' => ['\\31 23', 'ident', '123', 0.0];
        yield 'invalid code point' => ['\\110000', 'ident', "\u{FFFD}", 0.0];
        yield 'custom property name' => ['--Foo', 'ident', '--Foo', 0.0];
        yield 'non-ascii' => ['héllo', 'ident', 'héllo', 0.0];
        yield 'bom' => ["\xEF\xBB\xBFa", 'ident', 'a', 0.0];
        yield 'url' => ['URL(  img/a.png  )', 'url', 'img/a.png', 0.0];
        yield 'url with escaped paren' => ['url(a\\).png)', 'url', 'a).png', 0.0];
        yield 'empty url' => ['url()', 'url', '', 0.0];
        yield 'unterminated url' => ['url(a.png', 'url', 'a.png', 0.0];
        yield 'url with space inside' => ['url(a b)', 'bad-url', '', 0.0];
        yield 'url with paren inside' => ['url(a(b)', 'bad-url', '', 0.0];
        yield 'at keyword' => ['@MEDIA', 'at', 'media', 0.0];
        yield 'hash' => ['#f0f', 'hash', 'f0f', 0.0];
    }

    #[DataProvider('single')]
    public function testSingleToken(string $css, string $type, string $value, float $number): void
    {
        $tokens = Tokenizer::tokenize($css);

        self::assertCount(1, $tokens);
        self::assertSame([$type, $value, $number], [$tokens[0]->type, $tokens[0]->value, $tokens[0]->number]);
    }

    public function testCommentsAreDropped(): void
    {
        self::assertSame(['ident', 'ident'], self::types('a/* { } */b'));
        self::assertSame(['ident'], self::types('a/* never closed'));
        self::assertSame(['ident', 'ws'], self::types('a /*'.str_repeat('*x', 600_000)));
        self::assertSame(['ident'], self::types('a/**/'));
    }

    public function testNewlineEndsAStringAsBad(): void
    {
        self::assertSame(['bad-string', 'ws', 'ident'], self::types("'abc\nd"));
    }

    public function testQuotedUrlIsAFunction(): void
    {
        self::assertSame(['function', 'string', ')'], self::types('url("a.png")'));
    }

    public function testHtmlCommentTokens(): void
    {
        self::assertSame(['cdo', 'ws', 'cdc'], self::types('<!-- -->'));
    }

    public function testLongTokensDoNotExhaustPcre(): void
    {
        $long = str_repeat('a\\\'"', 300_000);
        $tokens = Tokenizer::tokenize("'$long' url(".str_repeat('\\)', 300_000).') '.str_repeat('n', 500_000));

        self::assertSame(['string', 'ws', 'url', 'ws', 'ident'], array_map(static fn (Token $t): string => $t->type, $tokens));
    }

    public function testALongStylesheetAsksForMemoryFirst(): void
    {
        $css = '@font-face{src:url(data:font/otf;base64,'.str_repeat('QUJD', 2_000_000).')}';
        $before = ini_get('memory_limit');
        // What earlier tests freed would otherwise count as room.
        gc_collect_cycles();
        gc_mem_caches();
        // Room for a copy or two, but not for all that one long token takes.
        ini_set('memory_limit', (string) (memory_get_usage(true) + 24_000_000));
        try {
            $this->expectException(PapyrusException::class);
            $this->expectExceptionMessage('memory_limit');
            Budget::run(60, static fn () => Tokenizer::tokenize($css));
        } finally {
            ini_set('memory_limit', (string) $before);
        }
    }

    /** @return list<string> */
    private static function types(string $css): array
    {
        return array_map(static fn (Token $t): string => $t->type, Tokenizer::tokenize($css));
    }
}
