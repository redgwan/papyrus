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

    public function testMetrics(): void
    {
        $font = self::font();
        self::assertEqualsWithDelta(10.69, $font->ascent(10), 0.01);
        self::assertEqualsWithDelta(2.93, $font->descent(10), 0.01);
    }
}
