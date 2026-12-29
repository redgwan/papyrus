<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Pdf;

use Papyrus\PapyrusException;
use Papyrus\Pdf\Engine\Font\Ttf\KerningTable;
use Papyrus\Pdf\Engine\Font\Ttf\TtfFile;
use Papyrus\Pdf\Engine\Font\Ttf\TtfSubsetter;
use Papyrus\Pdf\PhpPdfFont;
use Papyrus\Text\FontBudget;
use Papyrus\Text\Shaping\Shaper;
use PHPUnit\Framework\TestCase;

/** What fonts may cost: time, memory, and what stays in a long-running process. */
final class FontLimitsTest extends TestCase
{
    private const BENGALI = __DIR__.'/../../../resources/fonts/NotoSansBengali-Regular.ttf';

    public function testEmptyKerningSetsCountAgainstTheSpaceCheck(): void
    {
        // 2000 subtables, all the same one, with 65535 pair sets that are all empty.
        $subtables = 2000;
        $sets = 65535;
        $pairs = pack('n*', 1, 6, 0, 0, $sets).str_repeat(pack('n', 6), $sets);
        $lookup = pack('n*', 9, 0, $subtables).str_repeat(pack('n', 6 + 2 * $subtables), $subtables)
            .pack('n*', 1, 2).pack('N', 8).$pairs;
        $font = self::font(['GPOS' => self::layout('kern', 'DFLT', $lookup)]);
        $budget = new FontBudget();

        $start = microtime(true);
        (new Shaper($font, $budget))->shape('আমি');

        self::assertLessThan(5.0, microtime(true) - $start);
        self::assertGreaterThanOrEqual(900_000, $budget->checks);
    }

    public function testFontsThatMultiplyGlyphsAreStopped(): void
    {
        $glyph = TtfFile::fromFile(self::BENGALI)->glyphIdForChar(0x0986);
        // One glyph becomes sixteen.
        $multiple = pack('n*', 1, 8, 1, 14, 1, 1, $glyph, 16, ...array_fill(0, 16, $glyph));
        $lookup = pack('n*', 2, 0, 1, 8).$multiple;
        $font = self::font(['GSUB' => self::layout('ccmp', 'bng2', $lookup)]);

        $glyphs = (new Shaper($font))->shape(str_repeat('আ', 20_000));

        self::assertLessThan(20_000 * 5 / 4 + 25_000, count($glyphs));
        self::assertGreaterThanOrEqual(20_000, count($glyphs));
    }

    public function testArabicFontsThatMultiplyGlyphsAreStopped(): void
    {
        $file = dirname(self::BENGALI).'/NotoNaskhArabic-Regular.ttf';
        $glyph = TtfFile::fromFile($file)->glyphIdForChar(0x0628);
        $multiple = pack('n*', 1, 8, 1, 14, 1, 1, $glyph, 16, ...array_fill(0, 16, $glyph));
        $font = self::font(['GSUB' => self::layout('ccmp', 'arab', pack('n*', 2, 0, 1, 8).$multiple)], base: $file);

        $glyphs = (new Shaper($font))->shape(str_repeat('ب', 20_000));

        self::assertLessThan(20_000 * 5 / 4 + 25_000, count($glyphs));
        self::assertGreaterThanOrEqual(20_000, count($glyphs));
    }

    public function testDamagedArabicFontsOnlyShapeBadly(): void
    {
        $file = (string) file_get_contents(dirname(self::BENGALI).'/NotoNastaliqUrdu-Regular.ttf');
        $tables = [];
        for ($i = 0, $count = self::u16($file, 4); $i < $count; $i++) {
            [, $offset, $length] = array_values((array) unpack('N3', substr($file, 16 + 16 * $i, 12)));
            $tables[substr($file, 12 + 16 * $i, 4)] = [$offset, $length];
        }
        mt_srand(7);
        $start = microtime(true);
        $text = str_repeat('نستعلیق مُحَمَّدٌ ہندوستان (۱۲۳) ', 40);
        for ($round = 0; $round < 24; $round++) {
            $bytes = $file;
            [$offset, $length] = $tables[['GSUB', 'GPOS', 'GDEF'][$round % 3]];
            // Much of the damage goes near the start, where the lists of the other parts are.
            for ($i = 0; $i < 200; $i++) {
                $at = $offset + mt_rand(0, $i < 40 ? min($length, 600) - 1 : $length - 1);
                $bytes[$at] = chr(mt_rand(0, 255));
            }
            foreach ((new Shaper($bytes, new FontBudget()))->shape($text) as $glyph) {
                self::assertGreaterThanOrEqual(0, $glyph->cluster);
                self::assertLessThan(strlen($text), $glyph->cluster);
            }
        }
        mt_srand();

        self::assertLessThan(60.0, microtime(true) - $start);
    }

