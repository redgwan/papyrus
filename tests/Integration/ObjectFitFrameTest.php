<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Document;
use Papyrus\PdfResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * object-fit with the inheritance rules, rounded and square frames, and the clip read back from
 * the content stream. Page 200 x 200 px; an img is 100 x 50 px with a 5 px padding and 2 px border,
 * so its content box is at (17, 17). Positions are CSS pixels from the top left corner.
 */
final class ObjectFitFrameTest extends TestCase
{
    private const string IMG = 'img { display: block; width: 100px; height: 50px; margin: 10px; padding: 5px; border: 2px solid #000 }';

    private const float PAGE_POINTS = 150.0;

    /** A PNG of the given size, one colour */
    private static function png(int $width, int $height): string
    {
        $row = "\0".str_repeat("\xC0\x20\x20", $width);
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NN', $width, $height)."\x08\x02\0\0\0")
            .$chunk('IDAT', (string) gzcompress(str_repeat($row, $height))).$chunk('IEND', '');
    }

    /** @return array{PdfResult, string} the result and every decoded content stream, joined */
    private static function render(string $css, string $body, string $png = ''): array
    {
        $png = $png === '' ? self::png(40, 10) : $png;
        $uri = 'data:image/png;base64,'.base64_encode($png);
        $html = '<html><head><style>@page { size: 200px 200px; margin: 0 } body { margin: 0 } '.self::IMG.' '.$css
            .'</style></head><body>'.str_replace('SRC', $uri, $body).'</body></html>';
        $document = new Document($html);
        $document->created(new \DateTimeImmutable('2026-01-01T00:00:00Z'));
        $result = $document->render();

        preg_match_all('/<<([^<>]*)>>\s*stream\r?\n(.*?)\r?\nendstream/s', $result->bytes(), $matches, PREG_SET_ORDER);
        $streams = '';
        foreach ($matches as [, $dictionary, $data]) {
            $streams .= str_contains($dictionary, '/FlateDecode') ? (string) gzuncompress($data) : $data;
        }

        return [$result, $streams];
    }

    /** @return array{float, float, float, float} the first picture: x, y, width and height in CSS pixels */
    private static function picture(string $streams): array
    {
        if (preg_match('/([\d.\-]+) 0 0 ([\d.\-]+) ([\d.\-]+) ([\d.\-]+) cm\s*\/\w+ Do/', $streams, $m) !== 1) {
            self::fail('No picture was drawn');
        }

        return [(float) $m[3] / 0.75, (self::PAGE_POINTS - (float) $m[4] - (float) $m[2]) / 0.75, (float) $m[1] / 0.75, (float) $m[2] / 0.75];
    }

