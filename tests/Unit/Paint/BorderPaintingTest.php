<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Paint;

use Papyrus\Paint\Command;
use Papyrus\Paint\FillPolygon;
use Papyrus\Paint\StrokeLine;
use Papyrus\Style\BorderStyle;
use Papyrus\Style\Color;
use PHPUnit\Framework\Attributes\Test;

final class BorderPaintingTest extends PaintTestCase
{
    /**
     * @param  array<string, mixed>  $style
     * @return list<Command>
     */
    private static function bordered(array $style, float $width = 100, float $height = 50, bool $isFirst = true, bool $isLast = true): array
    {
        return self::paint(self::fragment(self::box($style), width: $width, height: $height, isFirst: $isFirst, isLast: $isLast));
    }

    /**
     * @param  list<Command>  $commands
     * @return list<list<array{float, float}>>
     */
    private static function polygons(array $commands): array
    {
        return array_map(static fn (FillPolygon $p): array => $p->points, self::only($commands, FillPolygon::class));
    }

    #[Test]
    public function oneColourGivesRectanglesThatDoNotOverlap(): void
    {
        $commands = self::bordered(['border' => [2.0, BorderStyle::Solid, self::red(0.5)]]);

        self::assertCount(4, $commands);
        self::assertSame(
            [[0.0, 0.0, 100.0, 2.0], [98.0, 2.0, 2.0, 46.0], [0.0, 48.0, 100.0, 2.0], [0.0, 2.0, 2.0, 46.0]],
            self::rects($commands),
        );
    }

    #[Test]
    public function differentColoursGiveMitredPolygons(): void
    {
        $commands = self::bordered([
            'border' => [2.0, BorderStyle::Solid, self::red()],
            'borderTopColor' => self::blue(), 'borderLeftWidth' => 10.0,
        ]);

        self::assertSame([
            [[0.0, 0.0], [100.0, 0.0], [98.0, 2.0], [10.0, 2.0]],
            [[100.0, 0.0], [100.0, 50.0], [98.0, 48.0], [98.0, 2.0]],
            [[100.0, 50.0], [0.0, 50.0], [10.0, 48.0], [98.0, 48.0]],
            [[0.0, 50.0], [0.0, 0.0], [10.0, 2.0], [10.0, 48.0]],
        ], array_map(static fn (array $p): array => array_map(static fn (array $q): array => [(float) $q[0], (float) $q[1]], $p), self::polygons($commands)));
    }

    #[Test]
    public function slicedBordersHaveNoTopOrBottom(): void
    {
        $border = ['border' => [2.0, BorderStyle::Solid, self::red()]];

        self::assertSame(
            [[98.0, 0.0, 2.0, 48.0], [0.0, 48.0, 100.0, 2.0], [0.0, 0.0, 2.0, 48.0]],
            self::rects(self::bordered($border, isFirst: false)),
        );
        self::assertSame(
            [[0.0, 0.0, 100.0, 2.0], [98.0, 2.0, 2.0, 48.0], [0.0, 2.0, 2.0, 48.0]],
            self::rects(self::bordered($border, isLast: false)),
        );
    }

    #[Test]
    public function doubleIsTwoLinesOfAThird(): void
    {
        $commands = self::bordered(['borderTopWidth' => 6.0, 'borderTopStyle' => BorderStyle::Double]);

        self::assertSame([[0.0, 0.0, 100.0, 2.0], [0.0, 4.0, 100.0, 2.0]], self::rects($commands));
    }

    #[Test]
    public function thinDoubleIsSolid(): void
    {
        $commands = self::bordered(['borderTopWidth' => 2.0, 'borderTopStyle' => BorderStyle::Double]);

        self::assertSame([[0.0, 0.0, 100.0, 2.0]], self::rects($commands));
    }

    #[Test]
    public function dashesStartAndEndAtTheCorners(): void
    {
        $lines = self::only(self::bordered(['border' => [2.0, BorderStyle::Dashed, self::red()]]), StrokeLine::class);

        self::assertCount(4, $lines);
        [$top, $right] = $lines;
        self::assertEquals([0.0, 1.0, 100.0, 1.0], [$top->x1, $top->y1, $top->x2, $top->y2]);
        // The vertical sides run between the horizontal ones.
        self::assertEquals([99.0, 2.0, 99.0, 48.0], [$right->x1, $right->y1, $right->x2, $right->y2]);
        foreach ($lines as $line) {
            $length = abs($line->x2 - $line->x1) + abs($line->y2 - $line->y1);
            self::assertEquals($line->dash[0], $line->dash[1]);
            $dashes = ($length / $line->dash[0] + 1) / 2;
            self::assertEqualsWithDelta(round($dashes), $dashes, 1e-9);
            self::assertFalse($line->roundCaps);
        }
    }

    #[Test]
    public function dotsAreRoundAndReachBothCorners(): void
    {
        $lines = self::only(self::bordered(['borderTopWidth' => 4.0, 'borderTopStyle' => BorderStyle::Dotted]), StrokeLine::class);

        self::assertCount(1, $lines);
        $top = $lines[0];
        self::assertTrue($top->roundCaps);
        self::assertEquals([2.0, 98.0, 4.0], [$top->x1, $top->x2, $top->width]);
        self::assertSame(0.0, $top->dash[0]);
        self::assertEqualsWithDelta(8.0, $top->dash[1], 0.001);
    }

    #[Test]
    public function aFilledSideTakesTheCornersNextToAStrokedOne(): void
    {
        $commands = self::bordered([
            'border' => [4.0, BorderStyle::Dashed, self::red()],
            'borderLeftStyle' => BorderStyle::Solid,
        ]);
        $top = self::only($commands, StrokeLine::class)[0];

        self::assertEquals([4.0, 100.0], [$top->x1, $top->x2]);
        self::assertEquals([[[0, 50], [0, 0], [4, 0], [4, 50]]], self::polygons($commands));
    }

    #[Test]
    public function insetAndOutsetShadeOppositeSides(): void
    {
        $grey = new Color(0.9, 0.9, 0.9);
        $inset = self::only(self::bordered(['border' => [2.0, BorderStyle::Inset, $grey]]), FillPolygon::class);
        $outset = self::only(self::bordered(['border' => [2.0, BorderStyle::Outset, $grey]]), FillPolygon::class);

        self::assertEqualsWithDelta([0.6, 0.9, 0.9, 0.6], array_map(static fn (FillPolygon $p): float => $p->color->red, $inset), 1e-9);
        self::assertEqualsWithDelta([0.9, 0.6, 0.6, 0.9], array_map(static fn (FillPolygon $p): float => $p->color->red, $outset), 1e-9);
    }

    #[Test]
    public function grooveHasTwoHalves(): void
    {
        self::assertCount(8, self::polygons(self::bordered(['border' => [4.0, BorderStyle::Groove, self::red()]])));
    }

    #[Test]
    public function widthsAreClampedToTheBox(): void
    {
        $commands = self::bordered(['border' => [10.0, BorderStyle::Solid, self::red()]], 100, 15);

        self::assertSame([[0.0, 0.0, 100.0, 10.0], [0.0, 10.0, 100.0, 5.0]], self::rects($commands));
    }
}
