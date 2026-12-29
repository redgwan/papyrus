<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Barcode\Symbol;
use Papyrus\Style\ComputedStyle;
use Papyrus\Text\FontProvider;

/** Draws a code, and under a linear code its value if asked; the background shows through. */
final class BarcodePainter
{
    /** Height of the text under the bars, its gap included, in font sizes */
    public const float TEXT_LINE = 1.4;

    /** Space between the bars and the line of text, in font sizes */
    private const float TEXT_GAP = 0.15;

    public static function paint(
        Page $page,
        FontProvider $fonts,
        Symbol $symbol,
        ComputedStyle $style,
        bool $withText,
        float $x,
        float $y,
        float $width,
        float $height,
    ): void {
        if ($symbol->square) {
            $side = min($width, $height);
            $x += ($width - $side) / 2;
            $y += ($height - $side) / 2;
            $width = $side;
            $height = $side;
        } elseif ($withText && $symbol->label !== '') {
            // The text takes at most half of the height.
            $line = min(self::TEXT_LINE * $style->fontSize, $height / 2);
            $height -= $line;
            self::text($page, $fonts, $symbol->label, $style, $x, $y + $height, $width, $line);
        }
        $page->add(new DrawBarcode($x, $y, $width / $symbol->columns, $height / $symbol->rows, $symbol, $style->color));
    }

    /** Centres the value in a line under the bars, made smaller if it is wider than the code. */
    private static function text(Page $page, FontProvider $fonts, string $text, ComputedStyle $style, float $x, float $top, float $width, float $line): void
    {
        $size = $line / self::TEXT_LINE;
        if ($size <= 0) {
            return;
        }
        $runs = [];
        $total = 0.0;
        foreach ($fonts->runs($text, $style->fontFamily, $style->fontWeight, $style->italic) as $run) {
            $advance = $run['font']->width($run['text'], $size);
            $runs[] = [$run, $advance];
            $total += $advance;
        }
        $scale = $total > $width ? $width / $total : 1.0;
        $font = $fonts->primary($style->fontFamily, $style->fontWeight, $style->italic);
        $size *= $scale;
        $top += self::TEXT_GAP * $size;
        $line -= self::TEXT_GAP * $size;
        $baseline = $top + ($line - $font->ascent($size) - $font->descent($size)) / 2 + $font->ascent($size);
        $at = $x + ($width - $total * $scale) / 2;
        foreach ($runs as [$run, $advance]) {
            $page->add(new DrawText($at, $baseline, $run['text'], $run['font'], $size, $style->color, 0.0));
            $at += $advance * $scale;
        }
    }
}
