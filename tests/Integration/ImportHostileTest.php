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

    /** A page that uses one resource, object 5. */
    private static function using(string $object, string $category = 'XObject'): string
    {
        return self::pdf([
            3 => str_replace('>>', "/Resources << /$category << /R 5 0 R >> >> >>", self::PAGE),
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

    /** @return iterable<string, array{string}> */
    public static function harmless(): iterable
    {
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

    public function testAHugeFileFailsCleanlyWithin128MB(): void
    {
        $script = <<<'PHP'
            require $argv[1];
            $pdf = "%PDF-1.7\n";
            $at = [];
            $data = str_repeat("\x01\x02\x03\x04", 7_500_000);
            foreach (['<< /Type /Catalog /Pages 2 0 R >>', '<< /Kids [3 0 R] >>', '<< /Type /Page /Resources << /XObject << /I 4 0 R >> >> >>',
                "<< /Length ".strlen($data)." >>\nstream\n$data\nendstream"] as $i => $body) {
                $at[] = strlen($pdf);
                $pdf .= ($i + 1)." 0 obj\n$body\nendobj\n";
            }
            unset($data, $body);
            $x = strlen($pdf);
            $pdf .= "xref\n1 4\n".implode('', array_map(fn ($o) => sprintf("%010d 00000 n \n", $o), $at))."trailer\n<< /Root 1 0 R >>\nstartxref\n$x\n%%EOF";
            try {
                Papyrus\Papyrus::html('x')->append(Papyrus\PdfSource::bytes($pdf))->render();
                echo 'rendered';
            } catch (Papyrus\PapyrusException $error) {
                echo $error->getMessage();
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
        self::assertStringContainsString('memory', $output);
    }

    private static function survives(string $file, string $what): void
    {
        try {
            self::import($file);
        } catch (PapyrusException $error) {
            self::assertStringNotContainsString(dirname(__DIR__, 2), $error->getMessage(), $what);
            // The general message stands for an error that was not foreseen.
            self::assertNotInstanceOf(\Error::class, $error->getPrevious(), "$what: ".$error->getPrevious());
        }
        self::assertLessThan(128 << 20, memory_get_usage(), $what);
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
