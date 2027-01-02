<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Papyrus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Each code type is drawn into a PDF, rasterised and read back by zbar, which is independent of Papyrus. */
final class BarcodeDecodeTest extends TestCase
{
    /** @return iterable<string, array{string, string, string, string}> type, value as written, error level, value as read */
    public static function codes(): iterable
    {
        yield 'QR with a URL' => ['qr', 'https://example.org/invoice/42', 'M', 'https://example.org/invoice/42'];
        yield 'QR with Bangla UTF-8' => ['qr', 'নমস্কার বিশ্ব', 'M', 'নমস্কার বিশ্ব'];
        yield 'QR with error level H' => ['qr', 'PAPYRUS 2026', 'H', 'PAPYRUS 2026'];
        yield 'Code 128' => ['code128', 'PJJ123C', 'M', 'PJJ123C'];
        yield 'Code 128 with digits and spaces' => ['code128', 'Invoice 2026-0042', 'M', 'Invoice 2026-0042'];
        yield 'EAN-13 from 12 digits' => ['ean13', '400638133393', 'M', '4006381333931'];
        yield 'EAN-13 with its check digit' => ['ean13', '5901234123457', 'M', '5901234123457'];
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function versions(): iterable
    {
        foreach (['L', 'M', 'Q', 'H'] as $level) {
            // Lengths that give small, middle and the largest versions.
            foreach ([10, 150, 1200] as $length) {
                $value = str_repeat('Papyrus 2026. ', intdiv($length, 14) + 1);
                yield "QR $level of $length bytes" => ['qr', substr($value, 0, $length), $level, substr($value, 0, $length)];
            }
        }
        $digits = str_repeat('0123456789', 700);
        yield 'QR of version 40' => ['qr', $digits, 'L', $digits];
    }

    #[DataProvider('codes')]
    #[DataProvider('versions')]
    public function testZbarReadsTheCodeAsWritten(string $type, string $value, string $errorLevel, string $expected): void
    {
        foreach (['pdftoppm', 'zbarimg'] as $tool) {
            if (trim((string) shell_exec('command -v '.escapeshellarg($tool))) === '') {
                self::markTestSkipped("$tool is not installed");
            }
        }
        $html = sprintf('<p><barcode type="%s" value="%s" error="%s"></barcode></p>', $type, htmlspecialchars($value, ENT_QUOTES), $errorLevel);
        $pdf = Papyrus::html($html)->render()->bytes();

        $dir = sys_get_temp_dir().'/papyrus-barcode-'.bin2hex(random_bytes(6));
        mkdir($dir);
        try {
            file_put_contents("$dir/code.pdf", $pdf);
            // 300 dpi: the codes of the default size have about 2 px per module at 96 dpi.
            shell_exec(sprintf('pdftoppm -r 300 -png -singlefile %s %s 2>/dev/null', escapeshellarg("$dir/code.pdf"), escapeshellarg("$dir/code")));
            $decoded = (string) shell_exec(sprintf('zbarimg --raw -q %s 2>/dev/null', escapeshellarg("$dir/code.png")));
        } finally {
            foreach (glob("$dir/*") ?: [] as $file) {
                unlink($file);
            }
            rmdir($dir);
        }

        self::assertSame($expected, rtrim($decoded, "\n"));
    }
}
