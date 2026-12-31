<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Budget;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\InlineBoxArea;
use Papyrus\Layout\Line;
use Papyrus\Layout\LineItem;
use Papyrus\Layout\TextMeasurer;
use Papyrus\Text\FontProvider;

/**
 * Paints one line. An image item's width and height are its border box, without margins,
 * and the bottom of that box sits baselineShift above the line's baseline.
 */
final class LinePainter
{
    /** @var \WeakMap<Box, \WeakMap<Box, true>> Descendants of each linked inline box */
    private \WeakMap $inside;

    /** @var \WeakMap<Box, array{float, float}> Width of an inline box's first part, and of all parts so far */
    private \WeakMap $sliced;

    /** @var \WeakMap<Line, \WeakMap<Box, list<InlineBoxArea|LineItem>>> What each box has on a line */
    private \WeakMap $onLine;

    /** @var \WeakMap<Box, \WeakReference<Page>> Where the letter before a text was read out last */
    private \WeakMap $readOn;

    private readonly BackgroundPainter $backgrounds;

    private readonly Layers $layers;

    public function __construct(private readonly FontProvider $fonts, ?BackgroundPainter $backgrounds = null, ?Layers $layers = null)
    {
        $this->layers = $layers ?? new Layers;
        $this->backgrounds = $backgrounds ?? new BackgroundPainter;
        $this->sliced = new \WeakMap;
        $this->inside = new \WeakMap;
        $this->onLine = new \WeakMap;
        $this->readOn = new \WeakMap;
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
                $this->area($line, $area, $page, $x, $y, $width);
            }
        }
        $stretches = $this->stretches($line);
        $this->decorations($line, $stretches, $page, $x, $y, through: false);
        foreach ($line->items as $item) {
            if ($item->box->kind === BoxKind::Image) {
                $this->image($line, $item, $page, $x, $y, $width);
            } else {
                $this->text($line, $item, $page, $x, $y);
            }
        }
        $this->decorations($line, $stretches, $page, $x, $y, through: true);
    }

    private function area(Line $line, InlineBoxArea $area, Page $page, float $x, float $y, float $container): void
    {
        $box = $area->box;
        $style = $box->style;
        $this->layers->checkInline($style);
        $left = $x + $area->x;
        $top = $y + $area->y;
        if ($area->isFirst) {
            if ($box->id !== null) {
                $page->add(new Destination($box->id, $left, $top));
            }
            foreach ($box->notes->marks ?? [] as [$kind, $name]) {
                if ($kind === 'id') {
                    $page->add(new Destination($name, $left, $top));
                }
            }
            if ($box->bookmarkLevel !== null) {
                $page->add(new Bookmark($box->bookmarkLevel, $box->bookmarkTitle, $left, $top));
            }
        }
        if (! $style->visible) {
            return;
        }
        $this->background($area, $page, $left, $top, $container);
        BorderPainter::borders($page, $style, $left, $top, $area->width, $area->height, right: $area->rightEdge, left: $area->leftEdge);
        if ($box->link !== null) {
            $this->link($line, $area, $box->link, $page, $x, $y);
        }
    }

    /**
     * As for box-decoration-break: slice, the first part positions and sizes the image and the
     * later ones carry it on, as if the parts stood end to end.
     */
    private function background(InlineBoxArea $area, Page $page, float $left, float $top, float $container): void
    {
        $style = $area->box->style;
        $part = BoxArea::of($style, $left, $top, $area->width, $area->height, $container, right: $area->rightEdge, left: $area->leftEdge);
        $position = null;
        if (! $area->isFirst && isset($this->sliced[$area->box])) {
            [$first, $before] = $this->sliced[$area->box];
            $position = BoxArea::of($style, $left - $before, $top, $first, $area->height, $container, right: false);
            $this->sliced[$area->box] = [$first, $before + $area->width];
        } elseif (! $area->isLast) {
            $this->sliced[$area->box] = [$area->width, $area->width];
        }
        $this->backgrounds->paint($page, $style, $part, $position);
    }

    private function link(Line $line, InlineBoxArea $area, string $target, Page $page, float $x, float $y): void
    {
        // The box's own area together with those of everything inside it on this line.
        $inside = $this->inside($area->box);
        $x1 = $x + $area->x;
        $y1 = $y + $area->y;
        $x2 = $x1 + $area->width;
        $y2 = $y1 + $area->height;
        foreach ($this->parts($line, $inside) as $other) {
            // Where the element is in several places on the line, each link covers its own.
            if ($area->split && ($other->x < $area->x - 0.01 || $other->x + $other->width > $area->x + $area->width + 0.01)) {
                continue;
            }
            if ($other instanceof InlineBoxArea) {
                $x1 = min($x1, $x + $other->x);
                $x2 = max($x2, $x + $other->x + $other->width);
                $y1 = min($y1, $y + $other->y);
                $y2 = max($y2, $y + $other->y + $other->height);
            } else {
                $bottom = $y + $line->baseline - $other->baselineShift;
                $x1 = min($x1, $x + $other->x);
                $x2 = max($x2, $x + $other->x + $other->width);
                $y1 = min($y1, $bottom - $other->height);
                $y2 = max($y2, $bottom);
            }
        }
        if ($x2 > $x1 && $y2 > $y1) {
            $page->add(new Link($x1, $y1, $x2 - $x1, $y2 - $y1, $target));
        }
    }

    /**
     * The areas and images on a line that belong to the given boxes. The shorter of the two
     * lists is walked, as a line may hold very many links.
     *
     * @param  \WeakMap<Box, true>  $boxes
     * @return list<InlineBoxArea|LineItem>
     */
    private function parts(Line $line, \WeakMap $boxes): array
    {
        Budget::check();
        if (! isset($this->onLine[$line])) {
            /** @var \WeakMap<Box, list<InlineBoxArea|LineItem>> $index */
            $index = new \WeakMap;
            foreach ([...$line->boxes, ...$line->items] as $part) {
                if ($part instanceof InlineBoxArea || $part->box->kind === BoxKind::Image) {
                    $index[$part->box] = [...$index[$part->box] ?? [], $part];
                }
            }
            $this->onLine[$line] = $index;
        }
        $onLine = $this->onLine[$line];
        $found = [];
        if (count($boxes) <= count($onLine)) {
            foreach ($boxes as $box => $_) {
                array_push($found, ...$onLine[$box] ?? []);
            }
        } else {
            foreach ($onLine as $box => $parts) {
                if (isset($boxes[$box])) {
                    array_push($found, ...$parts);
                }
            }
        }

        return $found;
    }

    /** @return \WeakMap<Box, true> */
    private function inside(Box $box): \WeakMap
    {
        if (! isset($this->inside[$box])) {
            /** @var \WeakMap<Box, true> $found */
            $found = new \WeakMap;
            $stack = $box->children;
            while (($current = array_pop($stack)) !== null) {
                $found[$current] = true;
                foreach ($current->children as $child) {
                    $stack[] = $child;
                }
            }
            $this->inside[$box] = $found;
        }

        return $this->inside[$box];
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
        $close = $this->layers->open($page, $style, $left, $top, $item->width, $item->height);
        if ($close === null) {
            return;
        }
        $this->backgrounds->paint($page, $style, BoxArea::of($style, $left, $top, $item->width, $item->height, $container));
        BorderPainter::borders($page, $style, $left, $top, $item->width, $item->height);

        $edgeLeft = $style->borderLeftWidth + $style->paddingLeft->resolve($container);
        $edgeTop = $style->borderTopWidth + $style->paddingTop->resolve($container);
        $width = $item->width - $edgeLeft - $style->borderRightWidth - $style->paddingRight->resolve($container);
        $height = $item->height - $edgeTop - $style->borderBottomWidth - $style->paddingBottom->resolve($container);
        $frame = [$left + $edgeLeft, $top + $edgeTop, $width, $height];
        $picture = $box->image !== null && $style->objectFit !== null && $width > 0 && $height > 0
            ? ObjectFit::picture($style->objectFit[0], $frame, $box->image->width, $box->image->height, $style->objectFit[1]) : $frame;
        // Pictures are clipped to the frame as they have been since the first release. A rounded frame
        // clips to its curves even when the picture fits in it.
        $clip = $box->barcode !== null || $box->image !== null;
        $shape = null;
        if ($width > 0 && $height > 0 && $clip) {
            $area = BoxArea::of($style, $left, $top, $item->width, $item->height, $container);
            $shape = $area->shape('content-box');
            // A square frame has no rounded shape. Only a picture that sticks out of it needs a clip then,
            // so that a picture that fits, as with object-fit: contain, is drawn without one.
            if ($shape === null && $box->image !== null && $style->objectFit !== null && ObjectFit::overflows($picture, $frame)) {
                $shape = new RoundedRect(...$area->rectangle('content-box'));
            }
        }
        if ($shape !== null) {
            $page->add(new BeginClip([$shape]));
        }
        if ($box->barcode !== null && $width > 0 && $height > 0) {
            BarcodePainter::paint($page, $this->fonts, $box->barcode, $style, $box->barcodeText, $left + $edgeLeft, $top + $edgeTop, $width, $height);
        } elseif ($box->image !== null && $width > 0 && $height > 0) {
            $page->add(new DrawImage($picture[0], $picture[1], $picture[2], $picture[3], $box->image));
        }
        if ($shape !== null) {
            $page->add(new EndClip);
        }
        $this->layers->close($page, $close);
    }

    private function text(Line $line, LineItem $item, Page $page, float $x, float $y): void
    {
        $style = $item->box->style;
        if ($item->text !== '' && $item->font !== null && $style->visible && $style->color->alpha > 0 && $style->fontSize > 0) {
            $baseline = $y + $line->baseline - $item->baselineShift;
            $spacing = $style->letterSpacing === 0.0 ? 0.0 : TextMeasurer::spacing($item->text, $style->letterSpacing);
            $notes = $item->box->notes;
            $page->add(new DrawText($x + $item->x, $baseline, $item->text, $item->font, $style->fontSize, $style->color, $spacing, $item->rtl, $style->language,
                $notes->isUnread ?? false, ($notes->readBefore ?? '') === '' ? '' : $this->readBefore($line, $item, $page)));
        }
    }

    /**
     * The item of a box that is read first: the first from the side its paragraph starts on, or,
     * where a run of the other direction stands there, the far end of that run.
     */
    private static function firstRead(Line $line, Box $box): ?LineItem
    {
        $items = array_values(array_filter($line->items, static fn (LineItem $item): bool => $item->box === $box && $item->text !== ''));
        usort($items, static fn (LineItem $a, LineItem $b): int => $a->x <=> $b->x);
        $isRtl = $box->style->direction === 'rtl';
        $items = $isRtl ? array_reverse($items) : $items;
        $first = $items[0] ?? null;
        foreach ($items as $item) {
            if ($item->rtl === $isRtl || $item->rtl !== $first?->rtl) {
                break;
            }
            $first = $item;
        }

        return $first;
    }

    /**
     * What is read out before this item: the drop cap taken from the first word of its box, once a
     * page.
     */
    private function readBefore(Line $line, LineItem $item, Page $page): string
    {
        $box = $item->box;
        if (($this->readOn[$box] ?? null)?->get() === $page
            || $item !== self::firstRead($line, $box)) {
            return '';
        }
        $this->readOn[$box] = \WeakReference::create($page);

        $text = $box->notes->readBefore ?? '';

        // The space between the two words may be drawn here already.
        return str_starts_with($item->text, ' ') ? rtrim($text) : $text;
    }

    /**
     * For each decoration, the runs of neighbouring items that carry it. The baseline is that
     * of the least shifted text, which keeps a line straight past sub and sup.
     *
     * @return list<DecorationStretch>
     */
    private function stretches(Line $line): array
    {
        $stretches = [];
        /** @var array<int, DecorationStretch> $latest By decoration */
        $latest = [];
        foreach ($line->items as $i => $item) {
            $style = $item->box->style;
            foreach ($style->textDecoration as $decoration) {
                $id = spl_object_id($decoration);
                $stretch = $latest[$id] ?? null;
                if ($stretch === null || $stretch->last !== $i - 1) {
                    $stretches[] = $stretch = $latest[$id] = new DecorationStretch($decoration, $item->box, $i, $item->x);
                }
                $stretch->last = $i;
                $stretch->from = min($stretch->from, $item->x);
                $stretch->to = max($stretch->to, $item->x + $item->width);
                $stretch->visible = $stretch->visible || $style->visible;
                if ($item->box->kind !== BoxKind::Image
                    && ($stretch->shift === null || abs($item->baselineShift) < abs($stretch->shift))) {
                    $stretch->shift = $item->baselineShift;
                    $stretch->font = $item->font;
                }
            }
        }

        return $stretches;
    }

    /**
     * Underlines and overlines go behind the text, line-throughs over it.
     *
     * @param  list<DecorationStretch>  $stretches
     */
    private function decorations(Line $line, array $stretches, Page $page, float $x, float $y, bool $through): void
    {
        foreach ($stretches as $stretch) {
            $decoration = $stretch->decoration;
            if (! $stretch->visible || ($decoration->line === 'line-through') !== $through) {
                continue;
            }
            $size = $decoration->fontSize;
            $style = $stretch->box->style;
            $font = $stretch->font ?? $this->fonts->primary($style->fontFamily, $style->fontWeight, $style->italic);
            $baseline = $y + $line->baseline - ($stretch->shift ?? 0.0);
            $thickness = $size / 16;
            $top = match ($decoration->line) {
                'underline' => $baseline + $font->descent($size) / 2 - $thickness / 2,
                'overline' => $baseline - $font->ascent($size),
                default => $baseline - $font->ascent($size) * 0.3 - $thickness / 2,
            };
            BorderPainter::background($page, $decoration->color, $x + $stretch->from, $top, $stretch->to - $stretch->from, $thickness);
        }
    }
}
