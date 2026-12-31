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
use Papyrus\Style\CounterFormat;
use Papyrus\Text\FontProvider;

/**
 * The page loop. Each page is laid out, painted, handed to the backend and forgotten.
 * A document that shows its page count is first laid out once without painting, and one
 * that shows the page numbers of targets until those no longer change.
 */
final class PageRenderer
{
    /** Layouts without painting, at most, until page numbers settle */
    private const int MAX_PASSES = 5;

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
        $measure = function (int $largest, array $numbers = []) use (&$header, &$footer, $styles, $stamp, $width): array {
            $number = str_repeat('8', min(18, strlen((string) $largest)));
            $heights = [0.0, 0.0];
            // With formats of its own, "{page}" is measured with what each of them writes.
            foreach ($numbers === [] ? [$number] : $numbers as $page) {
                Budget::check();
                foreach ([$header, $footer] as $i => $box) {
                    if ($box !== null) {
                        $heights[$i] = max($heights[$i], $stamp->layout(self::numbered($box, $page, $number), $width)->height);
                    }
                }
            }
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
        $needs = $root->notes?->needs;
        $renumbers = ($needs->renumbers ?? false) || $styles->numbersPages() || $setup->pageFormat !== null;
        [$headerHeight, $footerHeight] = $measure($setup->limits->maxPages);

        $area = static function (PageStyle $style) use (&$headerHeight, &$footerHeight): array {
            $top = max($style->marginTop, $headerHeight);

            return [$top, $style->height - $top - max($style->marginBottom, $footerHeight)];
        };
        $footnotes = $needs->footnotes ?? [];
        if ($footnotes !== []) {
            // Computed anew in each pass, but warned about once.
            FootnoteArea::all($styles, $this->warnings);
        }
        $noteNumbers = $footnotes !== [] && $styles->numbersFootnotes() ? new FootnoteNumbers($footnotes, $styles) : null;
        $numbers = $needs === null || $needs->numbers === [] ? null : new PageNumbers($needs->numbers);
        // Lines and table columns depend on the numbers, so a new pass with numbers measures anew.
        $fresh = function () use (&$lines, &$tables, $setup): void {
            $lines = new LineCache(new LineBuilder($this->fonts));
            $tables = new TableModels($lines, $setup->limits, $this->warnings);
        };
        // A number that starts again may be wider than any page count, so it is counted before it is measured.
        $shows = self::shows($header, '{pages}') || self::shows($footer, '{pages}')
            || ($renumbers && (self::shows($header, '{page}') || self::shows($footer, '{page}')))
            || array_any([1, 2, 3], static fn (int $number): bool => $margins->usesPageCount($styles->page($number)));
        $found = null;
        $counted = function () use ($root, $styles, $area, &$lines, &$tables, $setup, $numbers, $noteNumbers, $fresh, &$found, $renumbers, $shows): int {
            if ($numbers !== null || $noteNumbers !== null) {
                $fresh();
            }
            // Headers and footers are measured with the numbers the pages show.
            if ($numbers !== null || ($shows && $renumbers)) {
                $found = new PageMarks($styles, $setup->pageFormat);
            }
            $total = 0;
            foreach ($this->pages($root, $styles, $area, $lines, $tables, $setup) as $number => $content) {
                $total = $number;
                $found?->read($content->flow, $number, $content->notes);
                $noteNumbers?->read($content, $number);
            }

            return $total;
        };

        $total = 0;
        // With the widest of the page count and the numbers that the last pass showed.
        $measured = static function () use ($measure, &$total, &$found, $renumbers): array {
            $widest = $renumbers ? $found?->widest() ?? 0 : 0;

            return $measure(strlen((string) $widest) > strlen((string) $total) ? $widest : $total, $found?->widestTexts() ?? []);
        };
        for ($pass = 1; $shows || $numbers !== null || $noteNumbers !== null; $pass++) {
            $total = $counted();
            if ($pass === 2 && $numbers === null && $noteNumbers === null) {
                if ($renumbers) {
                    // Moved blocks may have brought out a wider number. No further pass, so the room only grows.
                    $heights = $measured();
                    $headerHeight = max($headerHeight, $heights[0]);
                    $footerHeight = max($footerHeight, $heights[1]);
                }
                break;
            }
            $changed = false;
            if ($shows) {
                // The real count may need less room than the widest one; then the pages are counted again.
                $heights = $measured();
                $changed = $heights !== [$headerHeight, $footerHeight];
                [$headerHeight, $footerHeight] = $heights;
            }
            if ($numbers !== null && $numbers->update($found ?? new PageMarks)) {
                $changed = true;
            }
            $areNotesNew = $noteNumbers !== null && $noteNumbers->update();
            if (! $changed && ! $areNotesNew) {
                break;
            }
            if ($pass === self::MAX_PASSES) {
                $this->warnings->add($areNotesNew ? 'Footnote numbers that start again on each page did not settle after '.self::MAX_PASSES.' layout passes; some may be wrong' : 'Page numbers from target-counter() did not settle after '.self::MAX_PASSES.' layout passes; some may be wrong');
                break;
            }
        }
        if ($numbers !== null || $noteNumbers !== null) {
            $fresh();
        }
        $marks = ($needs->marks ?? false) || $renumbers ? new PageMarks($styles, $setup->pageFormat) : null;

        $count = 0;
        $last = [0, 'decimal'];
        foreach ($this->pages($root, $styles, $area, $lines, $tables, $setup) as $number => $content) {
            $fragment = $content->flow;
            $style = $styles->page($number);
            $page = new Page($style->width, $style->height);
            $backgrounds->canvas($page, $style->style);
            $offset = $root->style->marginLeft?->resolve($width) ?? 0.0;
            $painter->paint($fragment, $page, $style->marginLeft + $offset, $area($style)[0] + $fragment->y, $width);
            if ($content->notes !== null) {
                $painter->paint($content->notes, $page, $style->marginLeft, $area($style)[0], $width);
            }
            $marks?->read($fragment, $number, $content->notes);
            // What counter(page) shows; $number stays the place of the page.
            $shown = $marks?->number() ?? $number;
            $format = $margins->paint($style, $shown, $total, $page, $marks);
            if ($header !== null) {
                $y = $headerHeight <= $style->marginTop / 2 ? $style->marginTop / 2 : max(0.0, $style->marginTop - $headerHeight);
                $stamp->paint($stamp->layout(self::numbered($header, CounterFormat::format($shown, $marks?->format() ?? ''), $total), $width), $page, $style->marginLeft, $y);
            }
            if ($footer !== null) {
                $half = $style->marginBottom / 2;
                $y = $footerHeight <= $half
                    ? $style->height - $half - $footerHeight
                    : $style->height - max($style->marginBottom, $footerHeight);
                $stamp->paint($stamp->layout(self::numbered($footer, CounterFormat::format($shown, $marks?->format() ?? ''), $total), $width), $page, $style->marginLeft, $y);
            }
            $backend->addPage($page);
            if ($renumbers) {
                // A page that shows no number, such as a blank one, goes on as the one before.
                $chosen = $setup->pageFormat !== null;
                $last = [$shown, $chosen ? $marks->format() : $format ?? ($shown === $last[0] + 1 ? $last[1] : 'decimal')];
                $backend->numberPage($last[0], $last[1], $chosen);
            }
            $count = $number;
        }

        return $count;
    }

