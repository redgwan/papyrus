<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Pdf;

use Papyrus\Pdf\Engine\Font\Ttf\CffFont;
use Papyrus\Pdf\Engine\Font\Ttf\CffSubsetter;
use Papyrus\Pdf\Engine\Font\Ttf\TtfFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CffSubsetterTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function fonts(): iterable
    {
        yield 'CID-keyed' => ['NotoSansCJKsc-sample.otf'];
        yield 'name-keyed' => ['Inter-sample.otf'];
    }

    #[DataProvider('fonts')]
    public function testSubsetHoldsTheGlyphsUnchangedUnderTheirCids(string $file): void
    {
        $font = TtfFile::fromFile(dirname(__DIR__, 2).'/fixtures/cjk/'.$file);
        $glyphs = array_values(array_filter(array_map($font->glyphIdForChar(...), [0x41, 0x56, 0x31, 0x4E2D, 0x3001])));
        self::assertNotEmpty($glyphs);
        $original = self::read($font);

        $bytes = (string) (new CffSubsetter)->subset($font, [...$glyphs, $glyphs[0]]);

        $subset = CffFont::read($bytes, 0, strlen($bytes), count($glyphs) + 1);
        self::assertTrue($subset->cidKeyed);
        self::assertLessThan(strlen($font->cffTableBytes()), strlen($bytes));
        $byCid = [];
        foreach ([0, ...$glyphs] as $gid) {
            $byCid[$font->cidForGlyph($gid)] = $gid;
        }
        ksort($byCid);
        $i = 0;
        foreach ($byCid as $gid) {
            self::assertSame($original->charStrings->item($gid), $subset->charStrings->item($i++));
        }
        // The new charset gives each glyph the CID that content streams already use.
        $sfnt = self::withCff($font, $bytes, count($byCid));
        foreach (array_keys($byCid) as $position => $cid) {
            self::assertSame($cid, $sfnt->cidForGlyph($position));
        }
        // FreeType refuses an index with entries but no bytes.
        foreach ([$subset->globalSubrs, ...$subset->localSubrs] as $subrs) {
            self::assertTrue($subrs === null || $subrs->count === 0 || $subrs->size() > 0);
        }
    }

    private static function read(TtfFile $font): CffFont
    {
        $info = $font->tableInfo('CFF ');
        self::assertNotNull($info);

        return CffFont::read($font->bytes(), $info['offset'], $info['length'], $font->numGlyphs());
    }

    /** The font with its CFF table and glyph count replaced, to read it back with TtfFile. */
    private static function withCff(TtfFile $font, string $cff, int $glyphs): TtfFile
    {
        $bytes = $font->bytes();
        for ($record = 12; substr($bytes, $record, 4) !== 'CFF '; $record += 16) {
        }
        $bytes = substr_replace($bytes, pack('NN', strlen($bytes), strlen($cff)), $record + 8, 8).$cff;
        $maxp = $font->tableInfo('maxp');
        self::assertNotNull($maxp);

        return new TtfFile(substr_replace($bytes, pack('n', $glyphs), $maxp['offset'] + 4, 2));
    }
}
