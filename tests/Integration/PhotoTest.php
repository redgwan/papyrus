<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Document;
use Papyrus\PdfResult;
use Papyrus\Tests\EndToEnd\PdfInspector;
use Papyrus\Tests\EndToEnd\Photos;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** EXIF orientation and CMYK, read back from the PDF. The page is 300 x 300 CSS pixels. */
final class PhotoTest extends TestCase
{
    private static function render(string $body): PdfResult
    {
        return (new Document('<style>@page { size: 300px 300px; margin: 0 } body { margin: 0 } img { display: block }</style>'.$body))
            ->created(new \DateTimeImmutable('2026-01-01T00:00:00Z'))
            ->render();
    }

    /**
     * Each picture drawn, as its matrix in CSS pixels with the origin at the top left of the page.
     *
     * @return list<list<float>>
     */
    private static function matrices(PdfResult $result): array
    {
        $found = [];
        foreach (PdfInspector::objects($result->bytes()) as $object) {
            preg_match_all('~((?:-?[\d.]+ ){6})cm\s*/Im\d+ Do~', (string) $object['stream'], $matches);
            foreach ($matches[1] as $numbers) {
                [$a, $b, $c, $d, $e, $f] = array_map(floatval(...), explode(' ', trim($numbers)));
                $found[] = array_map(static fn (float $v): float => round($v / 0.75, 2) + 0.0, [$a, -$b, $c, -$d, $e, 225 - $f]);
            }
        }

        return $found;
    }

    /** @return list<string> the dictionaries of the image objects */
    private static function images(PdfResult $result): array
    {
        return array_values(array_filter(
            array_column(PdfInspector::objects($result->bytes()), 'dict'),
            static fn (string $dictionary): bool => str_contains($dictionary, '/Subtype /Image'),
        ));
    }

    /** @return iterable<int, array{int, list<float>}> the natural size is 48 x 32, or 32 x 48 from 5 on */
    public static function orientations(): iterable
    {
        // a and b say where the stored width goes, c and d where its height goes up, e and f the
        // stored bottom left corner.
        yield 1 => [1, [48, 0, 0, -32, 0, 32]];
        yield 2 => [2, [-48, 0, 0, -32, 48, 32]];
        yield 3 => [3, [-48, 0, 0, 32, 48, 0]];
        yield 4 => [4, [48, 0, 0, 32, 0, 0]];
        yield 5 => [5, [0, 48, -32, 0, 32, 0]];
        yield 6 => [6, [0, 48, 32, 0, 0, 0]];
        yield 7 => [7, [0, -48, 32, 0, 0, 48]];
        yield 8 => [8, [0, -48, -32, 0, 32, 48]];
    }

    /** @param list<int> $expected */
    #[Test]
    #[DataProvider('orientations')]
    public function aPhotoIsTurnedByItsMatrixAndKeepsItsData(int $orientation, array $expected): void
    {
        $jpeg = Photos::jpeg($orientation);
        $result = self::render('<img src="'.Photos::uri($jpeg).'">');

        $this->assertEquals([$expected], self::matrices($result));
        $this->assertStringContainsString("stream\n$jpeg\nendstream", $result->bytes(), 'The file is embedded as it is');
        $this->assertStringContainsString('/Width 48 /Height 32', self::images($result)[0]);
        $this->assertSame([], $result->warnings());
    }

    #[Test]
    public function theNaturalSizeIsThatOfTheUprightPicture(): void
    {
        $uri = Photos::uri(Photos::jpeg(6));
        // 32 x 48: a set width of 64 gives a height of 96, and the next picture starts there.
        $result = self::render("<img src=\"$uri\" style=\"width: 64px\"><img src=\"$uri\" style=\"height: 24px\">");

        $this->assertEquals([[0, 96, 64, 0, 0, 0], [0, 24, 16, 0, 0, 96]], self::matrices($result));
        $this->assertCount(1, self::images($result), 'One picture used twice is embedded once');
    }

    #[Test]
    public function percentagesLimitsAndObjectFitUseTheUprightShape(): void
    {
        $uri = Photos::uri(Photos::jpeg(6));
        $result = self::render("<div style=\"width: 200px\"><img src=\"$uri\" style=\"width: 50%\"></div>"
            ."<img src=\"$uri\" style=\"width: 60px; height: 60px; object-fit: contain; object-position: left\">");

        // 100 x 150, then 40 x 60 at the left of its frame.
        $this->assertEquals([[0, 150, 100, 0, 0, 0], [0, 60, 40, 0, 0, 150]], self::matrices($result));
    }

    #[Test]
    public function backgroundsAreTurnedAndSizedUpright(): void
    {
        $uri = Photos::uri(Photos::jpeg(8));
        $result = self::render("<div style=\"width: 64px; height: 48px; background: url($uri) repeat-x\"></div>");

        $this->assertEquals([[0, -48, -32, 0, 32, 48], [0, -48, -32, 0, 64, 48]], self::matrices($result));
    }

    #[Test]
    public function aPngWithAnExifChunkIsTurnedToo(): void
    {
        $result = self::render('<img src="'.Photos::uri(Photos::png(6)).'"><img src="'.Photos::uri(Photos::png(6, late: true)).'">');

        $this->assertEquals([[0, 48, 32, 0, 0, 0], [48, 0, 0, -32, 0, 80]], self::matrices($result));
    }

    #[Test]
    public function aWatermarkPictureIsTurnedToo(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'papyrus').'.jpg';
        file_put_contents($file, Photos::jpeg(6));
        try {
            $bytes = (new Document('<p>x</p>'))->watermarkImage($file)->render()->bytes();
        } finally {
            unlink($file);
        }

        // The form of the watermark is as large as the upright picture, 24 x 36 points.
        $this->assertStringContainsString('/BBox [0 0 24.0000 36.0000]', $bytes);
    }

    /** @return iterable<string, array{string}> */
    public static function fourChannels(): iterable
    {
        yield 'CMYK with the Adobe marker' => [Photos::CMYK_ADOBE];
        yield 'CMYK without it' => [Photos::CMYK_BARE];
        yield 'YCCK' => [Photos::YCCK];
    }

    #[Test]
    #[DataProvider('fourChannels')]
    public function fourChannelPicturesAreReadAsInverted(string $base64): void
    {
        $result = self::render('<img src="data:image/jpeg;base64,'.$base64.'">');

        $this->assertStringContainsString('/ColorSpace /DeviceCMYK', self::images($result)[0]);
        $this->assertStringContainsString('/Decode [1 0 1 0 1 0 1 0]', self::images($result)[0]);
        $this->assertStringContainsString((string) base64_decode($base64, true), $result->bytes());
    }

    #[Test]
    public function otherPicturesGetNoDecodeArray(): void
    {
        $this->assertStringNotContainsString('/Decode ', self::images(self::render('<img src="'.Photos::uri(Photos::jpeg()).'">'))[0]);
    }

    #[Test]
    public function hostileExifLeavesThePictureAsItIsStored(): void
    {
        $tiff = "II*\0\xFF\xFF\xFF\xFF".str_repeat("\xFF", 60_000);
        $jpeg = Photos::withApp1(Photos::jpeg(), "Exif\0\0".$tiff);
        $result = (new Document('<img src="'.Photos::uri($jpeg).'">'))->render();

        $this->assertSame([], $result->warnings());
        $this->assertStringContainsString('36 0 0 24 ', (string) array_column(PdfInspector::contents($result->bytes()), 'content')[0]);
    }
}
