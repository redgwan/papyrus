<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Asset;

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

    public function testWarningsTruncateLongUrls(): void
    {
        $this->loader()->read('http://example.com/' . str_repeat('é', 1000));
        self::assertLessThan(160, mb_strlen($this->onlyWarning()));
        self::assertTrue(mb_check_encoding($this->onlyWarning(), 'UTF-8'));
    }
}
