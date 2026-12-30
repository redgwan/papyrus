<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Effects;

use Papyrus\Paint\RoundedRect;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;
use PHPUnit\Framework\Attributes\Test;

final class RadiusTest extends EffectsTestCase
{
    #[Test]
    public function percentagesAreOfTheWidthAndTheHeight(): void
    {
        $radius = [new Length(0, 50), new Length(0, 50)];
        $rect = RoundedRect::of(new ComputedStyle(borderTopLeftRadius: $radius), 0, 0, 200, 100);

        self::assertSame([100.0, 50.0], $rect?->radii[0]);
        self::assertSame([0.0, 0.0], $rect->radii[1]);
    }

    #[Test]
    public function overlappingRadiiShrinkTogether(): void
    {
        $huge = [new Length(1e11), new Length(1e11)];
        $small = [new Length(10), new Length(10)];
        $rect = new ComputedStyle(borderTopLeftRadius: $huge, borderTopRightRadius: $huge, borderBottomLeftRadius: $small);
        $rect = RoundedRect::of($rect, 0, 0, 100, 40);

        self::assertNotNull($rect);
        self::assertEqualsWithDelta(40.0, $rect->radii[0][1], 0.001);
        self::assertLessThanOrEqual(100.001, $rect->radii[0][0] + $rect->radii[1][0]);
    }

    #[Test]
    public function innerCurvesLoseTheBorderWidthsAndCutEdgesAreSquare(): void
    {
        $radius = [new Length(20), new Length(20)];
        $style = new ComputedStyle(
            borderTopLeftRadius: $radius,
            borderTopRightRadius: $radius,
            borderBottomRightRadius: $radius,
            borderBottomLeftRadius: $radius,
        );
        $inner = RoundedRect::of($style, 0, 0, 100, 100)?->inset(5, 25, 5, 10);
        self::assertNotNull($inner);
        self::assertSame([[10.0, 15.0], [0.0, 0.0]], [$inner->radii[0], $inner->radii[1]]);

        $sliced = RoundedRect::of($style, 0, 0, 100, 100, bottom: false);
        self::assertSame([[20.0, 20.0], [0.0, 0.0]], [$sliced?->radii[1], $sliced?->radii[2]]);
    }

    #[Test]
    public function collapsedBordersIgnoreRadius(): void
    {
        $radius = [new Length(9), new Length(9)];
        $cell = new ComputedStyle(display: 'table-cell', borderCollapse: true, borderTopLeftRadius: $radius);
        $inside = new ComputedStyle(display: 'block', borderCollapse: true, borderTopLeftRadius: $radius);

        self::assertNull(RoundedRect::of($cell, 0, 0, 50, 50));
        self::assertNotNull(RoundedRect::of($inside, 0, 0, 50, 50));
    }

    #[Test]
    public function backgroundsAndBordersFollowTheCurve(): void
    {
        $pdf = self::streams(self::render('div { width: 100px; height: 50px; background: red; border-radius: 10px / 20px; border: 2px solid blue }'));

        self::assertStringContainsString('1 0 0 rg', $pdf);
        self::assertStringContainsString('0 0 1 rg', $pdf);
        self::assertSame(12, preg_match_all('/ c\n/', $pdf), 'one outline for the background, two for the border');
        self::assertStringContainsString("f*\nQ", $pdf);
    }

    #[Test]
    public function sidesThatDifferAreClippedToTheirWedges(): void
    {
        $pdf = self::streams(self::render('div { width: 100px; height: 50px; border-radius: 10px;'
            .' border-style: solid; border-width: 1px 2px 3px 4px; border-color: red lime blue black }'));

        self::assertSame(4, substr_count($pdf, "W* n\n"));
    }

    #[Test]
    public function imagesAreClipped(): void
    {
        $png = base64_encode(self::png());
        $pdf = self::streams(self::render('img { width: 40px; height: 40px; border-radius: 50% }', "<img src='data:image/png;base64,$png'>"));

        self::assertMatchesRegularExpression('/q\n[^Q]* c\n[^Q]*W\* n\nq\n30 0 0 30 [\d.]+ [\d.]+ cm\n\/Im1 Do\nQ\nQ/', $pdf);
    }

    #[Test]
    public function aBoxWithoutRadiusIsDrawnAsBefore(): void
    {
        $css = 'div { width: 100px; height: 50px; background: red; border: 2px solid blue }';

        self::assertSame(self::render($css)->bytes(), self::render($css.' div { border-radius: 0 }')->bytes());
    }

