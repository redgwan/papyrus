<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Document;
use Papyrus\PdfResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * object-fit and object-position on an img, read back from the content stream. The page is
 * 200 x 200 px and the image's content box is at (17, 17), 100 x 50 px, unless a test says so.
 * Positions are in CSS pixels from the top left corner.
 */
final class ObjectFitTest extends TestCase
{
    /** 40 x 10 px, a ratio of 4 to 1 */
    private const int WIDTH = 40;

    private const int HEIGHT = 10;

    private const float PAGE_POINTS = 150.0;

    private static string $png;

    public static function setUpBeforeClass(): void
    {
        $row = "\0".str_repeat("\xC0\x20\x20", self::WIDTH);
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        self::$png = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NN', self::WIDTH, self::HEIGHT)."\x08\x02\0\0\0")
            .$chunk('IDAT', (string) gzcompress(str_repeat($row, self::HEIGHT))).$chunk('IEND', '');
    }

    /** @return array{PdfResult, string} the result and the content of the page */
    private static function render(string $css): array
    {
        $uri = 'data:image/png;base64,'.base64_encode(self::$png);
        $html = '<html><head><style>@page { size: 200px 200px; margin: 0 } body { margin: 0 }'
            .' img { display: block; width: 100px; height: 50px; margin: 10px; padding: 5px; border: 2px solid #000; '
            ."$css } </style></head><body><img src=\"$uri\"></body></html>";
        $document = new Document($html);
        $document->created(new \DateTimeImmutable('2026-01-01T00:00:00Z'));
        $result = $document->render();

        return [$result, self::stream($result)];
    }

    /** The content stream that draws the picture */
    private static function stream(PdfResult $result): string
    {
        preg_match_all('/<<([^<>]*)>>\s*stream\r?\n(.*?)\r?\nendstream/s', $result->bytes(), $matches, PREG_SET_ORDER);
        foreach ($matches as [, $dictionary, $data]) {
            $data = str_contains($dictionary, '/FlateDecode') ? (string) gzuncompress($data) : $data;
            if (str_contains($data, ' Do')) {
                return $data;
            }
        }
        self::fail('No picture was drawn');
    }

    /**
     * The picture as x, y, width and height in CSS pixels, with y from the top, and whether
     * the drawing clips it.
     *
     * @return array{float, float, float, float, bool}
     */
    private static function picture(string $stream): array
    {
        if (preg_match('/([\d.\-]+) 0 0 ([\d.\-]+) ([\d.\-]+) ([\d.\-]+) cm\s*\/\w+ Do/', $stream, $m) !== 1) {
            self::fail('The picture has no placement');
        }
        [$width, $height, $x, $bottom] = [(float) $m[1] / 0.75, (float) $m[2] / 0.75, (float) $m[3] / 0.75, (float) $m[4]];
        $top = (self::PAGE_POINTS - $bottom - (float) $m[2]) / 0.75;
        $before = substr($stream, 0, (int) strpos($stream, $m[0]));
        // The clip, if any, is set before the picture is placed.
        $clipped = preg_match('/W\*? n/', $before) === 1;

        return [$x, $top, $width, $height, $clipped];
    }

    /** @return iterable<string, array{string, array{float, float, float, float, bool}}> */
    public static function fits(): iterable
    {
        // Contain: 2.5 across gives 100 x 25, centred down into the 50 px frame.
        yield 'contain' => ['object-fit: contain', [17.0, 29.5, 100.0, 25.0, false]];
        // Cover: 5 down gives 200 x 50, centred across: -50 px from the frame's edge.
        yield 'cover' => ['object-fit: cover', [-33.0, 17.0, 200.0, 50.0, true]];
        yield 'none' => ['object-fit: none', [47.0, 37.0, 40.0, 10.0, false]];
        // The picture is smaller than the frame, so scale-down keeps it at its natural size.
        yield 'scale-down' => ['object-fit: scale-down', [47.0, 37.0, 40.0, 10.0, false]];
        yield 'fill' => ['object-fit: fill', [17.0, 17.0, 100.0, 50.0, false]];
        // The offset is fixed, so fill moves the picture 10 px right and clips it.
        yield 'fill with an offset' => ['object-fit: fill; object-position: 10px 0', [27.0, 17.0, 100.0, 50.0, true]];
        yield 'cover at the right bottom' => ['object-fit: cover; object-position: right bottom', [-83.0, 17.0, 200.0, 50.0, true]];
        // 10px from the left puts the 100 px picture 10 px past the frame's edge, so it is clipped.
        yield 'contain with lengths' => ['object-fit: contain; object-position: 10px 20%', [27.0, 22.0, 100.0, 25.0, true]];
        yield 'none with a calc()' => ['object-fit: none; object-position: calc(10px + 25%) 0', [17.0 + 10 + 15, 17.0, 40.0, 10.0, false]];
    }

