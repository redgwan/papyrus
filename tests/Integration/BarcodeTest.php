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

    public function testNothingMoreIsDrawnOnceTheTotalIsUsedUp(): void
    {
        $html = str_repeat('<barcode type="ean13" value="4006381333931"></barcode>', 3).'<barcode type="ean13" value="bad"></barcode>';
        $result = Papyrus::html($html)->limits(new Limits(maxTotalBarcodeModules: 100))->render();

        self::assertSame(['Barcode not drawn: its modules exceed Limits::$maxBarcodeModules or Limits::$maxTotalBarcodeModules'], $result->warnings());
    }

    public function testElementsThatCannotBeDrawnCountSoThatWarningsAreBounded(): void
    {
        $html = '';
        for ($i = 0; $i < 50; $i++) {
            $html .= "<barcode type=\"$i".str_repeat('x', 10_000).'"></barcode>';
        }
        $warnings = Papyrus::html($html)->limits(new Limits(maxBarcodes: 5))->render()->warnings();

        self::assertCount(6, $warnings);
        self::assertLessThan(200, max([0, ...array_map(strlen(...), $warnings)]));
    }

    public function testAnUndrawableBarcodeShowsItsAltTextAndAHiddenOneIsIgnored(): void
    {
        $result = Papyrus::html(
            '<p><a href="#x">go</a></p><barcode id="x" type="ean13" value="1" alt="NOCODE"></barcode>'
            .'<barcode type="nonsense" style="display:none"></barcode>',
        )->render();

        self::assertSame(['Barcode not drawn: EAN-13 takes 12 digits, or 13 with a correct check digit'], $result->warnings());
    }

    public function testContentInsideABarcodeIsWarnedAbout(): void
    {
        $result = Papyrus::html('<barcode type="qr" value="1" /><p>lost</p>')->render();

        self::assertSame(['Content inside <barcode> is not shown; close it with </barcode>'], $result->warnings());
    }

    public function testTheTextAttributeIsForLinearCodes(): void
    {
        $result = Papyrus::html('<barcode type="qr" value="1" text></barcode>')->render();

        self::assertSame(['The text attribute of <barcode> applies to code128 and ean13 only'], $result->warnings());
    }

    public function testAThousandLabelsFitTheMemoryAndTheDefaultLimits(): void
    {
        $html = '';
        for ($i = 0; $i < 1000; $i++) {
            $html .= '<div><barcode type="qr" value="'.str_pad("https://example.org/$i/", 100, 'a').'"></barcode>'
                .'<barcode type="code128" value="PKG-'.$i.'" text></barcode></div>';
        }

        // Only what this document adds: the other tests of the run hold memory too.
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $result = Papyrus::html($html)->render();

        self::assertSame([], $result->warnings());
        self::assertLessThan(64 << 20, memory_get_peak_usage() - $before);
    }
}
