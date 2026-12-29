<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Limits;
use Papyrus\Papyrus;
use Papyrus\PapyrusException;
use Papyrus\PdfSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Imported files are untrusted: each must end in a finished PDF or a PapyrusException. */
final class ImportHostileTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../fixtures/import/';

    private const string PAGE = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 200] /Contents 4 0 R >>';

    /**
     * A file with a classic table. Objects 1 to 4 are a catalog, a page tree, a page and its
     * content unless replaced.
     *
     * @param  array<int, string>  $objects
     */
    private static function pdf(array $objects = [], string $trailer = ''): string
    {
        $objects += [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => self::PAGE,
            4 => self::stream('', 'q Q'),
        ];
        ksort($objects);
        $pdf = "%PDF-1.7\n";
        $table = '';
        foreach ($objects as $number => $body) {
            $table .= sprintf("%d 1\n%010d 00000 n \n", $number, strlen($pdf));
            $pdf .= "$number 0 obj\n$body\nendobj\n";
        }
        $at = strlen($pdf);

        return $pdf."xref\n0 1\n0000000000 65535 f \n".$table.'trailer'."\n<< /Size 100 /Root 1 0 R $trailer >>\nstartxref\n$at\n%%EOF\n";
    }

    private static function stream(string $entries, string $data, int|string|null $length = null): string
    {
        return "<< $entries /Length ".($length ?? strlen($data))." >>\nstream\n$data\nendstream";
    }

    /** A page that draws with one resource, object 5. */
    private static function using(string $object, string $category = 'XObject'): string
    {
        return self::pdf([
            3 => str_replace('>>', "/Resources << /$category << /R 5 0 R >> >> >>", self::PAGE),
            4 => self::stream('', 'q /R Do Q'),
            5 => $object,
        ]);
    }

    /** @return iterable<string, array{string, string}> the file and a part of the message */
    public static function refused(): iterable
    {
        $bomb = (string) gzcompress(str_repeat("\0", 40 * 1024 * 1024), 9);
        yield 'empty' => ['', 'not a PDF'];
        yield 'not a PDF' => ['<html></html>', 'not a PDF'];
        yield 'header only' => ["%PDF-1.7\n", 'cross-reference'];
        yield 'startxref past the end' => ["%PDF-1.7\nstartxref\n999999\n%%EOF", 'damaged'];
        yield 'encrypted' => [self::pdf(trailer: '/Encrypt 9 0 R'), 'encrypted'];
        yield 'xref /Prev loop without a catalog' => ["%PDF-1.7\nxref\n0 1\n0000000000 65535 f \ntrailer\n<< /Prev 9 >>\nstartxref\n9\n%%EOF", 'catalog'];
        yield 'page tree loop' => [self::pdf([2 => '<< /Type /Pages /Kids [2 0 R] >>']), 'loop'];
        yield 'page tree loop through a child' => [self::pdf([3 => '<< /Type /Pages /Kids [2 0 R] >>']), 'loop'];
        yield 'page tree nested without end' => [
            self::pdf([2 => '<< /Kids ['.str_repeat('<< /Kids [', 100).str_repeat('] >>', 100).'] >>']),
            'cannot be read',
        ];
        yield 'no pages' => [self::pdf([2 => '<< /Type /Pages /Kids [] >>']), 'no pages'];
        yield 'reference chain in a circle' => [self::pdf([1 => '5 0 R', 5 => '6 0 R', 6 => '5 0 R']), 'circles'];
        yield 'length that is its own stream' => [self::pdf([4 => self::stream('', 'q Q', '4 0 R')]), 'needs itself'];
        yield 'deep nesting' => [self::pdf([1 => str_repeat('[', 100_000)]), 'cannot be read'];
        yield 'huge dictionary' => [self::pdf([1 => '<<'.implode('', array_map(static fn (int $i): string => "/k$i 0 ", range(1, 70_000))).'>>']), 'cannot be read'];
        yield 'too many values' => [self::pdf([1 => '['.str_repeat('0 ', 600_000).']']), 'maxImportValues'];
        yield 'huge object number' => [self::pdf([999_999_999 => '1']), 'too many objects'];
        yield 'object at the wrong place' => [str_replace('3 0 obj', '8 0 obj', self::pdf()), 'not where'];
        yield 'unterminated string' => [self::pdf([1 => '(never ends']), 'cannot be read'];
        yield 'cross-reference pointing into the middle' => [(string) preg_replace('/\d{10} 00000 n/', '0000000003 00000 n', self::pdf()), 'not where'];
        yield 'stream without an end' => [str_replace('endstream', 'endstrea_', self::pdf()), 'no end'];
        yield 'content bomb' => [self::pdf([4 => self::stream('/Filter /FlateDecode', $bomb)]), 'maxImportStreamBytes'];
        yield 'bomb in a resource' => [self::using(self::stream('/Subtype /Form /Filter /FlateDecode', $bomb)), 'maxImportStreamBytes'];
        yield 'bomb behind two filters' => [
            self::using(self::stream('/Filter [/FlateDecode /FlateDecode]', (string) gzcompress($bomb))),
            'maxImportStreamBytes',
        ];
        yield 'run length bomb' => [self::using(self::stream('/Filter /RunLengthDecode', str_repeat("\x81a", 300_000))), 'maxImportStreamBytes'];
        yield 'too many filters' => [self::using(self::stream('/Filter ['.str_repeat('/FlateDecode ', 9).']', 'x')), 'too many filters'];
        yield 'unknown filter' => [self::using(self::stream('/Filter /Crypt', 'x')), 'not supported'];
        yield 'damaged compression' => [self::using(self::stream('/Filter /FlateDecode', "\x78\x9C\xFF\xFF\xFF\xFF")), 'damaged compressed'];
        yield 'image with too many pixels' => [
            self::using(self::stream('/Subtype /Image /Width 100000 /Height 100000 /Filter /DCTDecode', 'x')),
            'maxImagePixels',
        ];
        yield 'very long string' => [self::pdf([1 => '('.str_repeat('A', 3 << 20).')']), 'cannot be read'];
        yield 'very long hexadecimal string' => [self::pdf([1 => '<'.str_repeat('41', 3 << 20).'>']), 'cannot be read'];
        yield 'lengths that need each other in a long row' => [self::lengthChain(1000), 'too many others'];
        yield 'JPEG larger than its dictionary says' => [self::using(self::image('DCTDecode', self::jpeg(60000, 60000))), 'maxImagePixels'];
        yield 'JPEG with the short filter name' => [self::using(self::image('DCT', self::jpeg(60000, 60000))), 'maxImagePixels'];
        yield 'compressed JPEG larger than its dictionary says' => [
            self::using(self::image('FlateDecode /DCTDecode', (string) gzcompress(self::jpeg(60000, 60000)))),
            'maxImagePixels',
        ];
        yield 'JPEG without a size' => [self::using(self::image('DCTDecode', "\xFF\xD8\xFF\xD9")), 'size cannot be read'];
        yield 'JPEG 2000 larger than its dictionary says' => [self::using(self::image('JPXDecode', self::codestream(60000, 60000))), 'maxImagePixels'];
        yield 'JP2 file larger than its dictionary says' => [
            self::using(self::image('JPXDecode', "\x00\x00\x00\x0CjP  \r\n\x87\n\x00\x00\x00\x00jp2c".self::codestream(60000, 60000))),
            'maxImagePixels',
        ];
        yield 'content on a layer that is off' => [self::layered('/OC /L BDC 0 0 9 9 re f EMC', '<< /Properties << /L 6 0 R >> >>'), 'switched off'];
        yield 'form on a layer that is off' => [self::layered('/F Do', '<< /XObject << /F 7 0 R >> >>'), 'switched off'];
        yield 'layer set that hides while its layers are on' => [self::layered('/OC /M BDC 0 0 9 9 re f EMC', '<< /Properties << /M 8 0 R >> >>'), 'switched off'];
        yield 'predictor with a huge row' => [
            self::pdf([4 => self::stream('/Filter [/FlateDecode /FlateDecode] /DecodeParms [null << /Predictor 12 /Columns 2000000000 >>]', (string) gzcompress((string) gzcompress('q Q'))), 3 => str_replace('4 0 R', '[4 0 R 4 0 R]', self::PAGE)]),
            'predictor',
        ];
        yield 'page of an impossible size' => [self::pdf([3 => '<< /Type /Page /MediaBox [0 0 9999999 1] >>']), 'impossible size'];
        yield 'content that is not a stream' => [self::pdf([4 => '[1 2]']), 'not a stream'];
        yield 'content in another file' => [self::pdf([4 => self::stream('/F (/etc/passwd)', '')]), 'another file'];
    }

    #[DataProvider('refused')]
    public function testAHostileFileIsRefused(string $file, string $message): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage($message);

        self::import($file);
    }

    private static function lengthChain(int $links): string
    {
        $objects = [3 => str_replace('>>', '/Resources << /XObject << /R 10 0 R >> >> >>', self::PAGE), 4 => self::stream('', '/R Do')];
        for ($i = 10; $i < 10 + $links; $i++) {
            $objects[$i] = self::stream('', 'x', ($i + 1).' 0 R');
        }
        $objects[10 + $links] = '1';

        return self::pdf($objects);
    }

    /** An image that its dictionary calls one pixel large. */
    private static function image(string $filters, string $data): string
    {
        return self::stream("/Subtype /Image /Width 1 /Height 1 /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter [/$filters]", $data);
    }

    private static function jpeg(int $width, int $height): string
    {
        return "\xFF\xD8\xFF\xE0\x00\x04ab\xFF\xC0\x00\x0B\x08".pack('nn', $height, $width)."\x01\x01\x11\x00\xFF\xD9";
    }

    private static function codestream(int $width, int $height): string
    {
        return "\xFF\x4F\xFF\x51".pack('nnNNNN', 41, 0, $width, $height, 0, 0).str_repeat("\0", 20);
    }

    /** Layer 6 is off and layer 9 on; form 7 is on layer 6 and set 8 shows only without layer 9. */
    private static function layered(string $content, string $resources): string
    {
        return self::pdf([
            1 => '<< /Type /Catalog /Pages 2 0 R /OCProperties << /OCGs [6 0 R 9 0 R] /D << /OFF [6 0 R] >> >> >>',
            3 => str_replace('>>', "/Resources $resources >>", self::PAGE),
            4 => self::stream('', $content),
            6 => '<< /Type /OCG /Name (Off) >>',
            7 => self::stream('/Subtype /Form /BBox [0 0 9 9] /OC 6 0 R', '0 0 9 9 re f'),
            8 => '<< /Type /OCMD /OCGs [9 0 R] /P /AllOff >>',
            9 => '<< /Type /OCG /Name (On) >>',
        ]);
    }

    /** @return iterable<string, array{string}> */
    public static function harmless(): iterable
    {
        yield 'layer that is off and not drawn' => [self::layered('q Q', '<< /Properties << /L 6 0 R >> >>')];
        yield 'layer that is on' => [self::layered('/OC /N BDC 0 0 9 9 re f EMC', '<< /Properties << /N 9 0 R >> >>')];
        yield 'JPEG within the limit' => [self::using(self::image('DCTDecode', self::jpeg(20, 20)))];
        yield 'plain' => [self::pdf()];
        yield 'length too long' => [self::pdf([4 => self::stream('', 'q Q', 999_999)])];
        yield 'negative length' => [self::pdf([4 => self::stream('', 'q Q', -5)])];
        yield 'junk before the header' => ["junk\n".self::pdf()];
        yield 'hybrid in a single section' => [self::singleSectionHybrid()];
    }

    /** The catalog is called free by the table and found in an object stream through /XRefStm. */
    private static function singleSectionHybrid(): string
    {
        $catalog = '<< /Type /Catalog /Pages 2 0 R >>';
        $pdf = self::pdf([5 => self::stream('/Type /ObjStm /N 1 /First 4', '1 0 '.$catalog)]);
        $pdf = substr($pdf, 0, (int) strrpos($pdf, "\nxref\n") + 1);
        $stm = strlen($pdf);
        $pdf .= "6 0 obj\n".self::stream('/Type /XRef /Size 7 /W [1 1 1] /Index [1 1] /Root 1 0 R', "\x02\x05\x00")."\nendobj\n";
        $table = "xref\n0 1\n0000000000 65535 f \n1 1\n0000000000 65535 f \n";
        foreach ([2, 3, 4, 5] as $number) {
            $table .= sprintf("%d 1\n%010d 00000 n \n", $number, strpos($pdf, "\n$number 0 obj") + 1);
        }
        $at = strlen($pdf);

        return $pdf.$table."trailer\n<< /Size 7 /Root 1 0 R /XRefStm $stm >>\nstartxref\n$at\n%%EOF\n";
    }

    #[DataProvider('harmless')]
    public function testASlightlyWrongFileIsRead(string $file): void
    {
        self::assertStringStartsWith('%PDF-', self::import($file));
    }

    public function testActionsAndOtherFilesAmongTheResourcesAreReplaced(): void
    {
        $script = '<< /S /JavaScript /JS (evil) >>';
        foreach ([
            self::using($script, 'Properties'),
            self::using('<< /Type /Filespec /F (evil) >>', 'Properties'),
            self::using(self::stream('/Subtype /Form /BBox [0 0 1 1] /Ref << /F (evil.pdf) >>', ''), 'XObject'),
            self::using(self::stream('/Subtype /PS', 'evil'), 'XObject'),
            self::using(self::stream('/Subtype /Form /Subtype2 /PS /PS (evil)', ''), 'XObject'),
            self::using(self::stream('/Type /EmbeddedFile', 'evil'), 'XObject'),
            self::using(self::stream('/F (evil.dat)', ''), 'XObject'),
            self::using("<< /Inner $script /Other << /S /Launch /F (evil.exe) >> >>", 'ExtGState'),
        ] as $file) {
            $out = self::import($file);
            self::assertStringNotContainsString('evil', $out);
            self::assertStringNotContainsString(bin2hex('evil'), $out);
        }
    }

    public function testALayerThatIsOffIsRefusedForALetterheadToo(): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('switched off');

        Papyrus::html('x')
            ->letterhead(PdfSource::bytes(self::layered('/OC /L BDC 0 0 9 9 re f EMC', '<< /Properties << /L 6 0 R >> >>')))
            ->render();
    }

    public function testWhatALetterheadLosesIsReported(): void
    {
        $file = self::pdf([1 => '<< /Type /Catalog /Pages 2 0 R /AcroForm << /Fields [] >> /OCProperties << /OCGs [] /D << >> >> >>']);
        $warnings = implode("\n", Papyrus::html('x')->letterhead(PdfSource::bytes($file))->render()->warnings());

        self::assertStringContainsString('form fields', $warnings);
        self::assertStringContainsString('layers', $warnings);
    }

    public function testPrivateEntriesAreLeftOutHoweverDeepTheyAre(): void
    {
        $private = '/Metadata 6 0 R /PieceInfo << /App << /Private (secret-path) >> >> /LastModified (secret-date)';
        $file = self::pdf([
            3 => str_replace('>>', '/Resources << /ExtGState << /G 5 0 R >> >> >>', self::PAGE),
            4 => self::stream('', '/G gs'),
            5 => "<< /Type /ExtGState $private /Deep [<< $private >>] >>",
            6 => self::stream('/Subtype /XML', 'secret-author'),
        ]);
        $out = self::import($file);

        foreach (['secret', 'PieceInfo', 'LastModified', '/Metadata 6'] as $word) {
            self::assertStringNotContainsString($word, $out);
        }
        self::assertStringNotContainsString(bin2hex('secret'), $out);
    }

    public function testTheTimeLimitHoldsWhileAFileIsRead(): void
    {
        $file = self::pdf([1 => '<< /Type /Catalog /Pages 2 0 R '.str_repeat("%\n", 4 << 20).'>>']);

        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('maxSeconds');
        Papyrus::html('x')->limits(new Limits(maxSeconds: 0.05))->append(PdfSource::bytes($file))->render();
    }

    public function testGlyphsThatShareAStreamAreReadOnce(): void
    {
        $glyphs = implode('', array_map(static fn (int $i): string => "/g$i 6 0 R ", range(1, 30_000)));
        $names = implode(' ', array_map(static fn (int $i): string => "/n$i", range(1, 30_000)));
        $file = self::pdf([
            3 => str_replace('>>', '/Resources << /Font << /R 5 0 R >> >> >>', self::PAGE),
            4 => self::stream('', 'BT /R 1 Tf ET'),
            5 => "<< /Type /Font /Subtype /Type3 /CharProcs << $glyphs >> >>",
            6 => self::stream('', $names),
        ]);

        $result = Papyrus::html('x')->limits(new Limits(maxSeconds: 5))->append(PdfSource::bytes($file))->render();

        self::assertSame(2, $result->pageCount());
    }

    /** @return iterable<string, array{string}> */
    public static function fixtures(): iterable
    {
        foreach (['classic', 'compressed', 'hybrid', 'filters', 'inherited'] as $name) {
            yield $name => [$name.'.pdf'];
        }
    }

    #[DataProvider('fixtures')]
    public function testATruncatedFileFailsCleanly(string $fixture): void
    {
        $file = (string) file_get_contents(self::FIXTURES.$fixture);
        $step = max(1, intdiv(strlen($file), 150));
        for ($length = 0; $length < strlen($file); $length += $step) {
            self::survives(substr($file, 0, $length), "$fixture cut to $length");
        }
    }

    #[DataProvider('fixtures')]
    public function testRandomChangesFailCleanly(string $fixture): void
    {
        $file = (string) file_get_contents(self::FIXTURES.$fixture);
        $random = new \Random\Randomizer(new \Random\Engine\Mt19937(20261229));
        $alphabet = "0123456789 <>[]()/R%\n\x00\xFFobjstream";
        for ($round = 0; $round < 300; $round++) {
            $changed = $file;
            for ($n = $random->getInt(1, 8); $n > 0; $n--) {
                $at = $random->getInt(0, strlen($changed) - 1);
                $changed = match ($random->getInt(0, 3)) {
                    0 => substr_replace($changed, chr($random->getInt(0, 255)), $at, 1),
                    1 => substr_replace($changed, $alphabet[$random->getInt(0, strlen($alphabet) - 1)], $at, 1),
                    2 => substr_replace($changed, '', $at, $random->getInt(1, 40)),
                    3 => substr_replace($changed, substr($changed, $random->getInt(0, strlen($changed) - 1), 40), $at, 0),
                };
            }
            self::survives($changed, "$fixture, round $round");
        }
    }

    /** @return iterable<string, array{string}> code that sets $pdf to a file too big to take in */
    public static function tooBig(): iterable
    {
        $write = <<<'PHP'
            $write = static function (array $objects): string {
                $objects += [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => '<< /Kids [3 0 R] >>', 3 => '<< /Type /Page /Contents 4 0 R >>'];
                ksort($objects);
                $pdf = "%PDF-1.7\n";
                $table = '';
                foreach ($objects as $number => $body) {
                    $table .= sprintf("%d 1\n%010d 00000 n \n", $number, strlen($pdf));
                    $pdf .= "$number 0 obj\n$body\nendobj\n";
                }
                $x = strlen($pdf);

                return $pdf."xref\n".$table."trailer\n<< /Root 1 0 R >>\nstartxref\n$x\n%%EOF";
            };
            $stream = static fn (string $entries, string $data): string => "<< $entries /Length ".strlen($data)." >>\nstream\n$data\nendstream";

            PHP;
        yield 'a large file' => [$write.<<<'PHP'
            $pdf = $write([3 => '<< /Type /Page /Contents 5 0 R /Resources << /XObject << /I 4 0 R >> >> >>',
                4 => $stream('', str_repeat("\x01\x02\x03\x04", 7_500_000)), 5 => $stream('', '/I Do')]);
            PHP];
        yield 'a compressed long string' => [$write.<<<'PHP'
            $object = '<< /X ('.str_repeat('A', 20 << 20).') >>';
            $pdf = $write([3 => '<< /Type /Page /Contents 4 0 R /Resources << /Properties << /P 6 0 R >> >> >>', 4 => $stream('', '/P'),
                5 => $stream('/Type /ObjStm /N 1 /First 4 /Filter /FlateDecode', gzcompress('6 0 '.$object)),
                6 => $stream('/Type /XRef /Size 7 /Index [6 1] /W [1 1 1] /Root 1 0 R /Length 3', "\x02\x05\x00")]);
            $x = strrpos($pdf, "\nxref\n") + 1;
            $at = strpos($pdf, "\n6 0 obj") + 1;
            $pdf = preg_replace('/\d+ 1\n\d{10} 00000 n \n(?=trailer)/', '', $pdf);
            $pdf = str_replace('<< /Root 1 0 R >>', "<< /Root 1 0 R /XRefStm $at >>", $pdf);
            PHP];
        yield 'a long row of lengths' => [$write.<<<'PHP'
            $objects = [3 => '<< /Type /Page /Contents 4 0 R /Resources << /XObject << /R 10 0 R >> >> >>', 4 => $stream('', '/R Do')];
            for ($i = 10; $i < 40010; $i++) {
                $objects[$i] = "<< /Length ".($i + 1)." 0 R >>\nstream\nx\nendstream";
            }
            $objects[40010] = '1';
            $pdf = $write($objects);
            PHP];
        yield 'a predicted stream drawn twice' => [$write.<<<'PHP'
            $data = gzcompress(str_repeat("\x02".str_repeat("\x01", 1000), 32000), 9);
            $pdf = $write([3 => '<< /Type /Page /Contents [4 0 R 4 0 R] >>',
                4 => $stream('/Filter /FlateDecode /DecodeParms << /Predictor 12 /Columns 1000 >>', $data)]);
            PHP];
        yield 'run lengths drawn twice' => [$write.<<<'PHP'
            $pdf = $write([3 => '<< /Type /Page /Contents [4 0 R 4 0 R] >>', 4 => $stream('/Filter /RunLengthDecode', str_repeat("\x81 ", 245_000))]);
            PHP];
    }

    #[DataProvider('tooBig')]
    public function testAHugeInputFailsCleanlyWithin128MB(string $make): void
    {
        $script = 'require $argv[1];'.$make.<<<'PHP'

            try {
                Papyrus\Papyrus::html('x')->append(Papyrus\PdfSource::bytes($pdf))->render();
                echo 'rendered';
            } catch (Papyrus\PapyrusException $error) {
                echo 'refused: ', $error->getMessage();
            }
            PHP;
        $process = proc_open(
            [PHP_BINARY, '-d', 'memory_limit=128M', '-r', $script, '--', dirname(__DIR__, 2).'/vendor/autoload.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);

        self::assertSame(0, proc_close($process), $output);
        self::assertStringStartsWith('refused: ', $output);
    }

    private static function survives(string $file, string $what): void
    {
        // The difference, because the process also holds what earlier tests left
        memory_reset_peak_usage();
        $before = memory_get_usage();
        try {
            self::import($file);
        } catch (PapyrusException $error) {
            self::assertStringNotContainsString(dirname(__DIR__, 2), $error->getMessage(), $what);
            // The general message stands for an error that was not foreseen.
            self::assertNotInstanceOf(\Error::class, $error->getPrevious(), "$what: ".$error->getPrevious());
        }
        self::assertLessThan(64 << 20, memory_get_peak_usage() - $before, $what);
    }

    private static function import(string $file): string
    {
        return Papyrus::html('x')
            ->limits(new Limits(maxSeconds: 20))
            ->append(PdfSource::bytes($file, 'in.pdf'))
            ->render()
            ->bytes();
    }
}