    private static function png(): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NN', 1, 1)."\x08\x02\0\0\0")
            .$chunk('IDAT', (string) gzcompress("\0\xFF\0\0")).$chunk('IEND', '');
    }

    /**
     * @return iterable<string, array{string, list<array{int, int}>, list<array{int, int}>}> CSS, pixels
     *                                              that must stay white and pixels that must be painted
     */
    public static function missingSides(): iterable
    {
        $square = 'width: 100px; height: 100px; border-radius: 30px;';
        $left = [[0, 45], [0, 50], [0, 55], [1, 50]];
        $right = [[99, 45], [99, 50], [99, 55], [100, 50]];
        $bottom = [[45, 99], [50, 99], [55, 99], [50, 100]];
        $top = [[45, 0], [50, 0], [55, 0], [50, 1]];
        yield 'top only' => ["$square border-top: 10px solid red", [...$left, ...$right, ...$bottom], [[50, 4], [30, 4], [70, 4]]];
        yield 'top only, dashed' => ["$square border-top: 4px dashed red", [...$left, ...$right, ...$bottom], []];
        yield 'left only' => ["$square border-left: 10px solid red", [...$top, ...$right, ...$bottom], [[4, 30], [4, 50], [4, 70]]];
        yield 'all but the bottom' => ["$square border: 10px solid red; border-bottom: 0", $bottom, [[4, 50], [50, 4], [95, 50]]];
        yield 'two colours, none across' => [
            "$square border-top: 10px solid red; border-bottom: 10px solid blue", [...$left, ...$right], [[50, 4], [50, 95]],
        ];
        yield 'underline below rounded corners' => [
            'width: 200px; height: 18px; border-bottom: 3px solid red; border-radius: 24px 24px 0 0',
            [[100, 8]], [[0, 16], [5, 16], [23, 16], [100, 16], [177, 16], [194, 16], [199, 16]],
        ];
        yield 'line above rounded corners' => [
            'width: 200px; height: 18px; border-top: 3px solid red; border-radius: 0 0 24px 24px',
            [[100, 8]], [[0, 1], [5, 1], [23, 1], [177, 1], [194, 1], [199, 1]],
        ];
        yield 'one large corner away from the side' => [
            'width: 100px; height: 40px; border-bottom: 6px solid red; border-radius: 60px 0 0 0',
            [[50, 10]], [[5, 36], [20, 36], [50, 36], [99, 36]],
        ];
        yield 'thick top, thin left' => [
            'width: 80px; height: 80px; border-top: 30px solid red; border-left: 4px solid red; border-radius: 100px 0 0 0',
            [[60, 70]], [[50, 20], [70, 5], [70, 28], [2, 70]],
        ];
        yield 'two colours, a side wider than half' => [
            'width: 32px; height: 140px; border-right: 30px solid red; border-bottom: 30px solid blue; border-radius: 0 100px 30px 4px',
            [[0, 60]], [[8, 25], [12, 49], [16, 70], [15, 119]],
        ];
    }

    /** @return iterable<string, array{string, list<array{int, int, string}>}> */
    public static function opposites(): iterable
    {
        yield 'below' => [
            'width: 150px; height: 60px; border-width: 10px 0; border-color: red green blue; border-radius: 0 0 0 60px',
            [[3, 5, 'ff0000'], [40, 5, 'ff0000'], [140, 5, 'ff0000'], [100, 55, '0000ff']],
        ];
        yield 'above' => [
            'width: 150px; height: 60px; border-width: 10px 0; border-color: red green blue; border-radius: 60px 0 0 0',
            [[3, 55, '0000ff'], [40, 55, '0000ff'], [100, 5, 'ff0000']],
        ];
        yield 'beside' => [
            'width: 60px; height: 150px; border-width: 0 10px; border-color: red green blue lime; border-radius: 60px 0 0 0',
            [[55, 3, '008000'], [55, 40, '008000'], [5, 100, '00ff00']],
        ];
        yield 'see-through' => [
            'width: 150px; height: 190px; border-width: 67px 0; border-color: rgba(255,0,0,.5) green rgba(0,0,255,.5); border-radius: 3px 100px 0 40px / 300px 20px 0 40px',
            [[10, 130, '7f7fff'], [40, 150, '7f7fff'], [100, 180, '7f7fff'], [60, 30, 'ff7f7f']],
        ];
    }

    /** @param  list<array{int, int, string}>  $points */
    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('opposites')]
    public function aLargeCornerLeavesTheOppositeBorderAlone(string $css, array $points): void
    {
        $image = self::pixels("border-style: solid; $css");

        foreach ($points as [$x, $y, $color]) {
            self::assertSame($color, $image($x, $y), "at $x, $y");
        }
    }

    #[Test]
    public function dotsBesideALargeCornerAreAllThere(): void
    {
        $image = self::pixels('width: 80px; height: 80px; border-bottom: 6px dotted red; border-radius: 100px 0 0 0');
        $painted = 0;
        for ($x = 0; $x < 80; $x++) {
            $painted += (int) ($image($x, 77) !== 'ffffff');
        }

        self::assertGreaterThan(20, $painted);
    }

    /** @return \Closure(int, int): string the colour of a CSS pixel of a box at the top left */
    private static function pixels(string $css): \Closure
    {
        if (trim((string) shell_exec('command -v pdftoppm')) === '') {
            self::markTestSkipped('pdftoppm is not installed.');
        }
        $result = self::render("div { box-sizing: border-box; $css }");
        $file = (string) tempnam(sys_get_temp_dir(), 'papyrus');
        file_put_contents($file, $result->bytes());
        // At 96 dpi a CSS pixel is a pixel.
        $image = (string) shell_exec('pdftoppm -r 96 '.escapeshellarg($file));
        unlink($file);
        self::assertStringStartsWith("P6\n400 400\n255\n", $image);
        $start = strlen("P6\n400 400\n255\n");

        return static fn (int $x, int $y): string => bin2hex(substr($image, $start + 3 * (400 * $y + $x), 3));
    }

    /**
     * @param  list<array{int, int}>  $white
     * @param  list<array{int, int}>  $painted
     */
    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('missingSides')]
    public function sidesWithoutWidthPaintNothingAndTheOthersAllOfTheirs(string $css, array $white, array $painted): void
    {
        $image = self::pixels($css);

        foreach ($white as [$x, $y]) {
            self::assertSame('ffffff', $image($x, $y), "at $x, $y");
        }
        foreach ($painted as [$x, $y]) {
            self::assertNotSame('ffffff', $image($x, $y), "at $x, $y");
        }
    }
}
