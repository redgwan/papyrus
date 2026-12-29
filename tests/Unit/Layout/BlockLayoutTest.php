<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Layout\BlockLayout;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\Constraints;
use Papyrus\Layout\Fragment;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BlockLayoutTest extends TestCase
{
    /** @param array<string, mixed> $style */
    private static function p(string $words, array $style = []): Box
    {
        $box = self::div($style);
        $text = new Box(BoxKind::Text, new ComputedStyle);
        $text->text = $words;
        $box->children = [$text];

        return $box;
    }

    /** @param array<string, mixed> $style */
    private static function div(array $style = [], Box ...$children): Box
    {
        foreach ($style as $name => $value) {
            if (is_int($value) && ! in_array($name, ['orphans', 'widows'], true)) {
                $style[$name] = str_starts_with($name, 'border') ? (float) $value : new Length($value);
            }
        }
        $box = new Box(BoxKind::Block, new ComputedStyle(...['orphans' => 1, 'widows' => 1, 'display' => 'block', ...$style]));
        $box->children = array_values($children);

        return $box;
    }

    /** @return list<Fragment> */
    private static function pages(Box $root, float $height = 100, float $width = 200): array
    {
        $layout = new BlockLayout(new FixedLines);
        $pages = [];
        $token = null;
        do {
            $pages[] = $page = $layout->layoutRoot($root, new Constraints($width, $height, true), $token);
            self::assertFalse($page->moveToNextPage);
            self::assertLessThan(3000, count($pages), 'layout does not make progress');
            $token = $page->breakToken;
        } while ($token !== null);

        return $pages;
    }

    /** @return list<string> "word@y" for every line, in order */
    private static function words(Fragment $fragment, float $offset = 0): array
    {
        $y = $offset + $fragment->y;
        $style = $fragment->box->style;
        $top = $fragment->isFirst ? $style->borderTopWidth + $style->paddingTop->px : 0;
        $words = [];
        foreach ($fragment->lines as $line) {
            $words[] = $line->items[0]->text.'@'.round($y + $top + $line->y, 2);
        }
        foreach ($fragment->children as $child) {
            array_push($words, ...self::words($child, $y));
        }

        return $words;
    }

    /** @param list<list<string>> $expected */
    private static function assertPages(array $expected, Box $root, float $height = 100): void
    {
        self::assertSame($expected, array_map(static fn (Fragment $f): array => self::words($f), self::pages($root, $height)));
    }

    /** Pages are laid out without the collector, so what a cycle holds would pile up page after page. */
    #[Test]
    public function layoutLeavesNoReferenceCycles(): void
    {
        $root = self::div([], self::p('a'), self::p('b'));
        gc_collect_cycles();
        $collects = gc_enabled();
        gc_disable();
        try {
            self::pages($root);
            self::assertSame(0, gc_collect_cycles());
        } finally {
            if ($collects) {
                gc_enable();
            }
        }
    }

    #[Test]
    public function siblingMarginsCollapse(): void
    {
        self::assertPages([['a@0', 'b@30', 'c@35']], self::div([],
            self::p('a', ['marginBottom' => 20]),
            self::p('b', ['marginTop' => 15, 'marginBottom' => 5]),
            self::p('c', ['marginTop' => -10]),
        ));
    }

    #[Test]
    public function marginsCollapseThroughParentsAndEmptyBoxes(): void
    {
        self::assertPages([['a@30', 'b@70']], self::div([],
            self::div(['marginTop' => 10], self::div([], self::p('a', ['marginTop' => 30, 'marginBottom' => 25]))),
            self::div(['marginTop' => 5, 'marginBottom' => 30]),
            self::p('b', ['marginTop' => 12]),
        ));
    }

    #[Test]
    public function paddingAndBordersStopCollapsing(): void
    {
        self::assertPages([['a@25', 'b@60']], self::div([],
            self::div(['paddingTop' => 5, 'borderBottomWidth' => 5], self::p('a', ['marginTop' => 20, 'marginBottom' => 10])),
            self::p('b', ['marginTop' => 10]),
        ));
    }

    #[Test]
    public function rootKeepsItsChildrensMarginsInside(): void
    {
        $page = self::pages(self::div([], self::p('a', ['marginTop' => 10, 'marginBottom' => 7])))[0];
        self::assertSame(27.0, $page->height);
    }

    #[Test]
    public function theRootsMarginStaysApartFromItsChildrens(): void
    {
        self::assertPages([['a@80', 'b@90'], ['c@0']], self::div(['marginTop' => 40], self::p('a b c', ['marginTop' => 40])));
        // It must not push the first line off the page.
        self::assertPages([['a@0']], self::div(['marginTop' => 95], self::p('a')));
        self::assertPages([['a@0']], self::div(['marginTop' => 40], self::p('a', ['marginTop' => 95])), 40);
    }

    #[Test]
    public function linesBreakAcrossPagesAndMarginsAtTheBreakAreDropped(): void
    {
        self::assertPages([['a@0', 'b@10', 'c@20'], ['d@0', 'e@25']], self::div([],
            self::p('a b c d', ['marginBottom' => 15]),
            self::p('e', ['marginTop' => 5]),
        ), 35);
        self::assertPages([['a@0'], ['b@0']], self::div([],
            self::p('a', ['marginBottom' => 28]),
            self::p('b', ['marginTop' => 10]),
        ), 35);
    }

    #[Test]
    public function forcedBreaksKeepTheMarginAfterThem(): void
    {
        self::assertPages([['a@0'], ['b@12'], ['c@0']], self::div([],
            self::p('a'),
            self::div([], self::p('b', ['breakBefore' => 'page', 'marginTop' => 12])),
            self::p('c', ['breakBefore' => 'page']),
        ));
    }

    #[Test]
    public function forcedBreaksAtTheEdgesAddNoBlankPages(): void
    {
        self::assertPages([['a@0'], ['b@0']], self::div([],
            self::p('a', ['breakBefore' => 'page', 'breakAfter' => 'page']),
            self::p('b', ['breakBefore' => 'page', 'breakAfter' => 'page']),
        ));
    }

    #[Test]
    public function orphansAndWidowsAreKept(): void
    {
        self::assertPages([['x@0'], ['a@0', 'b@10', 'c@20']], self::div([],
            self::p('x'), self::p('a b c', ['orphans' => 3]),
        ), 30);
        self::assertPages([['a@0', 'b@10'], ['c@0', 'd@10']], self::div([], self::p('a b c d', ['widows' => 2])), 30);
        self::assertPages([['a@0', 'b@10'], ['c@0']], self::div([], self::p('a b c', ['orphans' => 9, 'widows' => 9])), 20);
    }

    #[Test]
    public function avoidInsideMovesTheBoxUnlessItNeedsMoreThanAPage(): void
    {
        self::assertPages([['x@0'], ['a@0', 'b@10', 'c@20']], self::div([],
            self::p('x'),
            self::div(['breakInside' => 'avoid'], self::p('a'), self::p('b'), self::p('c')),
        ), 30);
        self::assertPages([['x@0'], ['a@0', 'b@10'], ['c@0']], self::div([],
            self::p('x'),
            self::div(['breakInside' => 'avoid'], self::p('a'), self::p('b'), self::p('c')),
        ), 20);
    }

    #[Test]
    public function headingsStayWithTheTextBelow(): void
    {
        self::assertPages([['x@0'], ['h@0', 'a@10', 'b@20']], self::div([],
            self::p('x'),
            self::div([], self::p('h', ['breakAfter' => 'avoid'])),
            self::p('a b', ['orphans' => 2]),
        ), 30);
        // Keeping everything together is impossible, so it breaks where the space ends.
        self::assertPages([['a@0', 'b@10'], ['c@0']], self::div([],
            self::p('a', ['breakAfter' => 'avoid']), self::p('b', ['breakAfter' => 'avoid']), self::p('c'),
        ), 20);
    }

    #[Test]
    public function splitBoxesFillThePageAndSliceTheirEdges(): void
    {
        $pages = self::pages(self::div([],
            self::p('a b c', ['paddingTop' => 5, 'paddingBottom' => 5, 'borderTopWidth' => 1]),
        ), 32);
        self::assertSame([32.0, 15.0], array_map(static fn (Fragment $f): float => $f->children[0]->height, $pages));
        self::assertSame([[true, false], [false, true]], array_map(
            static fn (Fragment $f): array => [$f->children[0]->isFirst, $f->children[0]->isLast], $pages,
        ));
    }

    #[Test]
    public function fixedHeightsContinueOnLaterPages(): void
    {
        $pages = self::pages(self::div([], self::div(['height' => 250]), self::p('a')));
        self::assertSame([100.0, 100.0, 50.0], array_map(static fn (Fragment $f): float => $f->children[0]->height, $pages));
        self::assertSame(['a@50'], self::words($pages[2]));
    }

    #[Test]
    public function widthsFollowTheBoxModel(): void
    {
        $page = self::pages(self::div([],
            self::p('a', ['width' => 100, 'marginLeft' => null, 'marginRight' => null, 'paddingLeft' => 10]),
            self::p('b', ['width' => new Length(0, 50), 'borderBox' => true, 'paddingLeft' => 10, 'marginLeft' => null]),
            self::p('c', ['maxWidth' => 60, 'marginLeft' => 7]),
            self::p('d', ['minWidth' => 300]),
        ))[0];
        self::assertSame(
            [[45.0, 110.0], [100.0, 100.0], [7.0, 60.0], [0.0, 300.0]],
            array_map(static fn (Fragment $f): array => [$f->x, $f->width], $page->children),
        );
    }

    #[Test]
    public function deeplyNestedEmptyBoxesAreFast(): void
    {
        $root = self::div();
        for ($i = 0; $i < 150; $i++) {
            $root = self::div(['marginTop' => 1], $root);
        }
        $start = hrtime(true);
        self::pages(self::div([], $root));
        self::assertLessThan(2.0, (hrtime(true) - $start) / 1e9);
    }

    #[Test]
    public function bottomEdgesTakeRoomOnlyWhereTheBoxEnds(): void
    {
        $lines = static fn (Box $root): array => array_map(static fn (Fragment $f): int => count(self::words($f)), self::pages($root));
        $words = implode(' ', range(1, 20));
        self::assertSame([10, 9, 1], $lines(self::div([], self::p($words, ['paddingBottom' => 10]))));
        self::assertSame([10, 9, 1], $lines(self::div([], self::div(['paddingBottom' => 10], self::p($words, ['paddingBottom' => 20])))));
        // An edge taller than the room for content is itself split.
        $pages = self::pages(self::div([], self::p(implode(' ', range(1, 10)), ['paddingBottom' => 150])));
        self::assertSame([100.0, 100.0, 50.0], array_map(static fn (Fragment $f): float => $f->children[0]->height, $pages));
    }

    #[Test]
    public function emptyBoxesNeverCausePages(): void
    {
        self::assertCount(1, self::pages(self::div([], self::p('1 2 3 4 5 6 7 8 9', ['marginBottom' => 20]), self::div())));
        self::assertPages([['h@0'], ['a@0', 'b@10', 'c@20', 'd@30', 'e@40']], self::div([],
            self::div(), self::p('h', ['breakAfter' => 'avoid']), self::p('a b c d e', ['breakInside' => 'avoid']),
        ), 50);
        self::assertPages([['a@0'], ['b@0']], self::div([], self::p('a'), self::div(), self::p('b', ['marginTop' => 10])), 10);
    }

    #[Test]
    public function oversizedMarginsKeepContentOnThePage(): void
    {
        self::assertPages([['a@0']], self::div([], self::p('a', ['marginTop' => 150])));
    }

    #[Test]
    public function largeMarginsAreDroppedWhenTheFirstLineWouldNotFit(): void
    {
        self::assertPages([['a@0']], self::div([], self::p('a', ['marginTop' => 95])));
        self::assertPages([['a@20', 'b@30']], self::div([], self::p('a b', ['marginTop' => 95, 'paddingTop' => 20])));
        self::assertPages([['a@85', 'b@95']], self::div([], self::p('a b', ['marginTop' => 85])), 105);
    }

    #[Test]
    public function lastChildrenLeaveRoomForTheirParentsEdges(): void
    {
        $counts = static fn (Box $root): array => array_map(static fn (Fragment $f): int => count(self::words($f)), self::pages($root));
        $nine = self::p('1 2 3 4 5 6 7 8 9');
        self::assertSame([9, 1], $counts(self::div([], self::p('x'), self::div(['paddingBottom' => 30], $nine, self::div()))));
        self::assertSame([6, 0], $counts(self::div([], self::p('x'),
            self::div(['paddingBottom' => 30], self::p('1 2 3 4 5'), self::div(['height' => 40])))));
        self::assertSame([4, 1], $counts(self::div([], self::p('1 2 3 4 5', ['paddingBottom' => 60]))));
    }

    #[Test]
    public function percentageHeightsCountAsAuto(): void
    {
        self::assertPages([['a@0', 'b@30']], self::div([],
            self::div(['height' => new Length(0, 50), 'marginBottom' => 20], self::p('a', ['marginBottom' => 15])), self::p('b'),
        ));
    }

    #[Test]
    public function anEmptyOverflowOfASetHeightTakesNoPage(): void
    {
        $page = static fn (array $style, Box ...$children): Box => self::div(['height' => 100, 'breakAfter' => 'page', ...$style], ...$children);
        $full = static fn (string $words, array $style = []): Box => self::p($words, ['height' => 100, ...$style]);

        // Below a heading, with borders, and in a box as high as its content
        self::assertPages([['h@0', 'a@10'], ['b@2'], ['h@0', 'c@10'], ['d@0']], self::div([],
            $page([], self::p('h'), $full('a')),
            $page([], $full('b', ['borderTopWidth' => 2, 'borderBottomWidth' => 2])),
            $page([], self::p('h'), self::div([], $full('c'))),
            self::p('d'),
        ));
        // Running into the padding is not running off the page.
        self::assertPages([['h@15', 'a@25'], ['b@0']], self::div([],
            $page(['borderBox' => true, 'paddingTop' => 15, 'paddingBottom' => 15], self::p('h'), self::p('a', ['height' => 70])),
            self::p('b'),
        ));
        // Text is never dropped, neither in the child nor below it.
        self::assertPages([['h@0', 'a@10', 'b@20'], ['c@0'], ['d@0']], self::div([],
            self::div(['height' => 30, 'breakAfter' => 'page'], self::p('h'), self::p('a b c', ['height' => 30])),
            self::p('d'),
        ), 30);
        self::assertPages([['h@0', 'a@10'], ['f@10']], self::div([], $page([], self::p('h'), $full('a'), self::p('f'))));
        self::assertPages([['h@0', 'a@10'], ['f@10']], self::div([], $page([], self::p('h'), self::div([], $full('a'), self::p('f')))));
    }

    #[Test]
    public function contentThatOutgrowsAFixedHeightIsNotOverlapped(): void
    {
        $pages = self::pages(self::div([], self::p(implode(' ', range(1, 15)), ['height' => 50]), self::p('z')));
        self::assertSame('z@50', self::words($pages[1])[5]);
    }

    #[Test]
    public function markersKeepEmptyItemsOpen(): void
    {
        $item = self::div([], self::div());
        $item->marker = '1.';
        self::assertPages([['a@10']], self::div([], $item, self::p('a')));
    }

    /** @return iterable<array{int}> */
    public static function seeds(): iterable
    {
        for ($seed = 1; $seed <= 400; $seed++) {
            yield [$seed];
        }
    }

    #[Test]
    #[DataProvider('seeds')]
    public function randomDocumentsKeepEveryLineOnceAndOnThePage(int $seed): void
    {
        $random = new \Random\Randomizer(new \Random\Engine\Mt19937($seed));
        $next = 0;
        $root = self::randomBox($random, $next, 0);
        $height = (float) $random->getInt(12, 80);
        $seen = [];
        $pages = self::pages($root, $height);
        foreach ($pages as $index => $page) {
            $words = self::words($page);
            foreach ($words as $position => $word) {
                [$name, $y] = explode('@', $word);
                $seen[] = $name;
                if ($position > 0) {
                    self::assertLessThanOrEqual($height + 0.02, (float) $y + 10, "seed $seed page $index line $name overflows");
                }
            }
        }
        self::assertSame($next === 0 ? [] : array_map(strval(...), range(0, $next - 1)), $seen, "seed $seed");
    }

    #[Test]
    #[DataProvider('seeds')]
    public function randomDocumentsWithoutEdgesOrForcedBreaksHaveNoBlankPages(int $seed): void
    {
        $random = new \Random\Randomizer(new \Random\Engine\Mt19937($seed));
        $next = 0;
        $root = self::randomBox($random, $next, 0, true);
        $pages = self::pages($root, (float) $random->getInt(12, 80));
        $blank = array_keys(array_filter($pages, static fn (Fragment $page): bool => self::words($page) === []));
        self::assertSame($next === 0 ? [0] : [], $blank, "seed $seed has blank pages");
    }

    private static function randomBox(\Random\Randomizer $random, int &$next, int $depth, bool $plain = false): Box
    {
        $style = ['orphans' => $random->getInt(1, 3), 'widows' => $random->getInt(1, 3)];
        foreach ($plain ? ['marginTop', 'marginBottom'] : ['marginTop', 'marginBottom', 'paddingTop', 'paddingBottom', 'borderTopWidth', 'borderBottomWidth', 'minHeight'] as $name) {
            if ($random->getInt(0, 4) === 0) {
                $style[$name] = $random->getInt(0, 30);
            }
        }
        foreach (['breakBefore', 'breakAfter'] as $name) {
            $style[$name] = ['auto', 'auto', 'auto', 'auto', 'avoid', 'avoid', 'page'][$random->getInt(0, $plain ? 5 : 6)];
        }
        $style['breakInside'] = $random->getInt(0, 4) === 0 ? 'avoid' : 'auto';
        if ($depth > 0 && ($depth > 4 || $random->getInt(0, 2) > 0)) {
            $words = [];
            for ($i = $random->getInt(0, 7); $i > 0; $i--) {
                $words[] = (string) $next++;
            }

            return self::p(implode(' ', $words), $style);
        }
        $children = [];
        for ($i = $random->getInt(0, 5); $i > 0; $i--) {
            $children[] = self::randomBox($random, $next, $depth + 1, $plain);
        }

        return self::div($style, ...$children);
    }
}
