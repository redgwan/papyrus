<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Limits;
use Papyrus\Papyrus;
use PHPUnit\Framework\TestCase;

/** <barcode> in whole documents: what is warned about, and what the limits stop. */
final class BarcodeTest extends TestCase
{
    public function testWrongInputWarnsAndDrawsNothing(): void
    {
        $result = Papyrus::html(
            '<p><barcode type="ean13" value="4006381333932"></barcode>'
            .'<barcode type="upc" value="1"></barcode>'
            .'<barcode type="code128" value="café"></barcode>'
            .'<barcode type="qr" value="" error="X"></barcode>'
            .'<barcode type="qr" value="'.str_repeat('a', 2000).'" error="H"></barcode></p>',
        )->render();

        self::assertCount(5, $result->warnings());
        self::assertStringContainsString('EAN-13 checksum mismatch', implode("\n", $result->warnings()));
        self::assertStringContainsString('unknown type "upc"', implode("\n", $result->warnings()));
        self::assertStringContainsString('printable ASCII', implode("\n", $result->warnings()));
        self::assertStringContainsString('QR error must be', implode("\n", $result->warnings()));
        self::assertStringContainsString('too long', implode("\n", $result->warnings()));
    }

    public function testTheCountOfBarcodesIsLimited(): void
    {
        $html = str_repeat('<barcode type="ean13" value="4006381333931"></barcode>', 3);
        $result = Papyrus::html($html)->limits(new Limits(maxBarcodes: 2))->render();

        self::assertSame(['Barcode not drawn: the document has more than 2 (Limits::$maxBarcodes)'], $result->warnings());
    }

    public function testTheValueLengthIsLimited(): void
    {
        $result = Papyrus::html('<barcode type="code128" value="'.str_repeat('A', 11).'"></barcode>')
            ->limits(new Limits(maxBarcodeBytes: 10))
            ->render();

        self::assertSame(['Barcode not drawn: its value is longer than 10 bytes (Limits::$maxBarcodeBytes)'], $result->warnings());
    }

    public function testTheModulesOfOneCodeAreLimited(): void
    {
        $result = Papyrus::html('<barcode type="qr" value="HELLO WORLD"></barcode>')
            ->limits(new Limits(maxBarcodeModules: 400))
            ->render();

        self::assertCount(1, $result->warnings());
        self::assertStringContainsString('maxBarcodeModules', $result->warnings()[0]);
    }

    public function testManyBarcodesStayWithinTheMemoryBudget(): void
    {
        $html = '<div>'.str_repeat('<barcode type="ean13" value="4006381333931"></barcode>'
            .'<barcode type="code128" value="'.str_repeat('X', 2000).'"></barcode>', 2000).'</div>';

        $result = Papyrus::html($html)->render();

        self::assertNotEmpty($result->warnings());
        self::assertLessThan(128 * 1024 * 1024, memory_get_peak_usage(true));
    }
}