    /** The clip that applies to the first picture: its path, from the last q before the clip operator. */
    private static function clip(string $streams): ?string
    {
        $before = substr($streams, 0, (int) strpos($streams, ' Do'));
        if (preg_match('/W\*? n/', $before, $m, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }
        $end = $m[0][1] + strlen($m[0][0]);
        $start = (int) strrpos(substr($before, 0, $end), "q\n");

        return substr($before, $start, $end - $start);
    }

    /** @return list<array{float, float}> every point of a clip path, in points */
    private static function points(string $clip): array
    {
        preg_match_all('/(-?\d+(?:\.\d+)?) (-?\d+(?:\.\d+)?)/', $clip, $pairs, PREG_SET_ORDER);

        $points = array_map(static fn (array $p): array => [(float) $p[1], (float) $p[2]], $pairs);

        return $points === [] ? self::fail('The clip has no points') : $points;
    }

    /**
     * @param  list<float>  $values
     * @return array{float, float} the smallest and largest of the values
     */
    private static function bounds(array $values): array
    {
        return $values === [] ? self::fail('No values') : [min($values), max($values)];
    }

    #[Test]
    public function inheritTakesTheValueOfTheParent(): void
    {
        [, $streams] = self::render('div { object-fit: cover } img { object-fit: inherit }', '<div><img src="SRC"></div>');

        $this->assertEqualsWithDelta([-33.0, 17.0, 200.0, 50.0], self::picture($streams), 0.01);
    }

    /** @return iterable<string, array{string}> */
    public static function resets(): iterable
    {
        yield 'initial' => ['initial'];
        yield 'unset, which does not inherit' => ['unset'];
    }

    #[Test]
    #[DataProvider('resets')]
    public function initialAndUnsetGiveTheInitialValueNotTheParents(string $keyword): void
    {
        [, $streams] = self::render("div { object-fit: cover } img { object-fit: contain } .r { object-fit: $keyword }", '<div><img class="r" src="SRC"></div>');

        // Fill, at the frame: the picture is stretched, not fitted and not inherited.
        $this->assertEqualsWithDelta([17.0, 17.0, 100.0, 50.0], self::picture($streams), 0.01);
    }

    /** @return iterable<string, array{string}> */
    public static function roundedFits(): iterable
    {
        yield 'fill' => ['object-fit: fill'];
        yield 'contain' => ['object-fit: contain'];
        yield 'cover' => ['object-fit: cover'];
        yield 'none' => ['object-fit: none'];
        yield 'scale-down' => ['object-fit: scale-down'];
        yield 'only a position' => ['object-position: 10px 0'];
    }

    /** A rounded frame clips to its curves whether or not the picture fits in it. */
    #[Test]
    #[DataProvider('roundedFits')]
    public function aRoundedFrameClipsEvenWhenThePictureFits(string $css): void
    {
        [, $streams] = self::render("img { $css; width: 100px; height: 100px; border-radius: 50% }", '<img src="SRC">');
        $clip = self::clip($streams);

        $this->assertNotNull($clip, 'The circle clips the picture');
        $this->assertStringContainsString(" c\n", $clip, 'The clip is made of curves');
    }

    #[Test]
    public function aPictureThatFitsASquareFrameIsNotClipped(): void
    {
        // A 2:1 picture contains into a 2:1 frame exactly, so nothing sticks out.
        [, $streams] = self::render('img { object-fit: contain }', '<img src="SRC">', self::png(40, 20));

        $this->assertNull(self::clip($streams));
        $this->assertEqualsWithDelta([17.0, 17.0, 100.0, 50.0], self::picture($streams), 0.01);
    }

    #[Test]
    public function aRoundedFrameClipsAContainedTwoToOnePicture(): void
    {
        [, $streams] = self::render('img { object-fit: contain; border-radius: 20px }', '<img src="SRC">', self::png(40, 20));

        $this->assertNotNull(self::clip($streams));
        $this->assertStringContainsString(" c\n", self::clip($streams));
    }

    #[Test]
    public function theClipFollowsTheContentBoxInsideBorderAndPadding(): void
    {
        // The content box is 17 to 117 px across and 17 to 67 px down: 12.75 to 87.75 pt, and y from the bottom.
        [, $streams] = self::render('img { object-fit: cover }', '<img src="SRC">');
        $points = self::points(self::clip($streams) ?? self::fail('No clip'));

        $this->assertEqualsWithDelta([12.75, 87.75], self::bounds(array_column($points, 0)), 0.01);
        $this->assertEqualsWithDelta([99.75, 137.25], self::bounds(array_column($points, 1)), 0.01);
    }

    #[Test]
    public function theRoundedClipFollowsTheContentBoxToo(): void
    {
        [, $streams] = self::render('img { object-fit: cover; border-radius: 20px }', '<img src="SRC">');
        $points = self::points(self::clip($streams) ?? self::fail('No clip'));

        $this->assertEqualsWithDelta([12.75, 87.75], self::bounds(array_column($points, 0)), 0.01);
        $this->assertEqualsWithDelta([99.75, 137.25], self::bounds(array_column($points, 1)), 0.01);
    }

    #[Test]
    public function aZeroSizeFrameDrawsNothingAndWarnsNothing(): void
    {
        [$result, $streams] = self::render('img { object-fit: cover; width: 0; height: 0; padding: 0; border: 0 }', '<img src="SRC">');

        $this->assertSame([], $result->warnings());
        $this->assertStringNotContainsString(' Do', $streams);
    }

    /** Browsers reject three values for object-position, so the declaration before it stays. */
    #[Test]
    public function aThreeValuePositionIsRejectedAndTheEarlierOneStays(): void
    {
        [$result, $streams] = self::render('img { object-fit: none; object-position: right bottom; object-position: left 25% top }', '<img src="SRC">');

        $this->assertSame(['Ignored invalid value for "object-position": left 25% top'], $result->warnings());
        // Right bottom: 60 px free across and 40 down, so the 40 x 10 picture starts at (77, 57).
        $this->assertEqualsWithDelta([77.0, 57.0, 40.0, 10.0], self::picture($streams), 0.01);
    }

    /** Four values and a calc() are still accepted. */
    #[Test]
    #[DataProvider('acceptedPositions')]
    public function theOneTwoAndFourValueFormsAreAccepted(string $position, float $x): void
    {
        [$result, $streams] = self::render("img { object-fit: none; object-position: $position }", '<img src="SRC">');

        $this->assertSame([], $result->warnings());
        // The vertical offset is 0 of the 40 px free space, so the picture's top edge is at the frame's top, 17.
        $this->assertEqualsWithDelta([$x, 17.0], [self::picture($streams)[0], self::picture($streams)[1]], 0.01);
    }

    /** @return iterable<string, array{string, float}> */
    public static function acceptedPositions(): iterable
    {
        // Free space is 60 px across: 10px, or 25 % of it, is added to the frame's left edge at 17.
        yield 'four values' => ['left 10px top 0', 27.0];
        yield 'calc' => ['calc(10px + 25%) 0', 42.0];
    }
}