    /**
     * @param  \Closure(PageStyle): array{float, float}  $area  top and height of the content area
     * @return \Generator<int, PageContent> by page number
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
        $footnotes = ($root->notes->needs->footnotes ?? []) === [] ? null
            : new FootnotePages($root, $styles->contentWidth(), $styles, $lines, $solid, $tables, $this->warnings);
        do {
            $number++;
            if ($number > $limits->maxPages) {
                throw new PapyrusException("The document needs more than {$limits->maxPages} pages (Limits::\$maxPages).");
            }
            Budget::check();
            $lines->nextPage();
            if ($footnotes !== null) {
                $style = $styles->page($number);
                $height = $area($style)[1];

                yield $number => self::withoutCollector(static fn (): PageContent => $footnotes->next($style, $height));

                continue;
            }
            $constraints = new Constraints($styles->contentWidth(), $area($styles->page($number))[1], true);
            // A new layout for each page, so that only the line cache outlives it.
            $layout = new BlockLayout($lines, $solid, $tables);
            $fragment = self::withoutCollector(static fn (): Fragment => $layout->layoutRoot($root, $constraints, $token));
            $token = $fragment->breakToken;

            yield $number => new PageContent($fragment);
        } while ($footnotes === null ? $token !== null : ! $footnotes->isDone());
    }

    /**
     * Layout creates no reference cycles, but it touches so many objects that PHP would search the
     * whole box tree for them several times per page.
     *
     * @template T
     *
     * @param  \Closure(): T  $layout
     * @return T
     */
    private static function withoutCollector(\Closure $layout): mixed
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

    /** Whether a header or footer has this placeholder. */
    private static function shows(?Box $box, string $placeholder): bool
    {
        return $box !== null && (($box->kind === BoxKind::Text && str_contains($box->text, $placeholder))
            || array_any($box->children, static fn (Box $child): bool => self::shows($child, $placeholder)));
    }

    /** A copy of the template with the page numbers filled in. */
    private static function numbered(Box $box, string $number, int|string $total): Box
    {
        $copy = clone $box;
        if ($box->kind === BoxKind::Text) {
            $copy->text = strtr($box->text, ['{page}' => $number, '{pages}' => (string) $total]);
        }
        $copy->children = array_map(static fn (Box $child): Box => self::numbered($child, $number, $total), $box->children);

        return $copy;
    }
}
