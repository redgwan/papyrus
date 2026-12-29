<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Text\Shaping;

use Papyrus\Text\Shaping\LanguageTags;
use Papyrus\Text\Shaping\ShapedGlyph;
use Papyrus\Text\Shaping\Shaper;
use PHPUnit\Framework\TestCase;

/** The language of a text picks the font's forms for it, as in HarfBuzz; see rtl/languages.py. */
final class LanguageFixtureTest extends TestCase
{
    private const string FIXTURE = __DIR__.'/../../../fixtures/shaping/rtl/languages.txt.gz';

    private const string FONTS = __DIR__.'/../../../../resources/fonts/';

    public function testShapesAsHarfBuzzDoesInEachLanguage(): void
    {
        $shapers = $different = [];
        $lines = explode("\n", rtrim((string) gzdecode((string) file_get_contents(self::FIXTURE)), "\n"));
        foreach ($lines as $line) {
            [$font, $language, $text, $glyphs] = explode("\t", $line);
            // One shaper for every language of a font, so that no cache may mix them up.
            $shapers[$font] ??= new Shaper((string) file_get_contents(self::FONTS."$font.ttf"));
            $shaped = self::glyphs($shapers[$font]->shape($text, null, $language));
            if ($shaped !== $glyphs) {
                $different[] = "$font $language $text\n  expected $glyphs\n  got      $shaped";
            }
        }

        self::assertGreaterThan(3000, count($lines));
        self::assertSame('', implode("\n", array_slice($different, 0, 10)), count($different).' of '.count($lines).' texts differ');
    }

    public function testUrduHasDigitsOfItsOwnInNaskh(): void
    {
        $shaper = new Shaper((string) file_get_contents(self::FONTS.'NotoNaskhArabic-Regular.ttf'));
        $plain = self::glyphs($shaper->shape('۴۶۷'));

        self::assertNotSame($plain, self::glyphs($shaper->shape('۴۶۷', null, 'ur')));
        self::assertSame($plain, self::glyphs($shaper->shape('۴۶۷', null, 'en')));
        self::assertSame($plain, self::glyphs($shaper->shape('۴۶۷')));
    }

    public function testBcp47TagsBecomeOpenTypeTags(): void
    {
        self::assertSame(['URD '], LanguageTags::of('ur-PK'));
        self::assertSame(['BEN '], LanguageTags::of('bn'));
        self::assertSame(['ASM '], LanguageTags::of('as-IN'));
        self::assertSame(['ZHT '], LanguageTags::of('zh-Hant'));
        self::assertSame(['MOL ', 'ROM '], LanguageTags::of('ro-MD'));
        self::assertSame(['RHG '], LanguageTags::of('rhg'));
        self::assertSame([], LanguageTags::of(''));
        self::assertSame([], LanguageTags::of('x-private'));
    }

    /** @param list<ShapedGlyph> $glyphs */
    private static function glyphs(array $glyphs): string
    {
        return implode(' ', array_map(
            static fn (ShapedGlyph $g): string => "$g->gid,$g->cluster,$g->advance,$g->xOffset,$g->yOffset",
            $glyphs,
        ));
    }
}
