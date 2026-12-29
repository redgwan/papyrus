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
}
