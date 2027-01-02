<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Pdf;

use Papyrus\Pdf\PhpPdfFont;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PhpPdfFontTest extends TestCase
{
    private static function font(string $name = 'NotoSans-Regular'): PhpPdfFont
    {
        return PhpPdfFont::load(dirname(__DIR__, 3).'/resources/fonts/'.$name.'.ttf');
    }

    /** Plain text is measured by a shortcut, which must agree with the glyphs that are drawn. */
    public function testWidthsAgreeWithTheDrawnGlyphs(): void
    {
        $random = new \Random\Randomizer(new \Random\Engine\Mt19937(5));
        $plain = implode('', array_map(chr(...), range(0x20, 0x7E)));
        $texts = ['', ' ', 'AVATAR To', 'office waffle fjord', 'fi', 'naïve Straße', "a\tb", "so\u{AD}ft"];
        for ($i = 0; $i < 300; $i++) {
            $texts[] = $random->getBytesFromString($plain, $random->getInt(1, 20));
        }
        foreach (['NotoSans-Regular', 'NotoSerif-Italic', 'NotoSansMono-Bold', 'NotoSansBengali-Regular'] as $file) {
            $font = PhpPdfFont::load(dirname(__DIR__, 3)."/resources/fonts/$file.ttf");
            foreach ($texts as $text) {
                $units = 0;
                foreach ($font->segments($text) as $segment) {
                    foreach ($font->clusters($segment) as $cluster) {
                        $units += $cluster['advance'] - $cluster['kern'];
                    }
                }
                self::assertSame((float) $units, $font->width($text, 1000), "$file: $text");
            }
        }
    }

    /** The advance of what encodeTextTjArray() writes, with widths from the glyphs it names. */
    #[DataProvider('texts')]
    public function testWidthMatchesTheShowOperators(string $text): void
    {
        foreach (['NotoSans-Regular', 'NotoSerif-BoldItalic'] as $name) {
            $font = self::font($name);
            $pdfFont = $font->createPdfFont();
            $units = 0;
            foreach ($font->segments($text) as $segment) {
                foreach ($pdfFont->encodeTextTjArray($segment) as $op) {
                    if (is_int($op)) {
                        $units -= $op;

                        continue;
                    }
                    foreach (str_split(trim($op, '<>'), 4) as $hex) {
                        $gid = (int) hexdec($hex);
                        $units += $gid === 0 ? 1000 : $pdfFont->widthOfGlyphPdfUnits($gid);
                    }
                }
            }
            self::assertEqualsWithDelta($units / 100, $font->width($text, 10), 0.0001);
        }
    }

    /** @return iterable<array{string}> */
    public static function texts(): iterable
    {
        yield ['AVATAR office Résumé Счёт Ελληνικά'];
        yield ["fi \u{FB01} ffl"];
        yield ["a\u{4E2D}b"];
    }

    public function testControlAndInvalidInput(): void
    {
        $font = self::font();
        self::assertSame($font->width('a b', 12), $font->width("a\tb", 12));
        self::assertGreaterThan(0, $font->width("a\xFFb", 12));
        self::assertTrue($font->supports("a\n\tb\x01"));
        self::assertFalse($font->supports("\u{4E2D}"));
    }

    public function testSoftHyphensAndMissingSelectorsAreNeitherDrawnNorMeasured(): void
    {
        $font = self::font();
        self::assertSame(['cooperate'], $font->segments("co\u{AD}operate"));
        self::assertSame($font->width('cooperate', 10), $font->width("co\u{AD}operate", 10));
        foreach (["\u{FE0F}", "\u{E0100}"] as $selector) {
            self::assertSame(['a'], $font->segments('a'.$selector));
            self::assertTrue($font->supports('a'.$selector));
        }
    }

    public function testMissingSpaceIsDrawnAsASpace(): void
    {
        $font = self::font();
        self::assertFalse($font->supports("\u{3000}"));
        self::assertSame(['a b'], $font->segments("a\u{3000}b"));
        self::assertSame($font->width('a b', 10), $font->width("a\u{3000}b", 10));
    }

    public function testMetrics(): void
    {
        $font = self::font();
        self::assertEqualsWithDelta(10.69, $font->ascent(10), 0.01);
        self::assertEqualsWithDelta(2.93, $font->descent(10), 0.01);
    }
}
