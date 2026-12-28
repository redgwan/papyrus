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
use Papyrus\Style\ComputedStyle;

/** Lays out and paints a box outside the page flow: headers, footers and margin boxes. */
final class Stamp
{
    public function __construct(private readonly InlineLayout $inline, private readonly Painter $painter)
    {
    }

    /** The fragment's height includes the box's margins; its only visible child is the box. */
    public function layout(Box $box, float $width): Fragment
    {
        $style = new ComputedStyle(display: 'block');
        $wrapper = new Box(BoxKind::Block, $style);
        // The second child keeps the painter from taking the box's background for the page's.
        $wrapper->children = [$box, new Box(BoxKind::Block, $style)];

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
}
