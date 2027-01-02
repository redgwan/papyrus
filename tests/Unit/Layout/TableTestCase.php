<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Layout\BlockLayout;
use Papyrus\Layout\Box;
use Papyrus\Layout\Constraints;
use Papyrus\Layout\Fragment;
use Papyrus\Layout\InlineLayout;
use Papyrus\Layout\LineBuilder;
use Papyrus\Layout\LineItem;
use Papyrus\Layout\TableModels;
use Papyrus\Limits;
use Papyrus\Paged\LineCache;
use Papyrus\Tests\Unit\Html\HtmlTestCase;

/** Lays out HTML with letters of 10 by 10 pixels and no spacing or padding unless asked for. */
abstract class TableTestCase extends HtmlTestCase
{
    protected const string STYLE = '<style>body { margin: 0; font-size: 10px; line-height: 10px; orphans: 1; widows: 1 }
        table { border-spacing: 0 } td, th { padding: 0; vertical-align: top; text-align: left; font-weight: normal } p { margin: 0 }</style>';

    /** @return list<Fragment> */
    protected function pages(string $html, float $width = 400, float $height = 1000, ?InlineLayout $text = null): array
    {
        $root = $this->build(static::STYLE.$html);
        $cache = new LineCache(new LineBuilder(new FakeFonts));
        $lines = $text ?? $cache;
        $models = new TableModels($lines, new Limits, $this->warnings);
        $pages = [];
        $token = null;
        do {
            self::assertLessThan(200, count($pages), 'no end');
            $cache->nextPage();
            $pages[] = $page = (new BlockLayout($lines, models: $models))->layoutRoot($root, new Constraints($width, $height, true), $token);
            $token = $page->breakToken;
        } while ($token !== null);

        return $pages;
    }

    /**
     * Every cell of a page as "text x,y width×height".
     *
     * @return list<string>
     */
    protected static function cells(Fragment $page): array
    {
        $cells = [];
        self::visit($page, 0, 0, static function (Fragment $fragment, float $x, float $y) use (&$cells): void {
            if ($fragment->box->style->display === 'table-cell') {
                $cells[] = sprintf('%s %s,%s %s×%s', self::text($fragment), round($x, 2), round($y, 2), round($fragment->width, 2), round($fragment->height, 2));
            }
        });

        return $cells;
    }

    /**
     * The text of each line with its position, page by page: "text y".
     *
     * @param  list<Fragment>  $pages
     * @return list<list<string>>
     */
    protected static function lines(array $pages): array
    {
        return array_map(static function (Fragment $page): array {
            $lines = [];
            self::visit($page, 0, 0, static function (Fragment $fragment, float $x, float $y) use (&$lines): void {
                $top = $fragment->isFirst ? $fragment->box->style->borderTopWidth + $fragment->box->style->paddingTop->px : 0;
                foreach ($fragment->lines as $line) {
                    $lines[] = trim(implode('', array_map(static fn (LineItem $item): string => $item->text, $line->items))).' '.round($y + $top + $line->y, 2);
                }
            });

            return $lines;
        }, $pages);
    }

    /** @return list<float> widths of the columns of the first table */
    protected function widths(string $html, float $width = 400): array
    {
        $table = self::find($this->build(static::STYLE.$html), 'table');
        self::assertNotNull($table);
        $models = new TableModels(new LineBuilder(new FakeFonts), new Limits, $this->warnings);

        return array_map(static fn (float $w): float => round($w, 2), array_values($models->shape($table, $width)->widths));
    }

    protected static function find(Box $box, string $display): ?Box
    {
        if ($box->style->display === $display) {
            return $box;
        }
        foreach ($box->children as $child) {
            $found = self::find($child, $display);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /** @param  \Closure(Fragment, float, float): void  $visitor */
    protected static function visit(Fragment $fragment, float $x, float $y, \Closure $visitor): void
    {
        $x += $fragment->x;
        $y += $fragment->y;
        $visitor($fragment, $x, $y);
        foreach ($fragment->children as $child) {
            self::visit($child, $x, $y, $visitor);
        }
    }

    private static function text(Fragment $fragment): string
    {
        $text = '';
        self::visit($fragment, 0, 0, static function (Fragment $inner) use (&$text): void {
            foreach ($inner->lines as $line) {
                foreach ($line->items as $item) {
                    $text .= $item->text;
                }
            }
        });

        return str_replace(' ', '', $text);
    }
}
