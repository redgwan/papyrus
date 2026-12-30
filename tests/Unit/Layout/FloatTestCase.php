<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Layout\Fragment;

/** Reads the places of floats and of the text beside them. */
abstract class FloatTestCase extends TableTestCase
{
    /**
     * The words of every page, each with the left edge and top of its line item.
     *
     * @param  list<Fragment>  $pages
     * @return list<array<string, array{float, float}>>
     */
    protected static function words(array $pages): array
    {
        return array_map(static function (Fragment $page): array {
            $words = [];
            self::walk($page, 0.0, 0.0, 0.0, static function (Fragment $fragment, float $x, float $y, float $container) use (&$words): void {
                $style = $fragment->box->style;
                $x += $style->borderLeftWidth + $style->paddingLeft->resolve($container);
                $y += $fragment->isFirst ? $style->borderTopWidth + $style->paddingTop->resolve($container) : 0;
                foreach ($fragment->lines as $line) {
                    foreach ($line->items as $item) {
                        preg_match_all('/\S+/', $item->text, $matches, PREG_OFFSET_CAPTURE);
                        foreach ($matches[0] as [$word, $offset]) {
                            $key = $word;
                            while (isset($words[$key])) {
                                $key .= '+';
                            }
                            $words[$key] = [round($x + $item->x + 10 * mb_strlen(substr($item->text, 0, (int) $offset)), 2), round($y + $line->y, 2)];
                        }
                    }
                }
            });

            return $words;
        }, $pages);
    }

    /**
     * The border boxes of the floats of every page: "x,y width×height", in the order they are painted in.
     *
     * @param  list<Fragment>  $pages
     * @return list<list<string>>
     */
    protected static function floats(array $pages): array
    {
        return array_map(static function (Fragment $page): array {
            $floats = [];
            self::walk($page, 0.0, 0.0, 0.0, static function (Fragment $fragment, float $x, float $y) use (&$floats): void {
                if ($fragment->box->style->placement?->float !== null) {
                    $floats[] = sprintf('%s,%s %s×%s', round($x, 2), round($y, 2), round($fragment->width, 2), round($fragment->height, 2));
                }
            });

            return $floats;
        }, $pages);
    }

    /** @param \Closure(Fragment, float, float, float): void $visitor Told the place, and the width of the container */
    protected static function walk(Fragment $fragment, float $x, float $y, float $container, \Closure $visitor): void
    {
        $x += $fragment->x;
        $y += $fragment->y;
        $visitor($fragment, $x, $y, $container);
        foreach ([...$fragment->floats, ...$fragment->children] as $child) {
            self::walk($child, $x, $y, $fragment->width, $visitor);
        }
    }
}
