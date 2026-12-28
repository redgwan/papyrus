<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\InlineBoxArea;
use Papyrus\Layout\Line;
use Papyrus\Layout\LineItem;

/**
 * Paints one line. An image item's width and height are its border box, without margins,
 * and the bottom of that box sits baselineShift above the line's baseline.
 */
final class LinePainter
{
    /** @var \WeakMap<Box, \WeakMap<Box, true>> Images inside each linked inline box */
    private \WeakMap $images;

    public function __construct()
    {
        $this->images = new \WeakMap;
    }

    /**
     * @param  float  $x  Left edge of the line
     * @param  float  $y  Top of the line
     * @param  float  $width  Width of the block's content box, for percentage padding
     */
    public function paint(Line $line, Page $page, float $x, float $y, float $width): void
    {
        foreach ($line->boxes as $area) {
            // An image is painted with its item.
            if ($area->box->kind !== BoxKind::Image) {
                $this->area($line, $area, $page, $x, $y);
            }
        }
        $count = count($line->items);
        for ($i = 0; $i < $count; $i = $end) {
            $item = $line->items[$i];
            $end = $i + 1;
            if ($item->box->kind === BoxKind::Image) {
                $this->image($line, $item, $page, $x, $y, $width);

                continue;
            }
            $run = [$item];
            while ($end < $count && $line->items[$end]->box === $item->box
                && $line->items[$end]->baselineShift === $item->baselineShift) {
                $run[] = $line->items[$end++];
            }
            $this->text($line, $run, $page, $x, $y);
        }
    }

    private function area(Line $line, InlineBoxArea $area, Page $page, float $x, float $y): void
    {
        $box = $area->box;
        $style = $box->style;
        $left = $x + $area->x;
        $top = $y + $area->y;
        if ($area->isFirst) {
            if ($box->id !== null) {
                $page->add(new Destination($box->id, $left, $top));
            }
            if ($box->bookmarkLevel !== null) {
                $page->add(new Bookmark($box->bookmarkLevel, $box->bookmarkTitle, $left, $top));
            }
        }
        if (! $style->visible) {
            return;
        }
        BorderPainter::background($page, $style->backgroundColor, $left, $top, $area->width, $area->height);
        BorderPainter::borders($page, $style, $left, $top, $area->width, $area->height, right: $area->isLast, left: $area->isFirst);
        if ($box->link !== null) {
            $this->link($line, $area, $box->link, $page, $x, $y);
        }
    }

    private function link(Line $line, InlineBoxArea $area, string $target, Page $page, float $x, float $y): void
    {
        $x1 = $x + $area->x;
        $y1 = $y + $area->y;
        $x2 = $x1 + $area->width;
        $y2 = $y1 + $area->height;
        foreach ($line->items as $item) {
            if ($item->box->kind === BoxKind::Image && isset($this->imagesIn($area->box)[$item->box])) {
                $bottom = $y + $line->baseline - $item->baselineShift;
                $x1 = min($x1, $x + $item->x);
                $x2 = max($x2, $x + $item->x + $item->width);
                $y1 = min($y1, $bottom - $item->height);
                $y2 = max($y2, $bottom);
            }
        }
        if ($x2 > $x1 && $y2 > $y1) {
            $page->add(new Link($x1, $y1, $x2 - $x1, $y2 - $y1, $target));
        }
    }

    /** @return \WeakMap<Box, true> */
    private function imagesIn(Box $box): \WeakMap
    {
        if (! isset($this->images[$box])) {
            /** @var \WeakMap<Box, true> $found */
            $found = new \WeakMap;
            $stack = [$box];
            while (($current = array_pop($stack)) !== null) {
                if ($current->kind === BoxKind::Image) {
                    $found[$current] = true;
                }
                foreach ($current->children as $child) {
                    $stack[] = $child;
                }
            }
            $this->images[$box] = $found;
        }

        return $this->images[$box];
    }

    private function image(Line $line, LineItem $item, Page $page, float $x, float $y, float $container): void
    {
        $box = $item->box;
        $style = $box->style;
        $left = $x + $item->x;
        $top = $y + $line->baseline - $item->baselineShift - $item->height;
        if ($box->id !== null) {
            $page->add(new Destination($box->id, $left, $top));
        }
        if (! $style->visible) {
            return;
        }
        BorderPainter::background($page, $style->backgroundColor, $left, $top, $item->width, $item->height);
        BorderPainter::borders($page, $style, $left, $top, $item->width, $item->height);

        $edgeLeft = $style->borderLeftWidth + $style->paddingLeft->resolve($container);
        $edgeTop = $style->borderTopWidth + $style->paddingTop->resolve($container);
        $width = $item->width - $edgeLeft - $style->borderRightWidth - $style->paddingRight->resolve($container);
        $height = $item->height - $edgeTop - $style->borderBottomWidth - $style->paddingBottom->resolve($container);
        if ($box->image !== null && $width > 0 && $height > 0) {
            $page->add(new DrawImage($left + $edgeLeft, $top + $edgeTop, $width, $height, $box->image));
        }
    }

    /** @param non-empty-list<LineItem> $items Neighbours from one box, which share their decoration */
    private function text(Line $line, array $items, Page $page, float $x, float $y): void
    {
        $first = $items[0];
        $style = $first->box->style;
        $font = $first->font;
        if (! $style->visible || $style->color->alpha <= 0 || $style->fontSize <= 0 || $font === null) {
            return;
        }
        $baseline = $y + $line->baseline - $first->baselineShift;
        $last = $items[count($items) - 1];
        $left = $x + $first->x;
        $width = $last->x + $last->width - $first->x;
        $thickness = $style->fontSize / 16;
        $decorations = explode(' ', $style->textDecoration);
        $rule = static function (float $top) use ($page, $style, $left, $width, $thickness): void {
            BorderPainter::background($page, $style->color, $left, $top, $width, $thickness);
        };

        if (in_array('underline', $decorations, true)) {
            $rule($baseline + $font->descent($style->fontSize) / 2 - $thickness / 2);
        }
        if (in_array('overline', $decorations, true)) {
            $rule($baseline - $font->ascent($style->fontSize));
        }
        foreach ($items as $item) {
            if ($item->text !== '' && $item->font !== null) {
                $page->add(new DrawText($x + $item->x, $baseline, $item->text, $item->font, $style->fontSize, $style->color, $style->letterSpacing));
            }
        }
        if (in_array('line-through', $decorations, true)) {
            $rule($baseline - $font->ascent($style->fontSize) * 0.3 - $thickness / 2);
        }
    }
}
