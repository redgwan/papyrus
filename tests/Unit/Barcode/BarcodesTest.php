<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Barcode;

use Papyrus\Barcode\Barcodes;
use Papyrus\Barcode\Ean13Encoder;
use Papyrus\Barcode\QrEccLevel;
use Papyrus\Barcode\QrEncoder;
use Papyrus\Barcode\Symbol;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The grid of runs must be the grid of modules: each dark module once, no gap, no overlap. */
final class BarcodesTest extends TestCase
{
    public function testQrRunsCoverExactlyItsDarkModules(): void
    {
        $qr = new QrEncoder('HELLO WORLD', QrEccLevel::Q);
        $symbol = Barcodes::make('qr', 'HELLO WORLD', 'Q');

        self::assertTrue($symbol->square);
        self::assertSame(29, $symbol->columns);
        self::assertSame(29, $symbol->rows);
        self::assertSame(441, $symbol->cells);
        self::assertSame(self::expectedGrid($qr->rows, 4, 4, 29, 29), self::grid($symbol));
    }

    public function testLinearRunsCoverExactlyTheBars(): void
    {
        $symbol = Barcodes::make('ean13', '4006381333931', 'M');
        $modules = (new Ean13Encoder('4006381333931'))->modules;

        self::assertFalse($symbol->square);
        // Quiet zones of 11 and 7 modules.
        self::assertSame(113, $symbol->columns);
        self::assertSame(1, $symbol->rows);
        self::assertSame(95, $symbol->cells);
        self::assertSame(113 * 1.25, $symbol->naturalWidth);
        self::assertSame(60.0, $symbol->naturalHeight);
        self::assertSame(self::expectedGrid([$modules], 11, 0, 113, 1), self::grid($symbol));
        self::assertSame('4 006381 333931', $symbol->label);
    }

    public function testAdjacentModulesMergeIntoOneRunPerBar(): void
    {
        $symbol = Barcodes::make('code128', 'AAAA', 'M');

        // No two runs of one row touch: touching runs would have been merged.
        $byRow = [];
        foreach ($symbol->runs() as [$x, $y, $width]) {
            $byRow[$y][] = [$x, $x + $width];
        }
        foreach ($byRow as $spans) {
            usort($spans, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
            for ($i = 1; $i < count($spans); $i++) {
                self::assertGreaterThan($spans[$i - 1][1], $spans[$i][0]);
            }
        }
    }

    public function testQrUsesUtf8EciForNonAsciiValues(): void
    {
        $symbol = Barcodes::make('qr', 'নমস্কার', 'M');

        self::assertGreaterThan(21 + 8, $symbol->columns);
        self::assertSame($symbol->columns, $symbol->rows);
    }

    #[DataProvider('refused')]
    public function testRefusedInputGivesAReasonAndNoSymbol(string $type, string $value, string $error, string $reason): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        Barcodes::make($type, $value, $error);
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function refused(): iterable
    {
        yield 'wrong check digit' => ['ean13', '4006381333932', 'M', 'checksum mismatch'];
        yield 'EAN with letters' => ['ean13', '40063813339A', 'M', 'takes 12 digits'];
        yield 'EAN with eleven digits' => ['ean13', '40063813339', 'M', 'takes 12 digits'];
        yield 'QR too long' => ['qr', str_repeat('1', 7090), 'L', 'too long'];
        yield 'Code 128 with a control character' => ['code128', "a\nb", 'M', 'printable ASCII'];
        yield 'Code 128 with accented letters' => ['code128', 'café', 'M', 'printable ASCII'];
        yield 'Code 128 empty' => ['code128', '', 'M', 'needs a value'];
        yield 'QR empty' => ['qr', '', 'M', 'non-empty'];
        yield 'QR bad level' => ['qr', 'x', 'X', 'L, M, Q or H'];
        yield 'unknown type' => ['upc', '1', 'M', 'unknown type "upc"'];
    }

    /** @return array<int, array<int, bool>> the dark modules of the symbol, quiet zone included */
    private static function grid(Symbol $symbol): array
    {
        $grid = array_fill(0, $symbol->rows, array_fill(0, $symbol->columns, false));
        foreach ($symbol->runs() as [$x, $y, $width, $height]) {
            for ($j = 0; $j < $height; $j++) {
                for ($i = 0; $i < $width; $i++) {
                    self::assertFalse($grid[$y + $j][$x + $i], 'a module is covered twice');
                    $grid[$y + $j][$x + $i] = true;
                }
            }
        }

        return $grid;
    }

    /**
     * @param  list<string>  $modules
     * @return array<int, array<int, bool>>
     */
    private static function expectedGrid(array $modules, int $quietX, int $quietY, int $columns, int $rows): array
    {
        $grid = array_fill(0, $rows, array_fill(0, $columns, false));
        foreach ($modules as $y => $row) {
            foreach (str_split($row) as $x => $module) {
                $grid[$y + $quietY][$x + $quietX] = $module === '1';
            }
        }

        return $grid;
    }
}
