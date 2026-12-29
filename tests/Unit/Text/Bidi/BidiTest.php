<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Text\Bidi;

use Papyrus\Text\Bidi\Bidi;
use Papyrus\Tools\BidiConformance;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 4).'/tools/BidiConformance.php';

/** Samples of Unicode's conformance files; tools/bidi-conformance.php runs them in full. */
final class BidiTest extends TestCase
{
    #[DataProvider('files')]
    public function testSampleOfTheConformanceFile(string $name, int $least): void
    {
        [$count, $failures] = BidiConformance::run(dirname(__DIR__, 3).'/fixtures/bidi/'.$name);

        self::assertSame([], array_slice($failures, 0, 5));
        self::assertGreaterThan($least, $count);
    }

    /** @return iterable<string, array{string, int}> */
    public static function files(): iterable
    {
        yield 'classes' => ['BidiTest.sample.txt', 7000];
        yield 'characters' => ['BidiCharacterTest.sample.txt', 1900];
    }

    public function testALongParagraphOfBracketsAndIsolatesIsQuick(): void
    {
        $classes = str_repeat('o', 20000).str_repeat('7', 20000).str_repeat('R', 100).str_repeat('9', 20000);
        $codes = [...array_fill(0, 20000, 0x28), ...array_fill(0, 40100, 0x29)];
        $start = hrtime(true);

        $levels = Bidi::levels($codes, $classes, 0);
        Bidi::order($levels);

        self::assertCount(strlen($classes), $levels);
        self::assertLessThan(5.0, (hrtime(true) - $start) / 1e9);
    }
}
