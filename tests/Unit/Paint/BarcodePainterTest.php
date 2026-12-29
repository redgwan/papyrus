<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Paint;

use Papyrus\Barcode\Barcodes;
use Papyrus\Paint\DrawBarcode;
use Papyrus\Papyrus;
use Papyrus\Pdf\PhpPdfBackend;
use PHPUnit\Framework\TestCase;

final class BarcodePainterTest extends TestCase
{
    public function testASquareCodeIsCentredAndACodeIsOneFill(): void
    {
        $pdf = Papyrus::html('<barcode type="qr" value="HELLO WORLD" error="Q" style="width:200px;height:100px"></barcode>')->render()->bytes();

        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $streams);
        $content = implode('', array_map(static fn (string $s): string => (string) @gzuncompress($s), $streams[1]));
        // 100 px in 29 modules, in pt, y downwards.
        self::assertSame(1, preg_match('/^2\.5862 0 0 -2\.5862 [\d.]+ [\d.]+ cm\n(\d+ \d+ \d+ \d+ re\n)+f\n/m', $content));
        // The top bar of the finder pattern, after the quiet zone of four modules.
        self::assertStringContainsString("\n4 4 7 1 re\n", $content);
    }
}
