<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Pdf;

use Dskripchenko\PhpPdf\Font\Ttf\TtfFile;
use Papyrus\Diagnostics\Warnings;
use Papyrus\PapyrusException;
use Papyrus\Pdf\FontGuard;
use Papyrus\Pdf\PhpPdfFont;
use Papyrus\Text\FontRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FontGuardTest extends TestCase
{
    public function testBundledFontsAreAccepted(): void
    {
        $files = glob(dirname(__DIR__, 3).'/resources/fonts/*.ttf') ?: [];
        self::assertCount(8, $files);
        foreach ($files as $file) {
            $start = hrtime(true);
            FontGuard::check((string) file_get_contents($file));
            self::assertLessThan(200, (hrtime(true) - $start) / 1e6, $file);
        }
    }

    #[DataProvider('hostile')]
    public function testHostileFontIsRefusedAndTheDocumentCarriesOn(string $table, string $data, string $problem): void
    {
        $warnings = new Warnings();
        $registry = new FontRegistry($warnings, PhpPdfFont::load(...));
        $registry->addBytes('x', self::replace($table, $data));

        $runs = $registry->runs('Hello', ['x'], 400, false);

        self::assertGreaterThan(0, $runs[0]['font']->width('Hello', 10));
        self::assertStringContainsString($problem, $warnings->all()[0]);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function hostile(): iterable
    {
        $head = self::table('head');
        yield 'unitsPerEm 0' => ['head', substr_replace($head, "\0\0", 18, 2), 'unitsPerEm'];

        $cmap = pack('nnnnN', 0, 1, 3, 10, 12);
        yield 'cmap of four billion characters' => ['cmap', $cmap.pack('nnNNN', 12, 0, 28, 0, 1).pack('N3', 0, 0xFFFFFFFF, 1), 'cmap'];
        yield 'overlapping cmap groups' => ['cmap', $cmap.pack('nnNNN', 12, 0, 40, 0, 2).pack('N6', 0, 100, 1, 50, 200, 1), 'unsorted'];
        yield 'lookup list outside the file' => ['GPOS', pack('n*', 1, 0, 0, 0, 0xFFFF), 'out of bounds'];

        $ranges = 5000;
        $coverage = pack('n*', 2, $ranges).str_repeat(pack('n*', 0, 65535, 0), $ranges);
        $pairs = pack('n*', 1, 12, 4, 0, 1, 12).$coverage;
        yield 'kerning coverage of millions' => ['GPOS', pack('n*', 1, 0, 0, 0, 10, 1, 4, 2, 0, 1, 8).$pairs, 'coverage'];
        yield 'nested extension' => ['GPOS', pack('n*', 1, 0, 0, 0, 10, 1, 4, 9, 0, 1, 8, 1, 9, 0, 8), 'nested'];

        $features = pack('n', 1).'liga'.pack('n*', 8, 0, 1, 0);
        $lookups = pack('n*', 1, 4, 4, 0, 1, 8, 1, 8, 0, 0).$coverage;
        yield 'ligature coverage of millions' => ['GSUB', pack('n*', 1, 0, 0, 10, 24).$features.$lookups, 'coverage'];
    }

    public function testLaterFailuresBecomeAPapyrusException(): void
    {
        // Past the guard, straight to php-pdf, which parses GPOS only when first measuring.
        $font = new PhpPdfFont(new TtfFile(self::replace('GPOS', pack('n*', 1, 0, 0, 0, 0xFFFF))));

        $this->expectException(PapyrusException::class);
        $font->width('AV', 10);
    }

    private static function font(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3).'/resources/fonts/NotoSans-Regular.ttf');
    }

    /** @return array{int, int, int} Directory record, offset and length */
    private static function find(string $tag): array
    {
        $font = self::font();
        for ($record = 12; substr($font, $record, 4) !== $tag; $record += 16) {
        }
        /** @var array{offset: int, length: int} $entry */
        $entry = unpack('Noffset/Nlength', $font, $record + 8);

        return [$record, $entry['offset'], $entry['length']];
    }

    private static function table(string $tag): string
    {
        [, $offset, $length] = self::find($tag);

        return substr(self::font(), $offset, $length);
    }

    /** The bundled font with one table swapped for other bytes, appended at the end. */
    private static function replace(string $tag, string $data): string
    {
        $font = self::font();

        return substr_replace($font, pack('NN', strlen($font), strlen($data)), self::find($tag)[0] + 8, 8).$data;
    }
}