    public function testFontsOfOneDocumentShareAMemoryBudget(): void
    {
        $font = self::wideCharacterMap();
        $budget = new FontBudget();
        PhpPdfFont::load($font, true, $budget);

        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('too much memory');
        PhpPdfFont::load($font, true, $budget);
    }

    public function testATableListedTwiceIsRefused(): void
    {
        $font = self::font([], twice: 'maxp');

        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('listed twice');
        PhpPdfFont::load($font, true);
    }

    public function testKerningAnswersAreForgottenBeyondALimit(): void
    {
        $table = new KerningTable();
        $table->add(1, 2, -50);
        for ($left = 0; $left < 300; $left++) {
            $table->lookupRun([$left, ...range(0, 200)]);
        }

        $memo = (new \ReflectionProperty($table, 'memo'))->getValue($table);
        self::assertIsArray($memo);
        self::assertLessThanOrEqual(20_000, count($memo, COUNT_RECURSIVE) - count($memo));
        self::assertSame(-50, $table->lookup(1, 2));
    }

    public function testTablesNothingReadsAreLeftOutOfTheSubset(): void
    {
        $subset = (new TtfSubsetter())->subset(new TtfFile(self::font(['JUNK' => str_repeat('x', 1_000_000)])), [1, 2, 3]);

        self::assertStringNotContainsString('JUNK', $subset);
        self::assertLessThan(500_000, strlen($subset));
    }

    public function testCachedSubsetsAreLimitedInBytes(): void
    {
        TtfSubsetter::clearCache();
        // A table that is kept, so that each subset is large.
        $font = self::font(['fpgm' => str_repeat('x', 3_000_000)]);
        for ($i = 0; $i < 5; $i++) {
            (new TtfSubsetter())->subset(new TtfFile($font), [1]);
        }

        self::assertSame(2, TtfSubsetter::cacheSize());
        TtfSubsetter::clearCache();
    }

    /**
     * The bundled Bengali font with tables replaced or added.
     *
     * @param array<string, string> $replace
     */
    private static function font(array $replace, ?string $twice = null, string $base = self::BENGALI): string
    {
        $bytes = (string) file_get_contents($base);
        $tables = [];
        for ($i = 0, $count = self::u16($bytes, 4); $i < $count; $i++) {
            /** @var array{tag: string, offset: int, length: int} $record */
            $record = unpack('a4tag/Nsum/Noffset/Nlength', $bytes, 12 + $i * 16);
            $tables[$record['tag']] = substr($bytes, $record['offset'], $record['length']);
        }
        $tables = array_merge($tables, $replace);
        $list = [];
        foreach ($tables as $tag => $table) {
            $list[] = [(string) $tag, $table];
        }
        if ($twice !== null) {
            $list[] = [$twice, $tables[$twice]];
        }

        return self::assemble($list);
    }

    /** A small font whose character map lists 393,204 characters. */
    private static function wideCharacterMap(): string
    {
        $glyphs = 65535;
        $head = substr_replace(str_repeat("\0", 54), pack('n', 1000), 18, 2);
        $hhea = substr_replace(str_repeat("\0", 36), pack('n', 1), 34, 2);
        $groups = '';
        for ($i = 0; $i < 6; $i++) {
            $groups .= pack('N3', 0x10000 + $i * 65535, 0x10000 + $i * 65535 + 65533, 1);
        }
        $cmap = pack('n4N', 0, 1, 3, 10, 12).pack('n2N3', 12, 0, 16 + strlen($groups), 0, 6).$groups;

        return self::assemble([
            ['head', $head], ['maxp', pack('Nn', 0x5000, $glyphs)], ['hhea', $hhea], ['hmtx', pack('n2', 500, 0)],
            ['cmap', $cmap], ['glyf', ''], ['loca', str_repeat("\0", 2 * ($glyphs + 1))],
        ]);
    }

    /** @param list<array{string, string}> $tables Tag and contents */
    private static function assemble(array $tables): string
    {
        $offset = 12 + 16 * count($tables);
        $directory = $data = '';
        foreach ($tables as [$tag, $table]) {
            $directory .= $tag.pack('N3', 0, $offset + strlen($data), strlen($table));
            $data .= $table.str_repeat("\0", (4 - strlen($table) % 4) % 4);
        }

        return pack('Nn4', 0x00010000, count($tables), 0, 0, 0).$directory.$data;
    }

    /** A GSUB or GPOS table with one script, one feature and one lookup. */
    private static function layout(string $feature, string $script, string $lookup): string
    {
        $scripts = pack('n', 1).$script.pack('n*', 8, 4, 0, 0, 0xFFFF, 1, 0);
        $features = pack('n', 1).$feature.pack('n*', 8, 0, 1, 0);

        return pack('n*', 1, 0, 10, 10 + strlen($scripts), 10 + strlen($scripts) + strlen($features))
            .$scripts.$features.pack('n*', 1, 4).$lookup;
    }

    private static function u16(string $bytes, int $offset): int
    {
        return ord($bytes[$offset]) << 8 | ord($bytes[$offset + 1]);
    }
}
