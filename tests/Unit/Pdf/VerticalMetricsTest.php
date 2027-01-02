<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Pdf;

use Papyrus\Pdf\PhpPdfFont;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VerticalMetricsTest extends TestCase
{
    /** Offsets of the fields within their tables */
    private const array HHEA = ['ascender' => 4, 'descender' => 6, 'lineGap' => 8];

    private const array OS2 = ['fsSelection' => 62, 'typoAscender' => 68, 'typoDescender' => 70, 'typoLineGap' => 72, 'winAscent' => 74, 'winDescent' => 76];

    /** From the hhea tables, in 1000 units per em */
    #[DataProvider('bundled')]
    public function testBundledFonts(string $name, float $ascent, float $descent): void
    {
        $font = PhpPdfFont::load(self::path($name));

        self::assertEqualsWithDelta($ascent, $font->ascent(10), 1e-9);
        self::assertEqualsWithDelta($descent, $font->descent(10), 1e-9);
        self::assertSame(0.0, $font->lineGap(10));
    }

    /** @return iterable<array{string, float, float}> */
    public static function bundled(): iterable
    {
        foreach (['Sans-Regular', 'Sans-Bold', 'Sans-Italic', 'Sans-BoldItalic', 'Serif-Regular', 'Serif-Bold', 'Serif-Italic', 'Serif-BoldItalic', 'SansMono-Regular', 'SansMono-Bold'] as $face) {
            yield ['Noto'.$face, 10.69, 2.93];
        }
        yield ['NotoSansBengali-Regular', 9.17, 4.08];
        yield ['NotoSansBengali-Bold', 9.17, 4.08];
        yield ['NotoSerifBengali-Regular', 10.92, 5.02];
        yield ['NotoSerifBengali-Bold', 10.92, 5.02];
        yield ['NotoSansDevanagari-Regular', 8.96, 4.08];
        yield ['NotoSansDevanagari-Bold', 8.96, 4.08];
        yield ['NotoSerifDevanagari-Regular', 9.3, 6.25];
        yield ['NotoSerifDevanagari-Bold', 9.3, 6.25];
    }

    /**
     * @param  array<string, int>  $hhea
     * @param  array<string, int>  $os2
     */
    #[DataProvider('variants')]
    public function testMetricsAreChosenAndBounded(array $hhea, array $os2, float $ascent, float $descent, float $gap): void
    {
        $bytes = (string) file_get_contents(self::path('NotoSans-Regular'));
        foreach (['hhea' => [$hhea, self::HHEA], 'OS/2' => [$os2, self::OS2]] as $tag => [$values, $offsets]) {
            $at = self::record($bytes, $tag)[1];
            foreach ($values as $field => $value) {
                $bytes = substr_replace($bytes, pack('n', $value & 0xFFFF), $at + $offsets[$field], 2);
            }
        }
        $font = PhpPdfFont::load($bytes, true);

        self::assertEqualsWithDelta($ascent, $font->ascent(10), 1e-9);
        self::assertEqualsWithDelta($descent, $font->descent(10), 1e-9);
        self::assertEqualsWithDelta($gap, $font->lineGap(10), 1e-9);
    }

    /** @return iterable<string, array{array<string, int>, array<string, int>, float, float, float}> */
    public static function variants(): iterable
    {
        $hhea = ['ascender' => 900, 'descender' => -300, 'lineGap' => 100];
        $typo = ['typoAscender' => 700, 'typoDescender' => -250, 'typoLineGap' => 200, 'winAscent' => 1100, 'winDescent' => 350];
        $none = ['ascender' => 0, 'descender' => 0, 'lineGap' => 0];
        $noTypo = ['typoAscender' => 0, 'typoDescender' => 0, 'typoLineGap' => 0];

        yield 'hhea by default' => [$hhea, $typo, 9.0, 3.0, 1.0];
        yield 'typo when the font asks' => [$hhea, ['fsSelection' => 0x80] + $typo, 7.0, 2.5, 2.0];
        yield 'typo asked for but empty' => [$hhea, ['fsSelection' => 0x80] + $noTypo, 9.0, 3.0, 1.0];
        yield 'empty hhea' => [$none, $typo, 7.0, 2.5, 2.0];
        yield 'only Windows metrics' => [$none, $noTypo + $typo, 11.0, 3.5, 0.0];
        yield 'nothing at all' => [$none, $noTypo + ['winAscent' => 0, 'winDescent' => 0], 8.0, 2.0, 0.0];
        yield 'descender of the wrong sign' => [['descender' => 300] + $hhea, $typo, 9.0, 3.0, 1.0];
        yield 'negative ascender and gap' => [['ascender' => -900, 'lineGap' => -500] + $hhea, $typo, 0.0, 3.0, 0.0];
        yield 'absurdly large' => [['ascender' => 32767, 'descender' => -32768, 'lineGap' => 32767], $typo, 40.0, 40.0, 40.0];
    }

    public function testShortOs2TableIsNotRead(): void
    {
        $bytes = (string) file_get_contents(self::path('NotoSans-Regular'));
        $bytes = substr_replace($bytes, pack('n3', 0, 0, 0), self::record($bytes, 'hhea')[1] + 4, 6);
        $bytes = substr_replace($bytes, pack('N', 8), self::record($bytes, 'OS/2')[0] + 12, 4);
        $font = PhpPdfFont::load($bytes, true);

        self::assertEqualsWithDelta(10.0, $font->ascent(10) + $font->descent(10), 1e-9);
    }

    private static function path(string $name): string
    {
        return dirname(__DIR__, 3).'/resources/fonts/'.$name.'.ttf';
    }

    /** @return array{int, int} Where the table's directory record and the table itself start */
    private static function record(string $font, string $tag): array
    {
        for ($i = 0; ; $i++) {
            $record = 12 + 16 * $i;
            if (substr($font, $record, 4) === $tag) {
                $offset = unpack('N', $font, $record + 8);
                self::assertIsArray($offset);

                return [$record, $offset[1]];
            }
        }
    }
}
