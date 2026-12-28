<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Text\Shaping;

use Papyrus\Text\Shaping\ShapedGlyph;
use Papyrus\Text\Shaping\Shaper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Compares with the output of HarfBuzz, stored by the scripts in tests/fixtures/shaping. */
final class ShaperFixtureTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../../fixtures/shaping/';

    private const FONTS = __DIR__.'/../../../../resources/fonts/';

    #[Test]
    #[DataProvider('fonts')]
    public function it_shapes_as_harfbuzz_does(string $font, string $expected, int $atLeast): void
    {
        $shaper = new Shaper((string) file_get_contents($font));
        $different = [];
        $lines = explode("\n", rtrim((string) gzdecode((string) file_get_contents($expected)), "\n"));
        foreach ($lines as $line) {
            [$text, $glyphs] = explode("\t", $line);
            $shaped = implode(' ', array_map(
                static fn (ShapedGlyph $g): string => "$g->gid,$g->cluster,$g->advance,$g->xOffset,$g->yOffset",
                $shaper->shape($text),
            ));
            if ($shaped !== $glyphs) {
                $different[] = "$text\n  expected $glyphs\n  got      $shaped";
            }
        }

        self::assertGreaterThanOrEqual($atLeast, count($lines));
        self::assertSame('', implode("\n", array_slice($different, 0, 10)), count($different).' of '.count($lines).' texts differ');
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function fonts(): iterable
    {
        foreach (['NotoSansBengali', 'NotoSerifBengali'] as $family) {
            foreach (['Regular', 'Bold'] as $style) {
                $name = "$family-$style";
                yield $name => [self::FONTS."$name.ttf", self::FIXTURES."$name.txt.gz", 13_000];
            }
        }
        yield 'all lookup types' => [self::FIXTURES.'LookupTypes.ttf', self::FIXTURES.'LookupTypes.txt.gz', 3000];
    }
}
