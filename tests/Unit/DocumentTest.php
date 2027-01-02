<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit;

use Papyrus\Document;
use Papyrus\Papyrus;
use Papyrus\PapyrusException;
use Papyrus\PdfResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DocumentTest extends TestCase
{
    /** @var list<string> */
    private array $paths = [];

    protected function tearDown(): void
    {
        foreach (array_reverse($this->paths) as $path) {
            is_dir($path) ? @rmdir($path) : @unlink($path);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function invalidLengths(): iterable
    {
        yield 'unknown unit' => ['20 furlongs'];
        yield 'negative' => ['-5mm'];
        yield 'empty' => [''];
        yield 'unit only' => ['mm'];
        yield 'exponent' => ['1e3mm'];
        yield 'trailing text' => ['20mm2'];
        yield 'keyword' => ['auto'];
        yield 'comma decimal' => ['1,5mm'];
        yield 'percentage' => ['10%'];
        yield 'infinite' => [str_repeat('9', 400).'mm'];
    }

    #[DataProvider('invalidLengths')]
    public function testInvalidLengthIsRejectedWithItsText(string $length): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('"'.$length.'"');
        Papyrus::html('<p>x</p>')->page('A4', $length);
    }

    /** @return iterable<string, array{string|array<mixed>}> */
    public static function invalidSizes(): iterable
    {
        yield 'unknown name' => ['A7'];
        yield 'empty name' => [''];
        yield 'one length' => [['10mm']];
        yield 'three lengths' => [['10mm', '10mm', '10mm']];
        yield 'not a list' => [['width' => '10mm', 'height' => '10mm']];
        yield 'number, not string' => [[10, 10]];
        yield 'zero' => [['0mm', '10mm']];
        yield 'bad length' => [['10mm', 'tall']];
        yield 'larger than a PDF page' => [['20000px', '10mm']];
    }

    /** @param string|array<mixed> $size */
    #[DataProvider('invalidSizes')]
    public function testInvalidSizeIsRejected(string|array $size): void
    {
        $this->expectException(PapyrusException::class);
        Papyrus::html('<p>x</p>')->page($size);
    }

    public function testMarginArrayNeedsFourLengths(): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('four lengths');
        Papyrus::html('<p>x</p>')->page('A4', ['10mm', '10mm', '10mm']);
    }

    public function testMarginArrayEntriesMustBeStrings(): void
    {
        $this->expectException(PapyrusException::class);
        Papyrus::html('<p>x</p>')->page('A4', ['10mm', 10, '10mm', '10mm']);
    }

    public function testMarginsThatLeaveNoRoomAreRejected(): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('no room');
        Papyrus::html('<p>x</p>')->page('A4', '150mm');
    }

    public function testSettersReturnTheSameDocument(): void
    {
        $document = Papyrus::html('<p>x</p>');

        self::assertSame($document, $document->page('letter', '1in', true));
        self::assertSame($document, $document->header('<p>h</p>'));
        self::assertSame($document, $document->footer('<p>f</p>'));
        self::assertSame($document, $document->css('p { color: red }'));
        self::assertSame($document, $document->title('t'));
        self::assertSame($document, $document->author('a'));
        self::assertSame($document, $document->subject('s'));
        self::assertSame($document, $document->keywords('k'));
        self::assertSame($document, $document->language('en'));
        self::assertSame($document, $document->created(new \DateTimeImmutable('2026-01-01')));
        self::assertSame($document, $document->baseUrl('https://example.com/'));
        self::assertSame($document, $document->limits(new \Papyrus\Limits()));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidBaseUrls(): iterable
    {
        yield 'no scheme' => ['example.com/docs/'];
        yield 'file scheme' => ['file:///etc/'];
        yield 'no host' => ['https://'];
        yield 'empty' => [''];
    }

    #[DataProvider('invalidBaseUrls')]
    public function testBaseUrlMustBeAbsoluteHttp(string $url): void
    {
        $this->expectException(PapyrusException::class);
        Papyrus::html('<p>x</p>')->baseUrl($url);
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function invalidFonts(): iterable
    {
        $font = dirname(__DIR__, 2).'/resources/fonts/NotoSans-Regular.ttf';
        yield 'blank family' => [' ', $font, 400];
        yield 'weight zero' => ['Brand', $font, 0];
        yield 'weight too heavy' => ['Brand', $font, 1001];
        yield 'missing file' => ['Brand', dirname(__DIR__).'/missing.ttf', 400];
        yield 'directory' => ['Brand', dirname(__DIR__), 400];
    }

    #[DataProvider('invalidFonts')]
    public function testFontNeedsAFamilyAWeightAndAReadableFile(string $family, string $path, int $weight): void
    {
        $this->expectException(PapyrusException::class);
        Papyrus::html('<p>x</p>')->font($family, $path, $weight);
    }

    public function testBaseDirectoryMustExist(): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('does not exist');
        Papyrus::html('<p>x</p>', dirname(__DIR__).'/no-such-directory');
    }

    public function testMissingHtmlFileIsReported(): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('Cannot read the HTML file');
        Papyrus::file(dirname(__DIR__).'/no-such-file.html');
    }

    public function testHtmlFileIsReadAndItsDirectoryIsTheBase(): void
    {
        $directory = $this->directory();
        file_put_contents("$directory/page.html", '<p>From a file</p>');

        self::assertInstanceOf(Document::class, Papyrus::file("$directory/page.html"));
        self::assertInstanceOf(Document::class, Papyrus::html('<p>x</p>', $directory));
    }

    public function testSaveWritesBytesBesideTheTarget(): void
    {
        $directory = $this->directory();
        $result = new PdfResult('%PDF-1.4 fake', 1, []);

        $result->save("$directory/out.pdf");

        self::assertSame('%PDF-1.4 fake', file_get_contents("$directory/out.pdf"));
        self::assertSame(['out.pdf'], array_values(array_diff(scandir($directory) ?: [], ['.', '..'])));
    }

    public function testSaveFailureThrowsAndLeavesNoTemporaryFile(): void
    {
        $directory = $this->directory();
        // A directory in the way makes the final rename fail.
        mkdir("$directory/taken.pdf");
        $this->paths[] = "$directory/taken.pdf";
        $result = new PdfResult('%PDF-1.4 fake', 1, []);

        try {
            $result->save("$directory/taken.pdf");
            self::fail('Expected the save to fail');
        } catch (PapyrusException $error) {
            self::assertStringContainsString('taken.pdf', $error->getMessage());
        }
        self::assertSame([], array_values(array_diff(scandir($directory) ?: [], ['.', '..', 'taken.pdf'])));
    }

    public function testSaveToAMissingDirectoryThrows(): void
    {
        $result = new PdfResult('%PDF-1.4 fake', 1, []);

        $this->expectException(PapyrusException::class);
        $result->save(dirname(__DIR__).'/no-such-directory/out.pdf');
    }

    /** @return iterable<string, array{int, int}> umask and the mode of a new file */
    public static function umasks(): iterable
    {
        yield 'umask 0077' => [0077, 0600];
        yield 'umask 0022' => [0022, 0644];
    }

    #[DataProvider('umasks')]
    public function testNewFileGetsTheModeANormalFileWould(int $umask, int $mode): void
    {
        $directory = $this->directory();
        $previous = umask($umask);
        try {
            (new PdfResult('%PDF-1.4 fake', 1, []))->save("$directory/new.pdf");
        } finally {
            umask($previous);
        }

        self::assertSame($mode, fileperms("$directory/new.pdf") & 0777);
    }

    /** @return iterable<string, array{int}> */
    public static function umaskValues(): iterable
    {
        yield 'umask 0077' => [0077];
        yield 'umask 0022' => [0022];
    }

    #[DataProvider('umaskValues')]
    public function testExistingFileKeepsItsMode(int $umask): void
    {
        $directory = $this->directory();
        file_put_contents("$directory/kept.pdf", 'old');
        chmod("$directory/kept.pdf", 0640);
        $previous = umask($umask);
        try {
            (new PdfResult('%PDF-1.4 fake', 1, []))->save("$directory/kept.pdf");
        } finally {
            umask($previous);
        }

        self::assertSame(0640, fileperms("$directory/kept.pdf") & 0777);
        self::assertSame('%PDF-1.4 fake', file_get_contents("$directory/kept.pdf"));
    }

    public function testMissingDirectoryIsSaidPlainlyAndNothingIsWritten(): void
    {
        $directory = dirname(__DIR__).'/no-such-directory';

        try {
            (new PdfResult('%PDF-1.4 fake', 1, []))->save("$directory/out.pdf");
            self::fail('Expected the save to fail');
        } catch (PapyrusException $error) {
            self::assertStringContainsString('the directory does not exist', $error->getMessage());
        }
        self::assertDirectoryDoesNotExist($directory);
    }

    public function testUnwritableDirectoryIsSaidPlainly(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            self::markTestSkipped('root can write to a directory without write permission');
        }
        $directory = $this->directory();
        chmod($directory, 0555);

        try {
            (new PdfResult('%PDF-1.4 fake', 1, []))->save("$directory/out.pdf");
            self::fail('Expected the save to fail');
        } catch (PapyrusException $error) {
            self::assertStringContainsString('the directory is not writable', $error->getMessage());
        } finally {
            chmod($directory, 0755);
        }
    }

    public function testResultReportsItsParts(): void
    {
        $result = new PdfResult('bytes', 3, ['one', 'two']);

        self::assertSame('bytes', $result->bytes());
        self::assertSame(3, $result->pageCount());
        self::assertSame(['one', 'two'], $result->warnings());
    }

    private function directory(): string
    {
        $path = sys_get_temp_dir().'/papyrus-test-'.bin2hex(random_bytes(6));
        mkdir($path);
        $this->paths[] = $path;

        return $path;
    }
}
