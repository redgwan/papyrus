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
        $lines = new LineCache(new LineBuilder($this->fonts));
        $tables = new TableModels($lines, $setup->limits, $this->warnings);
        $backgrounds = new BackgroundPainter($this->images, $this->warnings, $setup->limits);
        $painter = new Painter($this->fonts, $backgrounds, new Layers($this->warnings, $setup->limits));
        $stamp = new Stamp($lines, $painter);
        $margins = new MarginBoxes($styles->styler, $lines, $stamp, $this->warnings, $setup->limits);

        $bands = new Bands($setup, $styles, $stamp, $this->warnings);
        $needs = $root->notes?->needs;
        $renumbers = ($needs->renumbers ?? false) || $styles->numbersPages() || $setup->pageFormat !== null;
        $area = $bands->area(...);
        $numbers = $needs === null || $needs->numbers === [] ? null : new PageNumbers($needs->numbers);
        // Lines and table columns depend on the numbers, so a new pass with numbers measures anew.
        $fresh = function () use (&$lines, &$tables, $setup): void {
            $lines = new LineCache(new LineBuilder($this->fonts));
            $tables = new TableModels($lines, $setup->limits, $this->warnings);
        };
        // A number that starts again may be wider than any page count, so it is counted before it is measured.
        $shows = $bands->show('{pages}') || ($renumbers && $bands->show('{page}'))
            || array_any($styles->plain(), $margins->usesPageCount(...)) || $styles->mayShowPageCount();
        $found = null;
        $counted = function () use ($root, $styles, $area, &$lines, &$tables, $setup, $numbers, $fresh, &$found, $renumbers, $shows): int {
            if ($numbers !== null) {
                $fresh();
            }
            // Headers and footers are measured with the numbers the pages show.
            if ($numbers !== null || ($shows && $renumbers)) {
                $found = new PageMarks($styles, $setup->pageFormat);
            }
            $total = 0;
            foreach ($this->pages($root, $styles, $area, $lines, $tables, $setup) as $number => $fragment) {
                $total = $number;
                $found?->read($fragment, $number);
            }

            return $total;
        };

        $total = 0;
        // With the widest of the page count and the numbers that the last pass showed.
        $measured = static function (bool $grows = false) use ($bands, &$total, &$found, $renumbers): bool {
            $widest = $renumbers ? $found?->widest() ?? 0 : 0;

            return $bands->measure(strlen((string) $widest) > strlen((string) $total) ? $widest : $total, $found?->widestTexts() ?? [], $grows);
        };
        for ($pass = 1; $shows || $numbers !== null; $pass++) {
            $total = $counted();
            if ($pass === 2 && $numbers === null) {
                if ($renumbers) {
                    // Moved blocks may have brought out a wider number. No further pass, so the room only grows.
                    $measured(true);
                }
                break;
            }
            // The real count may need less room than the widest one; then the pages are counted again.
            $changed = $shows && $measured();
            if ($numbers !== null && $numbers->update($found ?? new PageMarks)) {
                $changed = true;
            }
            if (! $changed) {
                break;
            }
            if ($pass === self::MAX_PASSES) {
                $this->warnings->add('Page numbers from target-counter() did not settle after '.self::MAX_PASSES.' layout passes; some may be wrong');
                break;
            }
        }
        if ($numbers !== null) {
            $fresh();
        }
        $marks = ($needs->marks ?? false) || $renumbers ? new PageMarks($styles, $setup->pageFormat) : null;

        $count = 0;
        $last = [0, 'decimal'];
        foreach ($this->pages($root, $styles, $area, $lines, $tables, $setup) as $number => $fragment) {
            $style = $styles->page($number);
            $width = $style->contentWidth();
            $page = new Page($style->width, $style->height, $style->rotation);
            $backgrounds->canvas($page, $style->style);
            $offset = $root->style->marginLeft?->resolve($width) ?? 0.0;
            $painter->paint($fragment, $page, $style->marginLeft + $offset, $area($style)[0] + $fragment->y, $width);
            $marks?->read($fragment, $number);
            // What counter(page) shows; $number stays the place of the page.
            $shown = $marks?->number() ?? $number;
            $format = $margins->paint($style, $shown, $total, $page, $marks);
            $bands->paint($style, $page, CounterFormat::format($shown, $marks?->format() ?? ''), $total);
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
        $sequence = new PageSequence($root, $styles, $tables);
        do {
            $number++;
            if ($number > $limits->maxPages) {
                throw new PapyrusException("The document needs more than {$limits->maxPages} pages (Limits::\$maxPages).");
            }
            Budget::check();
            $isBlank = $sequence->next($number, $token);
            $style = $styles->page($number);
            if ($isBlank) {
                yield $number => new Fragment($root, width: $style->contentWidth(), isFirst: false, isLast: false);

                continue;
            }
            $lines->nextPage();
            $constraints = new Constraints($style->contentWidth(), $area($style)[1], true);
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
}
