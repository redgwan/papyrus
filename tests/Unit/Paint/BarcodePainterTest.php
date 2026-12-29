<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Paint;

use Papyrus\Barcode\Barcodes;
use Papyrus\Paint\BarcodePainter;
use Papyrus\Paint\FillRect;
use Papyrus\Paint\Page;
use Papyrus\Style\Color;
use PHPUnit\Framework\TestCase;

final class BarcodePainterTest extends TestCase
{
    public function testASquareCodeIsCentredAndFittedToItsSmallerSide(): void
    {
        $page = new Page(300, 300);
        BarcodePainter::paint($page, Barcodes::make('qr', 'HELLO WORLD', 'Q'), new Color(0, 0, 0), 10, 20, 200, 100);

        // 100 x 100 at x = 60, y = 20; the overlap of 0.05 may reach one pixel further.
        foreach (self::rects($page) as $rect) {
            self::assertGreaterThanOrEqual(60.0, $rect->x);
            self::assertGreaterThanOrEqual(20.0, $rect->y);
            self::assertLessThanOrEqual(160.05, $rect->x + $rect->width);
            self::assertLessThanOrEqual(120.05, $rect->y + $rect->height);
        }
        // The finder pattern starts after the four-module quiet zone: 60 + 4 * 100 / 29.
        /** @var non-empty-list<float> $lefts */
        $lefts = array_map(static fn (FillRect $r): float => $r->x, self::rects($page));
        $left = min($lefts);
        self::assertEqualsWithDelta(60 + 4 * 100 / 29, $left, 0.01);
    }

    public function testALinearCodeFillsTheBoxAndUsesTheColour(): void
    {
        $page = new Page(300, 300);
        $red = new Color(255, 0, 0);
        BarcodePainter::paint($page, Barcodes::make('ean13', '4006381333931', 'M'), $red, 0, 0, 143.75, 60);

        $rects = self::rects($page);
        self::assertNotEmpty($rects);
        foreach ($rects as $rect) {
            self::assertEqualsWithDelta(60.0, $rect->height, 0.1);
            self::assertSame($red, $rect->color);
        }
    }

    /** @return list<FillRect> */
    private static function rects(Page $page): array
    {
        return array_values(array_filter($page->commands, static fn (object $c): bool => $c instanceof FillRect));
    }
}
