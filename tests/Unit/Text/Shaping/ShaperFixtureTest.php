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
    public function it_shapes_as_harfbuzz_does(string $font, string $expected, int $atLeast, string $hidden = ''): void
    {
        $bytes = (string) file_get_contents($font);
        $bytes = str_ends_with($font, '.gz') ? (string) gzdecode($bytes) : $bytes;
        $shaper = new Shaper($hidden === '' ? $bytes : str_replace($hidden.'2', $hidden.'!', $bytes));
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

    /** @return iterable<string, array{0: string, 1: string, 2: int, 3?: string}> */
    public static function fonts(): iterable
    {
        foreach (['NotoSansBengali', 'NotoSerifBengali'] as $family) {
            foreach (['Regular', 'Bold'] as $style) {
                $name = "$family-$style";
                yield $name => [self::FONTS."$name.ttf", self::FIXTURES."$name.txt.gz", 13_000];
            }
        }
        foreach (['NotoSansDevanagari', 'NotoSerifDevanagari'] as $family) {
            foreach (['Regular', 'Bold'] as $style) {
                $name = "$family-$style";
                yield $name => [self::FONTS."$name.ttf", self::FIXTURES."$name.txt.gz", 9000];
            }
        }
        $name = 'NotoSansDevanagari-Regular';
        yield 'Devanagari of the older specification' => [self::FONTS."$name.ttf", self::FIXTURES."$name-old.txt.gz", 3000, 'dev'];
        foreach (['NotoSansArabic', 'NotoNaskhArabic', 'NotoNastaliqUrdu', 'NotoSansHebrew', 'NotoSerifHebrew'] as $family) {
            foreach (['Regular', 'Bold'] as $style) {
                $name = "$family-$style";
                yield $name => [self::FONTS."$name.ttf", self::FIXTURES."$name.txt.gz", 3100];
            }
        }
        yield 'Urdu in Naskh' => [self::FONTS.'NotoNaskhArabic-Regular.ttf', self::FIXTURES.'NotoNaskhArabic-Regular-Urdu.txt.gz', 3400];
        $others = ['Gurmukhi' => 'gur', 'Gujarati' => 'gjr', 'Oriya' => 'ory', 'Tamil' => 'tml', 'Telugu' => '', 'Kannada' => 'knd', 'Malayalam' => 'mlm'];
        foreach ($others as $script => $tag) {
            $name = self::FIXTURES."NotoSerif$script-Regular";
            yield $script => ["$name.font.gz", "$name.txt.gz", 3500];
            if ($tag !== '') {
                yield "$script of the older specification" => ["$name.font.gz", "$name-old.txt.gz", 1200, $tag];
            }
        }
        yield 'all lookup types' => [self::FIXTURES.'LookupTypes.ttf', self::FIXTURES.'LookupTypes.txt.gz', 3000];
    }
}
