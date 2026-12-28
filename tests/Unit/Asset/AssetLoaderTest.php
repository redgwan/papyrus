<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Asset;

use Dskripchenko\PhpPdf\Image\PdfImage;
use Papyrus\Asset\AssetLoader;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Paint\Image;
use Papyrus\PapyrusException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class AssetLoaderTest extends TestCase
{
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private string $temp;
    private string $base;
    private Warnings $warnings;

    protected function setUp(): void
    {
        $this->temp = sys_get_temp_dir() . '/papyrus-asset-' . bin2hex(random_bytes(8));
        $this->base = $this->temp . '/base';
        mkdir($this->base . '/css/img', 0700, true);
        mkdir($this->temp . '/base-evil');
        file_put_contents($this->base . '/a.txt', 'inside');
        file_put_contents($this->base . '/a b.txt', 'spaced');
        file_put_contents($this->base . '/a.png', self::png());
        file_put_contents($this->base . '/css/img/b.png', self::png());
        file_put_contents($this->temp . '/secret.txt', 'secret');
        file_put_contents($this->temp . '/base-evil/secret.txt', 'secret');
        $this->warnings = new Warnings();
    }

    protected function tearDown(): void
    {
        self::remove($this->temp);
    }

    private static function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (array_diff((array) scandir($path), ['.', '..']) as $entry) {
                self::remove($path . '/' . $entry);
            }
            rmdir($path);
        } else {
            unlink($path);
        }
    }

    private static function png(): string
    {
        return (string) base64_decode(self::PNG, true);
    }

    private static function header(int $width, int $height): string
    {
        $data = pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);

        return pack('N', 13) . 'IHDR' . $data . pack('N', crc32('IHDR' . $data));
    }

    private function loader(?Limits $limits = null): AssetLoader
    {
        return new AssetLoader($this->base, $limits ?? new Limits(), $this->warnings);
    }

    private function onlyWarning(): string
    {
        self::assertCount(1, $this->warnings->all());

        return $this->warnings->all()[0];
    }

    public function testReadsRelativeFiles(): void
    {
        $loader = $this->loader();
        self::assertSame('inside', $loader->read('a.txt'));
        self::assertSame('inside', $loader->read(" ./a%2Etxt?v=2#top\n"));
        self::assertSame('spaced', $loader->read('a%20b.txt'));
        self::assertSame('inside', $loader->read('../a.txt', 'css'));
        self::assertSame([], $this->warnings->all());
    }

    public function testDirectoryOf(): void
    {
        $loader = $this->loader();
        self::assertSame('', $loader->directoryOf('style.css'));
        self::assertSame('css', $loader->directoryOf('css/style.css?x=/y'));
        self::assertSame('css/img', $loader->directoryOf('img/c.css', 'css'));
        self::assertSame('css', $loader->directoryOf('data:text/css,a', 'css'));
        self::assertSame('css', $loader->directoryOf('http://host/x.css', 'css'));
        self::assertNotNull($loader->image('b.png', $loader->directoryOf('img/c.css', 'css')));
    }

    /** @return iterable<array{string}> */
    public static function forbidden(): iterable
    {
        $urls = [
            'http://example.com/a.png', 'HTTPS://example.com/a', 'file:///etc/passwd', 'FiLe:a.txt',
            'phar://a.phar/x', 'php://filter/resource=a.txt', 'ftp://h/a', 'expect://id', 'glob://*',
            'compress.zlib://a.txt', 'zip://a.zip#a', 'C:/a.txt', " \tphp://input", "ph\tp://input",
            "ph\0ar://x", 'ph ar://x', 'phar%3A%2F%2Fa.phar', '//host/a.txt', '%2F%2Fhost/a', '/etc/passwd',
            '%2Fetc%2Fpasswd', 'css\\..\\a.txt', 'css%5C..%5Ca.txt', 'a.txt%00.png', "a.txt\0", 'a%0A.txt',
        ];
        foreach ($urls as $url) {
            yield [$url];
        }
    }

    #[DataProvider('forbidden')]
    public function testRejectsForbiddenUrls(string $url): void
    {
        self::assertNull($this->loader()->read($url));
        self::assertNull($this->loader()->image($url));
        self::assertNotSame([], $this->warnings->all());
    }

    public function testRejectsForbiddenDirectory(): void
    {
        self::assertNull($this->loader()->read('a.txt', "css\0"));
        self::assertNull($this->loader()->read('passwd', '/etc'));
    }

    #[TestWith(['../secret.txt'])]
    #[TestWith(['%2e%2e%2fsecret.txt'])]
    #[TestWith(['%252e%252e%252fsecret.txt'])]
    #[TestWith(['css/../../secret.txt'])]
    #[TestWith(['../base-evil/secret.txt'])]
    #[TestWith(['missing.txt'])]
    #[TestWith(['../missing.txt'])]
    #[TestWith(['css'])]
    #[TestWith([''])]
    public function testOutsideAndMissingLookTheSame(string $url): void
    {
        self::assertNull($this->loader()->read($url));
        self::assertSame("Cannot load \"$url\": file not found or not allowed", $this->onlyWarning());
    }

    public function testRejectsSymlinkEscape(): void
    {
        symlink($this->temp . '/secret.txt', $this->base . '/file-link');
        symlink($this->temp . '/base-evil', $this->base . '/dir-link');
        symlink($this->base . '/a.txt', $this->base . '/good-link');
        $loader = $this->loader();
        self::assertNull($loader->read('file-link'));
        self::assertNull($loader->read('dir-link/secret.txt'));
        self::assertSame('inside', $loader->read('good-link'));
        self::assertStringNotContainsString($this->temp, implode('', $this->warnings->all()));
    }

    public function testRejectsFifo(): void
    {
        if (!function_exists('posix_mkfifo')) {
            self::markTestSkipped('posix is required');
        }
        posix_mkfifo($this->base . '/pipe', 0600);
        self::assertNull($this->loader()->read('pipe'));
    }

    public function testNoBaseDirectoryMeansNoFiles(): void
    {
        $loader = new AssetLoader(null, new Limits(), $this->warnings);
        self::assertNull($loader->read('a.txt'));
        self::assertNull($loader->image($this->base . '/a.png'));
        self::assertSame('x', $loader->read('data:,x'));
    }

    #[TestWith(['/nonexistent-papyrus'])]
    #[TestWith([''])]
    public function testBadBaseDirectoryThrows(string $base): void
    {
        $this->expectException(PapyrusException::class);
        new AssetLoader($base, new Limits(), $this->warnings);
    }

    public function testSizeLimit(): void
    {
        $loader = $this->loader(new Limits(maxAssetBytes: 6));
        self::assertSame('inside', $loader->read('a.txt'));
        self::assertSame('inside', $loader->read('data:;base64,aW5zaWRl'));
        self::assertNull($loader->read('a.png'));
        self::assertNull($loader->read('data:,1234567'));
        self::assertNull($loader->read('data:;base64,MTIzNDU2Nw=='));
        self::assertNull($loader->read('data:,' . str_repeat('a', 5000)));
        self::assertNull($loader->read('data:;base64,' . str_repeat('A', 40)));
        self::assertSame('inside', $this->loader(new Limits(maxAssetBytes: PHP_INT_MAX))->read('a.txt'));
    }

    public function testDataUrls(): void
    {
        $loader = $this->loader();
        self::assertSame('a b#c', $loader->read('data:text/css,a%20b#c'));
        self::assertSame('hi', $loader->read('DATA:text/plain;BASE64,aG%6B=#f'));
        self::assertSame('hi', $loader->read("data:;base64,aG\n k="));
        self::assertNull($loader->read('data:;base64,!!!!'));
        self::assertNull($loader->read('data:text/plain'));
        self::assertCount(2, $this->warnings->all());
    }

    public function testImagesAreCachedByResolvedPath(): void
    {
        $loader = $this->loader();
        $image = $loader->image('a.png');
        self::assertInstanceOf(Image::class, $image);
        self::assertSame([1, 1, self::png()], [$image->width, $image->height, $image->bytes]);
        self::assertSame($image, $loader->image('css/../a.png?x'));
        self::assertSame($image, $loader->image('../a.png', 'css'));
        $data = 'data:image/png;base64,' . self::PNG;
        self::assertNotNull($loader->image($data));
        self::assertSame($loader->image($data), $loader->image($data));
    }

    public function testReadsJpeg(): void
    {
        $jpeg = "\xFF\xD8\xFF\xC0" . pack('nCnnC', 11, 8, 3, 5, 1) . "\x01\x11\x00\xFF\xD9";
        $image = $this->loader()->image('data:image/jpeg,' . rawurlencode($jpeg));
        self::assertNotNull($image);
        self::assertSame([5, 3], [$image->width, $image->height]);
    }

    #[TestWith(['GIF89a', 'GIF images'])]
    #[TestWith(["RIFF\0\0\0\0WEBPVP8 ", 'WebP images'])]
    #[TestWith(['<?xml version="1.0"?><svg/>', 'SVG images'])]
    #[TestWith(['hello', 'unsupported image format'])]
    #[TestWith(["\x89PNG\r\n\x1a\ngarbage", 'corrupt image'])]
    #[TestWith(["\xFF\xD8\xFFgarbage", 'corrupt image'])]
    public function testRejectsBadImages(string $bytes, string $reason): void
    {
        file_put_contents($this->base . '/bad', $bytes);
        $loader = $this->loader();
        self::assertNull($loader->image('bad'));
        self::assertNull($loader->image('bad'));
        self::assertStringContainsString($reason, $this->onlyWarning());
    }

    public function testRejectsDecompressionBomb(): void
    {
        file_put_contents($this->base . '/bomb.png', "\x89PNG\r\n\x1a\n" . self::header(100_000, 100_000));
        self::assertNull($this->loader()->image('bomb.png'));
        self::assertStringContainsString('too many pixels', $this->onlyWarning());
    }

    public function testRejectsSecondHeaderAndMissingData(): void
    {
        $png = self::png();
        file_put_contents($this->base . '/two.png', substr($png, 0, 33) . self::header(100_000, 100_000) . substr($png, 33));
        file_put_contents($this->base . '/cut.png', substr($png, 0, 33));
        self::assertNull($this->loader()->image('two.png'));
        self::assertNull($this->loader()->image('cut.png'));
        self::assertCount(2, $this->warnings->all());
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }

    private static function build(int $width, int $height, int $depth, int $colorType, int $interlace, string $idat, string $extra = ''): string
    {
        return "\x89PNG\r\n\x1a\n"
            . self::chunk('IHDR', pack('NNCCCCC', $width, $height, $depth, $colorType, 0, 0, $interlace))
            . $extra . self::chunk('IDAT', $idat) . self::chunk('IEND', '');
    }

    private static function zeros(int $length): string
    {
        return (string) gzcompress(str_repeat("\0", $length));
    }

    /** @return iterable<string, array{string}> */
    public static function validPngs(): iterable
    {
        $palette = self::chunk('PLTE', "\0\0\0\xFF\xFF\xFF") . self::chunk('tRNS', "\0\x80");
        // Adam7 pass sizes of 8x8 RGB: 4 + 4 + 7 + 14 + 26 + 52 + 100 bytes.
        yield 'interlaced' => [self::build(8, 8, 8, 2, 1, self::zeros(207))];
        yield 'interlaced 1x1' => [self::build(1, 1, 8, 0, 1, self::zeros(2))];
        yield '16-bit RGBA' => [self::build(3, 2, 16, 6, 0, self::zeros(50))];
        yield 'palette with tRNS' => [self::build(9, 2, 1, 3, 0, self::zeros(6), $palette)];
        yield 'grey with alpha' => [self::build(3, 2, 8, 4, 0, self::zeros(14))];
    }

    #[DataProvider('validPngs')]
    public function testAcceptsValidPngs(string $png): void
    {
        file_put_contents($this->base . '/v.png', $png);
        self::assertNotNull($this->loader()->image('v.png'));
        self::assertSame([], $this->warnings->all());
        PdfImage::fromBytes($png);
    }

    /** @return iterable<string, array{string}> */
    public static function brokenData(): iterable
    {
        yield 'too short' => [self::build(4, 4, 8, 2, 0, self::zeros(51))];
        yield 'too long' => [self::build(4, 4, 8, 2, 0, self::zeros(5000))];
        yield 'not zlib' => [self::build(4, 4, 8, 2, 0, 'garbage')];
        yield 'unfinished stream' => [self::build(4, 4, 8, 2, 0, substr(self::zeros(52), 0, -4))];
        yield 'bad bit depth' => [self::build(4, 4, 4, 2, 0, self::zeros(28))];
    }

    #[DataProvider('brokenData')]
    public function testRejectsBrokenImageData(string $png): void
    {
        file_put_contents($this->base . '/x.png', $png);
        self::assertNull($this->loader()->image('x.png'));
        self::assertStringContainsString('corrupt image', $this->onlyWarning());
    }

    public function testRejectsInflationBombWithoutHoldingIt(): void
    {
        $deflater = deflate_init(ZLIB_ENCODING_DEFLATE);
        self::assertNotFalse($deflater);
        $block = str_repeat("\0", 1_000_000);
        $idat = '';
        for ($i = 0; $i < 200; $i++) {
            $idat .= deflate_add($deflater, $block, ZLIB_NO_FLUSH);
        }
        $idat .= deflate_add($deflater, '', ZLIB_FINISH);
        file_put_contents($this->base . '/z.png', self::build(10, 10, 8, 6, 0, $idat));

        memory_reset_peak_usage();
        $before = memory_get_usage();
        self::assertNull($this->loader()->image('z.png'));
        self::assertLessThan(8_000_000, memory_get_peak_usage() - $before);
        self::assertStringContainsString('corrupt image', $this->onlyWarning());
    }

    private function loaderWithoutGd(Limits $limits): AssetLoader
    {
        return new AssetLoader($this->base, $limits, $this->warnings, false);
    }

    private static function requireGd(): void
    {
        if (!function_exists('imagecreatefromstring')) {
            self::markTestSkipped('gd is required');
        }
    }

    #[TestWith([1000, 1000, 8, 6, 0, 'maxDecodedImageCost); make it smaller or enable the gd extension'])]
    #[TestWith([1, 1_000_000, 8, 4, 1, 'save it without interlacing, make it smaller or enable the gd'])]
    #[TestWith([3000, 3000, 16, 2, 1, 'save it without interlacing, make it smaller or enable the gd'])]
    public function testWithoutGdRefusesOverTheCap(int $width, int $height, int $depth, int $colorType, int $interlace, string $reason): void
    {
        file_put_contents($this->base . '/m.png', self::build($width, $height, $depth, $colorType, $interlace, self::zeros(1)));
        self::assertNull($this->loaderWithoutGd(new Limits(maxDecodedImageCost: 2_000_000))->image('m.png'));
        self::assertStringContainsString($reason, $this->onlyWarning());
    }

    public function testDecodingWorkHasADocumentBudget(): void
    {
        foreach (['a', 'b', 'c'] as $name) {
            file_put_contents($this->base . "/$name.rgba", self::build(10, 10, 8, 6, 0, self::zeros(410)));
        }
        $loader = $this->loaderWithoutGd(new Limits(maxTotalDecodedImageCost: 1000));
        self::assertNotNull($loader->image('a.rgba'));
        self::assertNotNull($loader->image('a.rgba'));
        self::assertNotNull($loader->image('b.rgba'));
        self::assertNull($loader->image('c.rgba'));
        self::assertNotNull($loader->image('a.png'));
        self::assertStringContainsString('maxTotalDecodedImageCost', $this->onlyWarning());
    }

    public function testDefaultsFitThreeLargeTransparentImages(): void
    {
        $png = self::build(2000, 2000, 8, 6, 0, self::zeros(2000 * 8001));
        foreach (['a', 'b', 'c'] as $name) {
            file_put_contents($this->base . "/$name.big", $png);
        }
        $loader = $this->loaderWithoutGd(new Limits());
        foreach (['a', 'b', 'c', 'a'] as $name) {
            self::assertSame($png, $loader->image("$name.big")?->bytes);
        }
        self::assertSame([], $this->warnings->all());
    }

    /** A half transparent red image in each form that the backend unpacks. */
    private static function translucent(string $kind): string
    {
        if ($kind === 'palette') {
            $table = self::chunk('PLTE', "\xFF\0\0") . self::chunk('tRNS', "\x80");

            return self::build(800, 400, 8, 3, 0, self::zeros(400 * 801), $table);
        }
        $image = imagecreatetruecolor(800, 400);
        self::assertNotFalse($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 255, 0, 0, 63));
        imageinterlace($image, $kind === 'interlaced');
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    #[TestWith(['rgba'])]
    #[TestWith(['interlaced'])]
    #[TestWith(['palette'])]
    public function testReducesWithGdKeepingAlphaAndNaturalSize(string $kind): void
    {
        self::requireGd();
        file_put_contents($this->base . '/r.png', self::translucent($kind));
        $image = $this->loader(new Limits(maxDecodedImageCost: 100_000))->image('r.png');
        self::assertNotNull($image);
        self::assertSame([800, 400], [$image->width, $image->height]);
        $small = imagecreatefromstring($image->bytes);
        self::assertNotFalse($small);
        self::assertEqualsWithDelta(2.0, imagesx($small) / imagesy($small), 0.05);
        self::assertLessThan(800, imagesx($small));
        $pixel = imagecolorsforindex($small, (int) imagecolorat($small, 5, 5));
        self::assertEqualsWithDelta(63, $pixel['alpha'], 1);
        self::assertGreaterThan(250, $pixel['red']);
        self::assertNotNull(PdfImage::fromBytes($image->bytes)->alphaData);
        self::assertStringContainsString(
            sprintf('reduced from 800x400 to %dx%d', imagesx($small), imagesy($small)),
            $this->onlyWarning(),
        );
    }

    public function testReducesToFitTheRemainingBudget(): void
    {
        self::requireGd();
        file_put_contents($this->base . '/a.big', self::translucent('rgba'));
        file_put_contents($this->base . '/b.big', self::translucent('rgba'));
        $loader = $this->loader(new Limits(maxTotalDecodedImageCost: 2_000_000));
        self::assertNotNull($loader->image('a.big'));
        self::assertNotNull($loader->image('b.big'));
        self::assertStringContainsString('(Limits::maxTotalDecodedImageCost)', $this->onlyWarning());
    }

    public function testRefusesConversionThatWouldNotFitInMemory(): void
    {
        self::requireGd();
        file_put_contents($this->base . '/h.png', self::build(2500, 2500, 8, 6, 0, self::zeros(2500 * 10_001)));
        $before = (string) ini_get('memory_limit');
        ini_set('memory_limit', (string) (memory_get_usage(true) + 30_000_000));
        try {
            self::assertNull($this->loader()->image('h.png'));
        } finally {
            ini_set('memory_limit', $before);
        }
        self::assertStringContainsString('memory_limit', $this->onlyWarning());
    }

    private function underMemoryLimit(int $free, AssetLoader $loader, string $file): ?Image
    {
        gc_collect_cycles();
        gc_mem_caches();
        $before = (string) ini_get('memory_limit');
        ini_set('memory_limit', (string) (memory_get_usage(true) + $free));
        try {
            return $loader->image($file);
        } finally {
            ini_set('memory_limit', $before);
        }
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testRefusesImageTheBackendCannotUnpackInMemory(bool $gd): void
    {
        file_put_contents($this->base . '/p.png', self::build(1900, 1900, 8, 6, 0, self::zeros(1900 * 7601)));
        $loader = new AssetLoader($this->base, new Limits(), $this->warnings, $gd);
        self::assertNull($this->underMemoryLimit(44_000_000, $loader, 'p.png'));
        self::assertStringContainsString('memory_limit', $this->onlyWarning());
    }

    public function testConvertsWithGdWhenTheBackendWouldNotFit(): void
    {
        self::requireGd();
        file_put_contents($this->base . '/s.png', self::build(1000, 1000, 16, 6, 0, self::zeros(1000 * 8001)));
        $image = $this->underMemoryLimit(28_000_000, $this->loader(), 's.png');
        self::assertNotNull($image);
        self::assertSame(8, ord($image->bytes[24]));
        self::assertSame([], $this->warnings->all());
    }

    public function testWarningsStayShort(): void
    {
        $loader = $this->loader(new Limits(maxTotalDecodedImageCost: 0));
        $name = str_repeat('é', 100) . '-end.png';
        file_put_contents($this->base . '/' . $name, self::build(10, 10, 8, 6, 1, self::zeros(1)));
        $loader->image($name);
        $this->loaderWithoutGd(new Limits(maxTotalDecodedImageCost: 0))->image($name);
        $loader->read('http://' . str_repeat("\xFF", 1000) . '-end.png');
        self::assertCount(3, $this->warnings->all());
        foreach ($this->warnings->all() as $warning) {
            self::assertLessThan(300, strlen($warning));
            self::assertStringContainsString('-end.png"', $warning);
            self::assertTrue(mb_check_encoding($warning, 'UTF-8'));
        }
    }

    public function testChecksImageDataBeforeUsingGd(): void
    {
        file_put_contents($this->base . '/z.png', self::build(100, 100, 8, 6, 0, self::zeros(1_000_000)));
        self::assertNull($this->loader(new Limits(maxDecodedImageCost: 100))->image('z.png'));
        self::assertStringContainsString('corrupt image', $this->onlyWarning());
    }

    public function testLongTransparencyTableCountsAsAlpha(): void
    {
        $extra = self::chunk('PLTE', "\0\0\0") . self::chunk('tRNS', str_repeat("\xFF", 256) . "\0");
        file_put_contents($this->base . '/t.png', self::build(10, 10, 8, 3, 0, self::zeros(110), $extra));
        self::assertNull($this->loaderWithoutGd(new Limits(maxDecodedImageCost: 10))->image('t.png'));
    }

    public function testConvertsSlowOpaqueInterlacedImages(): void
    {
        if (!extension_loaded('gd')) {
            self::markTestSkipped('gd is required');
        }
        file_put_contents($this->base . '/i.png', self::build(8, 8, 8, 2, 1, self::zeros(207)));
        $image = $this->loader(new Limits(maxDecodedImageCost: 100))->image('i.png');
        self::assertNotNull($image);
        self::assertSame("\0", $image->bytes[28]);
        self::assertSame([], $this->warnings->all());
        self::assertNull(PdfImage::fromBytes($image->bytes)->alphaData);
    }

    #[TestWith([2, 3])]
    #[TestWith([0, 1])]
    public function testAcceptsLargePlainPngs(int $colorType, int $channels): void
    {
        $deflater = deflate_init(ZLIB_ENCODING_DEFLATE);
        self::assertNotFalse($deflater);
        $row = str_repeat("\0", 1 + 6000 * $channels);
        $idat = '';
        for ($y = 0; $y < 4000; $y++) {
            $idat .= deflate_add($deflater, $row, ZLIB_NO_FLUSH);
        }
        $idat .= deflate_add($deflater, '', ZLIB_FINISH);
        file_put_contents($this->base . '/big.png', self::build(6000, 4000, 8, $colorType, 0, $idat));
        self::assertNotNull($this->loader()->image('big.png'));
        self::assertSame([], $this->warnings->all());
    }

    public function testAcceptsLargeJpeg(): void
    {
        $jpeg = "\xFF\xD8\xFF\xC0" . pack('nCnnC', 11, 8, 4000, 6000, 1) . "\x01\x11\x00\xFF\xD9";
        file_put_contents($this->base . '/big.jpg', $jpeg);
        self::assertNotNull($this->loader()->image('big.jpg'));
    }

    public function testWarningsTruncateLongUrls(): void
    {
        $this->loader()->read('http://example.com/' . str_repeat('é', 1000));
        self::assertLessThan(160, mb_strlen($this->onlyWarning()));
        self::assertTrue(mb_check_encoding($this->onlyWarning(), 'UTF-8'));
    }
}
