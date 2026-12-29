<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Text\Bidi;

use Papyrus\Text\Bidi\Bidi;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BidiTest extends TestCase
{
    /** @return iterable<array{'classes'|'characters', string, int}> */
    public static function files(): iterable
    {
        yield ['classes', 'BidiTest', 19_000];
        yield ['characters', 'BidiCharacterTest', 7_600];
    }

    /** @param 'classes'|'characters' $method */
    #[DataProvider('files')]
    public function testUnicodeConformanceCases(string $method, string $name, int $least): void
    {
        $lines = gzfile(dirname(__DIR__, 3)."/fixtures/bidi/$name.txt.gz") ?: [];
        [$count, $failed] = Conformance::$method(array_map(static fn (string $line): string => rtrim($line, "\n"), $lines));

        self::assertGreaterThan($least, $count);
        self::assertSame([], array_slice($failed, 0, 5));
    }

    public function testOnlyRightToLeftTextNeedsTheAlgorithm(): void
    {
        self::assertFalse(Bidi::needed('Ünicode “quotes” – Ελλάδα हिन्दी 漢字 €'));
        self::assertTrue(Bidi::needed('a א'));
        self::assertTrue(Bidi::needed('a م'));
        self::assertTrue(Bidi::needed("\u{202E}abc"));
    }

    /** @return iterable<string, array{string}> */
    public static function hostile(): iterable
    {
        yield 'nested embeddings' => [str_repeat("\u{202B}\u{202A}", 100_000).'a א'];
        yield 'nested isolates' => [str_repeat("\u{2067}a", 100_000).str_repeat("\u{2069}", 100_000)];
        yield 'nested first strong isolates' => [str_repeat("\u{2068}", 100_000).'א'.str_repeat("\u{2069}", 100_000)];
        yield 'brackets' => [str_repeat('(', 100_000).'א'.str_repeat(')', 100_000).str_repeat('a(א)', 30_000)];
        yield 'brackets and no strong type' => ["\u{202B}".str_repeat('()', 100_000).str_repeat('(a)', 30_000)];
        yield 'terminators' => ['א'.str_repeat('$', 200_000).' '.str_repeat(' ', 100_000).'1'];
        yield 'marks' => ['א'.str_repeat("\u{0651}", 200_000)];
    }

    #[DataProvider('hostile')]
    public function testHostileParagraphsTakeLinearTime(string $text): void
    {
        $brackets = [];
        foreach (mb_str_split($text) as $i => $char) {
            if ($char === '(' || $char === ')') {
                $brackets[$i] = ord($char);
            }
        }
        $started = hrtime(true);
        $classes = Bidi::classes($text);
        $levels = Bidi::levels($classes, 0, $brackets);

        self::assertSame(strlen($classes), strlen($levels));
        self::assertLessThan(10.0, (hrtime(true) - $started) / 1e9);
    }
}
