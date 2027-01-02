<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Paint;

use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\Line;
use Papyrus\Paint\DrawText;
use Papyrus\Paint\FillPolygon;
use PHPUnit\Framework\Attributes\Test;

final class MarkerTest extends PaintTestCase
{
    /** @param array<string, mixed> $style */
    private static function li(array $style = [], string $marker = '1.'): Box
    {
        $box = self::box(['fontSize' => 10.0, 'lineHeight' => 20.0, ...$style]);
        $box->marker = $marker;

        return $box;
    }

    private static function words(string $text, float $y = 0): Line
    {
        return self::line([self::item(self::box(kind: BoxKind::Text), $text)], y: $y);
    }

    #[Test]
    public function markerHangsLeftOfTheContentOnTheFirstBaseline(): void
    {
        $li = self::li(['paddingLeft' => 4, 'color' => self::red()]);
        $commands = self::paint(self::fragment($li, lines: [self::words('a'), self::words('b', 20)]), 50, 10);

        // Content starts at 54; the marker is 10 wide and ends 5 before it.
        self::assertSame([['a', 54.0, 25.0], ['1.', 39.0, 25.0], ['b', 54.0, 45.0]], self::texts($commands));
        self::assertEquals(self::red(), self::only($commands, DrawText::class)[1]->color);
    }

    #[Test]
    public function markerUsesTheFirstLineOfADescendant(): void
    {
        $li = self::li();
        $empty = self::fragment(self::box(), height: 0);
        $block = self::fragment(self::box(), 30, 7, lines: [self::words('a'), self::words('b', 20)]);
        $wrapper = self::fragment(self::box(), children: [$empty, $block]);
        $commands = self::paint(self::fragment($li, children: [$wrapper]), 50, 0);

        self::assertSame([['a', 80.0, 22.0], ['1.', 35.0, 22.0], ['b', 80.0, 42.0]], self::texts($commands));
    }

    #[Test]
    public function nestedItemsShareALine(): void
    {
        $inner = self::fragment(self::li(marker: 'b'), 20, 0, lines: [self::words('x')]);
        $commands = self::paint(self::fragment(self::li(marker: 'a'), children: [$inner]), 50, 0);

        self::assertSame([['x', 70.0, 15.0], ['a', 40.0, 15.0], ['b', 60.0, 15.0]], self::texts($commands));
    }

    #[Test]
    public function laterFragmentsHaveNoMarker(): void
    {
        $commands = self::paint(self::fragment(self::li(), lines: [self::words('a')], isFirst: false), 50, 0);

        self::assertSame([['a', 50.0, 15.0]], self::texts($commands));
    }

    #[Test]
    public function anItemWithoutLinesUsesItsLineHeight(): void
    {
        $sibling = self::fragment(self::box(), 0, 30, lines: [self::words('a')]);
        $li = self::fragment(self::li(['paddingTop' => 3]), height: 23);
        $commands = self::paint(self::fragment(self::box(), children: [$li, $sibling]), 50, 0);

        // Half-leading 5, ascent 8, below 3 of padding. The sibling's line is left alone.
        self::assertSame([['1.', 35.0, 16.0], ['a', 50.0, 45.0]], self::texts($commands));
    }

    #[Test]
    public function hiddenItemsHaveNoMarker(): void
    {
        self::assertSame([], self::paint(self::fragment(self::li(['visible' => false]))));
    }

    #[Test]
    public function bulletsAreShapesAroundHalfTheXHeight(): void
    {
        foreach (['•' => 24, '◦' => 50] as $bullet => $count) {
            $commands = self::paint(self::fragment(self::li(marker: $bullet), lines: [self::words('a')]), 50, 0);
            $shape = self::only($commands, FillPolygon::class)[0];

            self::assertCount($count, $shape->points);
            $xs = array_column($shape->points, 0);
            $ys = array_column($shape->points, 1);
            // 3.5 wide, ending 5 left of the content; centred 2.7 above the baseline at 15.
            self::assertEqualsWithDelta([41.5, 45.0, 10.55, 14.05], [min($xs), max($xs), min($ys), max($ys)], 0.001);
            self::assertSame([['a', 50.0, 15.0]], self::texts($commands));
        }
        $square = self::paint(self::fragment(self::li(marker: '▪'), lines: [self::words('a')]), 50, 0);

        self::assertSame([[41.5, 10.55, 3.5, 3.5]], self::rects($square));
    }
}