    /** @param array{float, float, float, float, bool} $expected */
    #[Test]
    #[DataProvider('fits')]
    public function thePictureIsPlacedAndClippedAsTheValuesSay(string $css, array $expected): void
    {
        [$result, $stream] = self::render($css);
        [$x, $y, $width, $height, $clipped] = self::picture($stream);

        $this->assertEqualsWithDelta($expected[0], $x, 0.01);
        $this->assertEqualsWithDelta($expected[1], $y, 0.01);
        $this->assertEqualsWithDelta($expected[2], $width, 0.01);
        $this->assertEqualsWithDelta($expected[3], $height, 0.01);
        $this->assertSame($expected[4], $clipped);
        $this->assertSame([], $result->warnings());
    }

    #[Test]
    public function aRoundedFrameClipsWithItsCurves(): void
    {
        [, $stream] = self::render('object-fit: cover; border-radius: 20px');
        $this->assertEqualsWithDelta(-33.0, self::picture($stream)[0], 0.01);
        $this->assertTrue(self::picture($stream)[4]);
        $before = substr($stream, 0, (int) strpos($stream, ' Do'));
        $this->assertMatchesRegularExpression('/ c\n/', $before, 'The clip follows the rounded corners');
    }

    #[Test]
    public function paddingBorderAndBackgroundStayAroundThePicture(): void
    {
        [, $stream] = self::render('object-fit: cover; background-color: #0f0');
        // The picture is clipped to the content box, so the background and border around it are drawn as before.
        $this->assertEqualsWithDelta(-33.0, self::picture($stream)[0], 0.01);
        $this->assertStringContainsString('0 1 0 rg', $stream);
        $this->assertStringContainsString('0 0 0 rg', $stream);
    }

    #[Test]
    public function anInvalidValueWarnsAndKeepsTheInitialValue(): void
    {
        [$result, $stream] = self::render('object-fit: stretchy');
        $this->assertSame(['Ignored invalid value for "object-fit": stretchy'], $result->warnings());
        $this->assertEqualsWithDelta(17.0, self::picture($stream)[0], 0.01);
    }

    #[Test]
    public function theValuesAreNotInherited(): void
    {
        $uri = 'data:image/png;base64,'.base64_encode(self::$png);
        // The first picture inherits nothing from the div, so it is fitted as fill; the second sets its own.
        $html = '<html><head><style>@page { size: 200px 200px; margin: 0 } body { margin: 0 } div { object-fit: cover }'
            .' img { width: 100px; height: 50px; display: block }</style></head><body><div>'
            ."<img src=\"$uri\"><img src=\"$uri\" style=\"object-fit: contain\"></div></body></html>";
        $document = new Document($html);
        $document->created(new \DateTimeImmutable('2026-01-01T00:00:00Z'));
        preg_match_all('/([\d.\-]+) 0 0 ([\d.\-]+) ([\d.\-]+) ([\d.\-]+) cm/', self::stream($document->render()), $matches, PREG_SET_ORDER);

        $this->assertCount(2, $matches);
        // Each match is [width, height, x, bottom] in points; the page is 150 pt high.
        $pictures = array_map(static fn (array $m): array => [
            (float) $m[3] / 0.75,
            (150 - (float) $m[4] - (float) $m[2]) / 0.75,
            (float) $m[1] / 0.75,
            (float) $m[2] / 0.75,
        ], $matches);
        // The first takes fill: 100 x 50 at the top. The second is contain in its own box below it: 100 x 25, centred down.
        $this->assertSame([[0.0, 0.0, 100.0, 50.0], [0.0, 62.5, 100.0, 25.0]], $pictures);
    }
}
