<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Text\Shaping;

use Papyrus\Text\Shaping\ShapedGlyph;
use Papyrus\Text\Shaping\Shaper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Compares Arabic, Urdu, Persian and Hebrew with the output of HarfBuzz, stored by generate.py. */
final class RtlShaperFixtureTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../../../fixtures/shaping/rtl/';

    private const string FONTS = __DIR__.'/../../../../resources/fonts/';

    #[DataProvider('fonts')]
    public function testShapesAsHarfBuzzDoes(string $name, int $atLeast): void
    {
        $shaper = new Shaper((string) file_get_contents(self::FONTS."$name.ttf"));
        $different = [];
        $lines = explode("\n", rtrim((string) gzdecode((string) file_get_contents(self::FIXTURES."$name.txt.gz")), "\n"));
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

    /** @return iterable<string, array{string, int}> */
    public static function fonts(): iterable
    {
        foreach (['NotoNaskhArabic' => 7000, 'NotoNastaliqUrdu' => 1500, 'NotoSansHebrew' => 2500] as $family => $atLeast) {
            foreach (['Regular', 'Bold'] as $style) {
                yield "$family-$style" => ["$family-$style", $atLeast];
            }
        }
    }

    public function testEveryLanguageHasTwoHundredWordsWithAndWithoutMarks(): void
    {
        $texts = [];
        foreach (['NotoNaskhArabic', 'NotoSansHebrew'] as $family) {
            foreach (explode("\n", (string) gzdecode((string) file_get_contents(self::FIXTURES."$family-Regular.txt.gz"))) as $line) {
                $texts[explode("\t", $line)[0]] = true;
            }
        }
        foreach (['arabic', 'urdu', 'persian', 'hebrew'] as $language) {
            $words = array_unique(preg_split('/\s+/', (string) file_get_contents(self::FIXTURES."$language.txt"), -1, PREG_SPLIT_NO_EMPTY) ?: []);
            self::assertGreaterThanOrEqual(200, count($words), $language);
            self::assertSame([], array_values(array_filter($words, static fn (string $word): bool => !isset($texts[$word]))), $language);
        }
    }
}
