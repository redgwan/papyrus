<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Barcode\Symbol;
use Papyrus\Style\Color;

/** Draws a code as filled rectangles; the background and the quiet zone show through. */
final class BarcodePainter
{
    /**
     * Each run reaches this far into the next module (CSS pixels). Two runs that only touch
     * leave a faint line in many viewers, and this overlap hides it.
     */
    private const float OVERLAP = 0.05;

    public static function paint(Page $page, Symbol $symbol, Color $color, float $x, float $y, float $width, float $height): void
    {
        if ($symbol->square) {
            $side = min($width, $height);
            $x += ($width - $side) / 2;
            $y += ($height - $side) / 2;
            $width = $side;
            $height = $side;
        }
        $moduleWidth = $width / $symbol->columns;
        $moduleHeight = $height / $symbol->rows;
        foreach ($symbol->runs as [$column, $row, $runWidth, $runHeight]) {
            $page->add(new FillRect(
                $x + $column * $moduleWidth,
                $y + $row * $moduleHeight,
                $runWidth * $moduleWidth + self::OVERLAP,
                $runHeight * $moduleHeight + self::OVERLAP,
                $color,
            ));
        }
    }
}
