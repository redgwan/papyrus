<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Layout\BlockLayout;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\Constraints;
use Papyrus\Layout\Fragment;
use Papyrus\Layout\LineBuilder;
use Papyrus\Paint\BorderPainter;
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
    public function __construct(private readonly FontProvider $fonts, private readonly Warnings $warnings)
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
        $started = hrtime(true);
        $styles = new PageStyles($setup, $this->warnings);
        $width = $styles->contentWidth();
        $lines = new LineCache(new LineBuilder($this->fonts));
        $painter = new Painter($this->fonts);
        $stamp = new Stamp($lines, $painter);
        $first = $styles->page(1);
        $styler = new Styler($setup->rootStyle->fontSize, $width, max(0.0, $first->height - $first->marginTop - $first->marginBottom), $this->warnings, $setup->limits);
        $margins = new MarginBoxes($styler, $lines, $stamp, $setup->rootStyle, $this->warnings);

        // Measured with the widest numbers expected, so the content area is known before the count.
        $widest = min($setup->limits->maxPages, 9999);
        $measure = static fn (?Box $box): float => $box === null ? 0.0 : $stamp->layout(self::numbered($box, $widest, $widest), $width)->height;
        $header = $setup->header;
        $footer = $setup->footer;
        $headerHeight = $measure($header);
        $footerHeight = $measure($footer);
        foreach ([1, 2, 3] as $number) {
            $style = $styles->page($number);
            if ($style->height - max($style->marginTop, $headerHeight) - max($style->marginBottom, $footerHeight) < 1) {
                $this->warnings->add('Ignored header and footer: they leave no room for content');
                $header = $footer = null;
                $headerHeight = $footerHeight = 0.0;
                break;
            }
        }

        $area = static fn (PageStyle $style): array => [
            max($style->marginTop, $headerHeight),
            $style->height - max($style->marginTop, $headerHeight) - max($style->marginBottom, $footerHeight),
        ];

        $total = 0;
        if (self::showsPageCount($header) || self::showsPageCount($footer)
            || array_any([1, 2, 3], static fn (int $number): bool => $margins->usesPageCount($styles->page($number)))) {
            foreach ($this->pages($root, $styles, $area, $lines, $setup, $started) as $number => $fragment) {
                $total = $number;
            }
        }

        $count = 0;
        foreach ($this->pages($root, $styles, $area, $lines, $setup, $started) as $number => $fragment) {
            $style = $styles->page($number);
            $page = new Page($style->width, $style->height);
            $background = $styler->compute($style->context, $setup->rootStyle)->backgroundColor;
            BorderPainter::background($page, $background, 0, 0, $style->width, $style->height);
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
    private function pages(Box $root, PageStyles $styles, \Closure $area, LineCache $lines, PageSetup $setup, int $started): \Generator
    {
        $limits = $setup->limits;
        $token = null;
        $number = 0;
        do {
            $number++;
            if ($number > $limits->maxPages) {
                throw new PapyrusException("The document needs more than {$limits->maxPages} pages (Limits::\$maxPages).");
            }
            if ($limits->maxSeconds > 0 && (hrtime(true) - $started) / 1e9 > $limits->maxSeconds) {
                throw new PapyrusException("Rendering took longer than {$limits->maxSeconds} seconds (Limits::\$maxSeconds).");
            }
            $lines->nextPage();
            $constraints = new Constraints($styles->contentWidth(), $area($styles->page($number))[1], true);
            // A new layout for each page, so that only the line cache outlives it.
            $fragment = (new BlockLayout($lines))->layoutRoot($root, $constraints, $token);
            $token = $fragment->breakToken;

            yield $number => $fragment;
        } while ($token !== null);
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
