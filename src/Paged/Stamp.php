<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Layout\BlockLayout;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\Constraints;
use Papyrus\Layout\Fragment;
use Papyrus\Layout\InlineLayout;
use Papyrus\Paint\Bookmark;
use Papyrus\Paint\Destination;
use Papyrus\Paint\Page;
use Papyrus\Paint\Painter;
use Papyrus\Style\Color;
use Papyrus\Style\ComputedStyle;

/** Lays out and paints a box outside the page flow: headers, footers and margin boxes. */
final class Stamp
{
    public function __construct(private readonly InlineLayout $inline, private readonly Painter $painter)
    {
    }

    /** The fragment's height includes the box's margins; its only child is the box. */
    public function layout(Box $box, float $width): Fragment
    {
        $style = new ComputedStyle(display: 'block');
        $wrapper = new Box(BoxKind::Block, $style);
        $wrapper->children = [self::unbroken($box)];

        return (new BlockLayout($this->inline))->layoutRoot($wrapper, new Constraints($width, 1e9, true));
    }

    /** Anchors and bookmarks are left out, as the box may repeat on every page. */
    public function paint(Fragment $fragment, Page $page, float $x, float $y): void
    {
        $scratch = new Page($page->width, $page->height);
        $this->painter->paint($fragment, $scratch, $x, $y, $fragment->width);
        foreach ($scratch->commands as $command) {
            if (! $command instanceof Destination && ! $command instanceof Bookmark) {
                $page->add($command);
            }
        }
    }

    /**
     * A header or footer document without the backgrounds of its root and body. Shared CSS
     * meant for the page, such as a letterhead, would otherwise be painted again in the band.
     */
    public static function withoutPageBackground(Box $root): Box
    {
        $bare = static fn (Box $box): Box => self::restyled($box, new ComputedStyle(...array_replace(
            get_object_vars($box->style),
            ['backgroundColor' => new Color(0, 0, 0, 0), 'backgroundImage' => [null]],
        )));
        $copy = $bare($root);
        $copy->children = array_map(static fn (Box $child): Box => $child->isBody ? $bare($child) : $child, $root->children);

        return $copy;
    }

    /** A copy with another style; the style is readonly, so the box is built anew. */
    private static function restyled(Box $box, ComputedStyle $style): Box
    {
        $copy = new Box($box->kind, $style);
        foreach (get_object_vars($box) as $name => $value) {
            if ($name !== 'kind' && $name !== 'style') {
                $copy->$name = $value;
            }
        }

        return $copy;
    }

    /** The box without forced breaks and the body mark; itself when it has neither. */
    private static function unbroken(Box $box): Box
    {
        $children = array_map(self::unbroken(...), $box->children);
        $style = $box->style;
        $forced = $style->breakBefore === 'page' || $style->breakAfter === 'page';
        if (! $forced && ! $box->isBody && $children === $box->children) {
            return $box;
        }
        if ($forced) {
            $style = new ComputedStyle(...array_replace(get_object_vars($style), ['breakBefore' => 'auto', 'breakAfter' => 'auto']));
        }
        $copy = self::restyled($box, $style);
        $copy->children = $children;
        $copy->isBody = false;

        return $copy;
    }
}
