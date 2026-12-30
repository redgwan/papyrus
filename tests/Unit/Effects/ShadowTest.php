<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Effects;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Paint\BoxArea;
use Papyrus\Paint\FillShape;
use Papyrus\Paint\Page;
use Papyrus\Paint\RoundedRect;
use Papyrus\Paint\Shadows;
use Papyrus\Style\BoxShadow;
use Papyrus\Style\Color;
use Papyrus\Style\ComputedStyle;
use PHPUnit\Framework\Attributes\Test;

final class ShadowTest extends EffectsTestCase
{
    /**
     * @param  list<BoxShadow>  $shadows
     * @return list<FillShape>
     */
    private static function fills(array $shadows, ?Shadows $painter = null, bool $inset = false): array
    {
        $page = new Page(200, 200);
        $style = new ComputedStyle(boxShadow: $shadows);
        $area = new BoxArea(10, 10, 100, 50);
        $painter ??= new Shadows;
        $inset ? $painter->inner($page, $style, $area) : $painter->outer($page, $style, $area);

        return array_values(array_filter($page->commands, static fn ($c): bool => $c instanceof FillShape));
    }

    #[Test]
    public function aSharpShadowIsOneShapeMovedAndSpread(): void
    {
        $fills = self::fills([new BoxShadow(5, 7, 0, 2, new Color(0, 0, 0))]);

        self::assertCount(1, $fills);
        $shape = $fills[0]->shapes[0];
        self::assertInstanceOf(RoundedRect::class, $shape);
        self::assertSame([13.0, 15.0, 104.0, 54.0], [$shape->x, $shape->y, $shape->width, $shape->height]);
    }

    #[Test]
    public function aBlurredShadowAddsUpToItsColour(): void
    {
        $fills = self::fills([new BoxShadow(0, 0, 10, 0, new Color(0, 0, 0, 0.6))]);

        self::assertGreaterThan(5, count($fills));
        $left = 1.0;
        foreach ($fills as $fill) {
            $left *= 1 - $fill->color->alpha;
        }
        self::assertEqualsWithDelta(0.4, $left, 0.005);
    }

    #[Test]
    public function theLimitLeavesSharpShadows(): void
    {
        $warnings = new Warnings;
        $painter = new Shadows($warnings, new Limits(maxShadowLayers: 3));

        self::assertCount(1, self::fills([new BoxShadow(0, 0, 10, 0, new Color(0, 0, 0))], $painter));
        self::assertStringContainsString('maxShadowLayers', $warnings->all()[0] ?? '');
    }

    #[Test]
    public function outerShadowsStayOutsideTheBoxAndInsetOnesInside(): void
    {
        $outer = self::render('div { width: 50px; height: 20px; box-shadow: 3px 3px red }');
        self::assertSame([], $outer->warnings());
        self::assertStringContainsString("W* n\nq 1 0 0 rg\n", self::streams($outer));

        $inset = self::fills([new BoxShadow(2, 2, 0, 0, new Color(0, 0, 0), true)], inset: true);
        self::assertCount(2, $inset[0]->shapes);
    }

    #[Test]
    public function extremeAndWrongValuesAreHarmless(): void
    {
        $huge = self::render('div { height: 9px; box-shadow: 1e11px -1e11px 1e11px 1e11px red, inset 0 0 1e11px 1e11px blue }');
        self::assertStringStartsWith('%PDF', $huge->bytes());
        foreach (['1px', '1px 1px -1px', '1px red 1px', '1px 1px 1px 1px 1px'] as $value) {
            self::assertNotSame([], self::render("div { box-shadow: $value }")->warnings(), $value);
        }
    }

    #[Test]
    public function aSpreadGrowsSmallRadiiLess(): void
    {
        $radius = static fn (float $r): array => [new \Papyrus\Style\Length($r), new \Papyrus\Style\Length($r)];
        $style = new ComputedStyle(
            boxShadow: [new BoxShadow(0, 0, 0, 20, new Color(0, 0, 0))],
            borderTopLeftRadius: $radius(4),
            borderTopRightRadius: $radius(30),
        );
        $page = new Page(200, 200);
        $box = RoundedRect::of($style, 50, 50, 100, 100);
        self::assertNotNull($box);
        (new Shadows)->outer($page, $style, new BoxArea(50, 50, 100, 100, rounded: $box));
        $fills = array_values(array_filter($page->commands, static fn ($c): bool => $c instanceof FillShape));
        $shape = $fills[0]->shapes[0];
        self::assertInstanceOf(RoundedRect::class, $shape);

        // 4 + 20 * (1 + (4 / 20 - 1)^3); a radius beyond the spread grows by all of it; square stays.
        self::assertEqualsWithDelta(13.76, $shape->radii[0][0], 1e-9);
        self::assertSame(50.0, $shape->radii[1][0]);
        self::assertSame(0.0, $shape->radii[2][0]);
    }

    #[Test]
    public function collapsedCellsWarn(): void
    {
        $result = self::render(
            'table { border-collapse: collapse } td { box-shadow: 1px 1px red }',
            '<table><tr><td>a</td></tr></table>',
        );

        self::assertStringContainsString('"box-shadow" on cells', implode(' ', $result->warnings()));
    }
}
