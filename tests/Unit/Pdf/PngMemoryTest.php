<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Pdf;

use Papyrus\Budget;
use Papyrus\PapyrusException;
use Papyrus\Pdf\Engine\Image\PdfImage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Unpacking a PNG late in a large document must not run into memory_limit, which PHP cannot catch. */
final class PngMemoryTest extends TestCase
{
    /** @return iterable<string, array{int, int, int}> */
    public static function kinds(): iterable
    {
        yield 'colour and alpha' => [6, 8, 4];
        yield 'grey and alpha' => [4, 16, 4];
        yield 'palette with alpha' => [3, 1, 3];
    }

    #[DataProvider('kinds')]
    public function testUnpackingAsksForMemoryFirst(int $type, int $depth, int $copies): void
    {
        $side = 1500;
        $png = self::png($type, $depth, $side);
        $before = ini_get('memory_limit');
        // What earlier tests freed would otherwise count as room.
        gc_collect_cycles();
        gc_mem_caches();
        // Room for one copy of the pixels, but not for all that unpacking takes.
        ini_set('memory_limit', (string) (memory_get_usage(true) + $side * $side * $copies));
        try {
            $this->expectException(PapyrusException::class);
            $this->expectExceptionMessage('memory_limit');
            Budget::run(60, static fn () => PdfImage::fromBytes($png));
        } finally {
            ini_set('memory_limit', (string) $before);
        }
    }

    /** An opaque image goes into the PDF as it is, but its data is still copied. */
    public function testReadingALargeImageAsksForMemoryFirst(): void
    {
        $data = str_repeat('x', 12_000_000);
        $png = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NNCCCCC', 2000, 2000, 8, 2, 0, 0, 0).'crc.'
            .pack('N', strlen($data)).'IDAT'.$data.'crc.'.pack('N', 0).'IENDcrc.';
        unset($data);
        gc_mem_caches();
        $before = ini_get('memory_limit');
        ini_set('memory_limit', (string) (memory_get_usage(true) + 16_000_000));
        try {
            $this->expectException(PapyrusException::class);
            $this->expectExceptionMessage('memory_limit');
            Budget::run(60, static fn () => PdfImage::fromBytes($png));
        } finally {
            ini_set('memory_limit', (string) $before);
        }
    }

    private static function png(int $type, int $depth, int $side): string
    {
        $row = "\0".str_repeat("\x55", intdiv($side * [3 => 1, 4 => 2, 6 => 4][$type] * $depth + 7, 8));
        $chunk = static fn (string $name, string $data): string => pack('N', strlen($data)).$name.$data.pack('N', crc32($name.$data));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $side, $side, $depth, $type, 0, 0, 0))
            .($type === 3 ? $chunk('PLTE', 'abcdef').$chunk('tRNS', "\x10") : '')
            .$chunk('IDAT', (string) gzcompress(str_repeat($row, $side))).$chunk('IEND', '');
    }
}
