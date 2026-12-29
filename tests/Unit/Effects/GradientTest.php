<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Effects;

use Papyrus\Css\Parser;
use Papyrus\Css\Values;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Paint\GradientFill;
use Papyrus\Paint\Gradients;
use Papyrus\Style\Color;
use Papyrus\Style\Gradient;
use Papyrus\Style\Length;
use PHPUnit\Framework\Attributes\Test;

final class GradientTest extends EffectsTestCase
{
    private static function red(float $alpha = 1.0): Color
    {
        return new Color(1, 0, 0, $alpha);
    }

    private static function blue(float $alpha = 1.0): Color
    {
        return new Color(0, 0, 1, $alpha);
    }

    #[Test]
    public function theLineRunsAcrossTheBoxAtItsAngle(): void
    {
        $fill = (new Gradients)->fill(new Gradient([[self::red(), null], [self::blue(), null]], angle: 90), 200, 100);

        self::assertInstanceOf(GradientFill::class, $fill);
        self::assertEqualsWithDelta([0.0, 50.0, 200.0, 50.0], $fill->coords, 1e-9);
    }

    #[Test]
    public function aCornerGivesTheOtherCornersOneColour(): void
    {
        $fill = (new Gradients)->fill(new Gradient([[self::red(), null], [self::blue(), null]], corner: [1, 1]), 200, 100);

        self::assertInstanceOf(GradientFill::class, $fill);
        [$x0, $y0, $x1, $y1] = $fill->coords;
        // The diagonal from the top right to the bottom left is at right angles to the line.
        self::assertEqualsWithDelta(0.0, ($x1 - $x0) * -200 + ($y1 - $y0) * 100, 1e-6);
    }

    #[Test]
    public function positionsAreSpacedAndHardEdgesKeptAsSegments(): void
    {
        $stops = [[self::red(), null], [self::red(), new Length(0, 30)], [self::blue(), new Length(0, 10)], [self::blue(), null]];
        $fill = (new Gradients)->fill(new Gradient($stops, angle: 90), 100, 10);

        self::assertInstanceOf(GradientFill::class, $fill);
        // A position before the one before it moves up to it, which makes an edge at 30%.
        self::assertSame([[0.0, 0.3], [0.3, 1.0]], array_map(static fn (array $s): array => [$s[0], $s[1]], $fill->segments));
    }

    #[Test]
    public function transparentStopsTakeTheHueOfTheirNeighbour(): void
    {
        $fill = (new Gradients)->fill(new Gradient([[new Color(0, 0, 0, 0), null], [self::red(), null]]), 10, 10);

        self::assertInstanceOf(GradientFill::class, $fill);
        self::assertEquals(self::red(0), $fill->segments[0][2]);
    }

    #[Test]
    public function aRepeatIsWrittenOutUpToTheLimit(): void
    {
        $gradient = new Gradient([[self::red(), new Length(0)], [self::blue(), new Length(10)]], repeating: true, angle: 90);
        $fill = (new Gradients)->fill($gradient, 100, 10);
        self::assertInstanceOf(GradientFill::class, $fill);
        self::assertCount(10, $fill->segments);

        $warnings = new Warnings;
        $solid = (new Gradients($warnings, new Limits(maxGradientStops: 5)))->fill($gradient, 100, 10);
        self::assertInstanceOf(Color::class, $solid);
        self::assertEqualsWithDelta(0.5, $solid->red, 1e-9);
        self::assertStringContainsString('maxGradientStops', $warnings->all()[0] ?? '');
    }

    #[Test]
    public function theStopsOfADocumentAreLimited(): void
    {
        $gradients = new Gradients(new Warnings, new Limits(maxTotalGradientStops: 1));
        $gradient = new Gradient([[self::red(), null], [self::blue(), null]]);

        self::assertInstanceOf(GradientFill::class, $gradients->fill($gradient, 10, 10));
        self::assertInstanceOf(Color::class, $gradients->fill($gradient, 10, 10));
    }

    #[Test]
    public function radiiCannotBeNegative(): void
    {
        $gradient = new Gradient([[self::red(), new Length(-50)], [self::blue(), new Length(50)]], radial: true, circle: true);
        $fill = (new Gradients)->fill($gradient, 100, 100);

        self::assertInstanceOf(GradientFill::class, $fill);
        self::assertSame(0.0, $fill->coords[2]);
        self::assertEqualsWithDelta(0.5, $fill->segments[0][2]->red, 1e-9);
    }

    #[Test]
    public function gradientsAreShadingsAndAlphaIsASoftMask(): void
    {
        $result = self::render('div { width: 100px; height: 50px; background: linear-gradient(red, rgb(0 0 255 / 50%) 50%, lime) }');
        $pdf = $result->bytes();

        self::assertSame([], $result->warnings());
        self::assertStringContainsString('/ShadingType 2', $pdf);
        self::assertStringContainsString('/FunctionType 3', $pdf);
        self::assertStringContainsString('/SMask << /Type /Mask /S /Luminosity', $pdf);
        self::assertStringContainsString('/Group << /Type /Group /S /Transparency /CS /DeviceRGB >>', $pdf);
        self::assertStringNotContainsString('/Subtype /Image', $pdf);
        self::assertStringContainsString('/Sh1 sh', self::streams($result));
    }

    #[Test]
    public function aRadialGradientOnAWideBoxIsAStretchedCircle(): void
    {
        $result = self::render('div { width: 200px; height: 50px; background: radial-gradient(red, blue) }');

        self::assertStringContainsString('/ShadingType 3', $result->bytes());
        self::assertStringContainsString('0.75 0 0 -0.1875', self::streams($result));
    }

    #[Test]
    public function rulesWithTheSameFunctionKeepTheirOwnStops(): void
    {
        $result = self::render(
            'div { height: 9px; background: linear-gradient(red, red) } p { height: 9px; background: linear-gradient(blue, blue) }',
            '<div></div><p></p>',
        );

        self::assertStringContainsString('/C0 [1 0 0]', $result->bytes());
        self::assertStringContainsString('/C0 [0 0 1]', $result->bytes());
    }

    #[Test]
    public function stopsBeyondTheMostAreLeftOut(): void
    {
        $result = self::render('div { height: 9px; background: linear-gradient('.str_repeat('red, ', 5000).'blue) }');

        self::assertStringContainsString('more than 100 colour stops', implode(' ', $result->warnings()));
    }

    #[Test]
    public function badAndUnsupportedGradientsWarn(): void
    {
        foreach (['linear-gradient(red)', 'linear-gradient(10px, red, blue)', 'linear-gradient(red, 10%)',
            'radial-gradient(circle 10px 20px, red, blue)', 'conic-gradient(red, blue)'] as $value) {
            self::assertNotSame([], self::render("div { height: 9px; background-image: $value }")->warnings(), $value);
        }
    }
}
