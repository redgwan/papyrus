<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Layout\BlockLayout;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\Constraints;
use Papyrus\Layout\Fragment;
use Papyrus\Layout\LineBuilder;
use Papyrus\Layout\TableModels;
use Papyrus\Paint\BackgroundPainter;
use Papyrus\Paint\ImageSource;
use Papyrus\Paint\Layers;
use Papyrus\Paint\Page;
use Papyrus\Paint\Painter;
use Papyrus\PapyrusException;
use Papyrus\Pdf\PdfBackend;
use Papyrus\Text\FontProvider;

/**
 * The page loop. Each page is laid out, painted, handed to the backend and forgotten.
 * A document that shows its page count is first laid out once without painting.
 */
final class PageRenderer
{
    public function __construct(
        private readonly FontProvider $fonts,
        private readonly Warnings $warnings,
        private readonly ?ImageSource $images = null,
    )
    {
    }

    /**
     * @param  Box  $root  Box of the root element
     * @return int The number of pages added to the backend; finishing it is up to the caller
     *
     * @throws PapyrusException when a limit is exceeded
     */
    public function render(Box $root, PageSetup $setup, PdfBackend $backend): int
    {
        return Budget::run($setup->limits->maxSeconds, fn (): int => $this->paginate($root, $setup, $backend));
    }

    private function paginate(Box $root, PageSetup $setup, PdfBackend $backend): int
    {
        $styles = new PageStyles($setup, $this->warnings);
        $width = $styles->contentWidth();
        $lines = new LineCache(new LineBuilder($this->fonts));
        $tables = new TableModels($lines, $setup->limits, $this->warnings);
        $backgrounds = new BackgroundPainter($this->images, $this->warnings, $setup->limits);
        $painter = new Painter($this->fonts, $backgrounds, new Layers($this->warnings, $setup->limits));
        $stamp = new Stamp($lines, $painter);
        $margins = new MarginBoxes($styles->styler, $lines, $stamp, $this->warnings, $setup->limits);

        $header = $setup->header;
        $footer = $setup->footer;
        // Measured with numbers as wide as allowed, so the content area is known before the count.
        $measure = function (int $largest) use (&$header, &$footer, $styles, $stamp, $width): array {
            $number = (int) str_repeat('8', min(18, strlen((string) $largest)));
            $heights = array_map(
                static fn (?Box $box): float => $box === null ? 0.0 : $stamp->layout(self::numbered($box, $number, $number), $width)->height,
                [$header, $footer],
            );
            foreach ([1, 2, 3] as $page) {
                $style = $styles->page($page);
                if ($style->height - max($style->marginTop, $heights[0]) - max($style->marginBottom, $heights[1]) < 1) {
                    $this->warnings->add('Ignored header and footer: they leave no room for content');
                    $header = $footer = null;

                    return [0.0, 0.0];
                }
            }

            return $heights;
        };
        [$headerHeight, $footerHeight] = $measure($setup->limits->maxPages);

        $area = static function (PageStyle $style) use (&$headerHeight, &$footerHeight): array {
            $top = max($style->marginTop, $headerHeight);

            return [$top, $style->height - $top - max($style->marginBottom, $footerHeight)];
        };
        $counted = function () use ($root, $styles, $area, $lines, $tables, $setup): int {
            $total = 0;
            foreach ($this->pages($root, $styles, $area, $lines, $tables, $setup) as $number => $fragment) {
                $total = $number;
            }

            return $total;
        };

        $total = 0;
        if (self::showsPageCount($header) || self::showsPageCount($footer)
            || array_any([1, 2, 3], static fn (int $number): bool => $margins->usesPageCount($styles->page($number)))) {
            $total = $counted();
            // The real count may need less room than the widest one; then the pages are counted again.
            $heights = $measure($total);
            if ($heights !== [$headerHeight, $footerHeight]) {
                [$headerHeight, $footerHeight] = $heights;
                $total = $counted();
            }
        }

        $count = 0;
        foreach ($this->pages($root, $styles, $area, $lines, $tables, $setup) as $number => $fragment) {
            $style = $styles->page($number);
            $page = new Page($style->width, $style->height);
            $backgrounds->canvas($page, $style->style);
            $offset = $root->style->marginLeft?->resolve($width) ?? 0.0;
            $painter->paint($fragment, $page, $style->marginLeft + $offset, $area($style)[0], $width);
            $margins->paint($style, $number, $total, $page);
            if ($header !== null) {
                $y = $headerHeight <= $style->marginTop / 2 ? $style->marginTop / 2 : max(0.0, $style->marginTop - $headerHeight);
                $stamp->paint($stamp->layout(self::numbered($header, $number, $total), $width), $page, $style->marginLeft, $y);
            }
            if ($footer !== null) {
                $half = $style->marginBottom / 2;
                $y = $footerHeight <= $half
                    ? $style->height - $half - $footerHeight
                    : $style->height - max($style->marginBottom, $footerHeight);
                $stamp->paint($stamp->layout(self::numbered($footer, $number, $total), $width), $page, $style->marginLeft, $y);
            }
            $backend->addPage($page);
            $count = $number;
        }

        return $count;
    }

    /**
     * @param  \Closure(PageStyle): array{float, float}  $area  top and height of the content area
     * @return \Generator<int, Fragment> by page number
     */
    private function pages(Box $root, PageStyles $styles, \Closure $area, LineCache $lines, TableModels $tables, PageSetup $setup): \Generator
    {
        $limits = $setup->limits;
        $token = null;
        $number = 0;
        /** @var \WeakMap<Box, array{float, int}> $solid */
        $solid = new \WeakMap;
        // Building the boxes left cycles behind, which layout would otherwise hold on to.
        gc_collect_cycles();
        do {
            $number++;
            if ($number > $limits->maxPages) {
                throw new PapyrusException("The document needs more than {$limits->maxPages} pages (Limits::\$maxPages).");
            }
            Budget::check();
            $lines->nextPage();
            $constraints = new Constraints($styles->contentWidth(), $area($styles->page($number))[1], true);
            // A new layout for each page, so that only the line cache outlives it.
            $layout = new BlockLayout($lines, $solid, $tables);
            $fragment = self::withoutCollector(static fn (): Fragment => $layout->layoutRoot($root, $constraints, $token));
            $token = $fragment->breakToken;

            yield $number => $fragment;
        } while ($token !== null);
    }

    /**
     * Layout creates no reference cycles, but it touches so many objects that PHP would search the
     * whole box tree for them several times per page.
     *
     * @param  \Closure(): Fragment  $layout
     */
    private static function withoutCollector(\Closure $layout): Fragment
    {
        $collects = gc_enabled();
        gc_disable();
        try {
            return $layout();
        } finally {
            if ($collects) {
                gc_enable();
            }
        }
    }

    private static function showsPageCount(?Box $box): bool
    {
        return $box !== null && (($box->kind === BoxKind::Text && str_contains($box->text, '{pages}'))
            || array_any($box->children, static fn (Box $child): bool => self::showsPageCount($child)));
    }

    /** A copy of the template with the page numbers filled in. */
    private static function numbered(Box $box, int $number, int $total): Box
    {
        $copy = clone $box;
        if ($box->kind === BoxKind::Text) {
            $copy->text = strtr($box->text, ['{page}' => (string) $number, '{pages}' => (string) $total]);
        }
        $copy->children = array_map(static fn (Box $child): Box => self::numbered($child, $number, $total), $box->children);

        return $copy;
    }
}
