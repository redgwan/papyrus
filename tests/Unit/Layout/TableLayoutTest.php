<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Layout\BlockLayout;
use Papyrus\Layout\Constraints;
use Papyrus\Layout\Fragment;
use Papyrus\Layout\LineBuilder;
use Papyrus\Layout\TableBreakToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Places and heights of cells, worked out by hand. */
final class TableLayoutTest extends TableTestCase
{
    /** The cycle collector is off during layout, so a layout that is part of a cycle would stay until the end. */
    #[Test]
    public function aPagesLayoutIsFreedAsSoonAsItIsDone(): void
    {
        $root = $this->build(self::STYLE.'<table><tr><td>a<table><tr><td>b</table></table>');
        $collects = gc_enabled();
        gc_disable();
        try {
            $layout = new BlockLayout(new LineBuilder(new FakeFonts));
            $layout->layoutRoot($root, new Constraints(400, 1000, true));
            $reference = \WeakReference::create($layout);
            unset($layout);
            self::assertNull($reference->get());
        } finally {
            if ($collects) {
                gc_enable();
            }
        }
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function tables(): iterable
    {
        yield 'spacing and padding' => ['<table style="border-spacing:2px"><tr><td style="padding:3px">a<td style="padding:3px">b<br>c</table>', ['a 2,2 16×26', 'bc 20,2 16×26']];
        yield 'rowspan: rows share the missing height' => [
            '<table><tr><td rowspan=2>a<br>a<br>a<br>a<br>a<td>b</tr><tr><td>c</table>',
            ['b 10,0 10×25', 'aaaaa 0,0 10×50', 'c 10,25 10×25'],
        ];
        yield 'rowspan: higher rows get more' => [
            '<table><tr><td rowspan=2 style="height:60px">s<td>a<tr><td>b<br>b</table>',
            ['s 0,0 10×60', 'a 10,0 10×20', 'bb 10,20 10×40'],
        ];
        yield 'rowspan: rows with a set height keep it' => [
            '<table><tr><td rowspan=3 style="height:80px">s<td>a<tr style="height:20px"><td>b<tr><td>c</table>',
            ['s 0,0 10×80', 'a 10,0 10×30', 'b 10,30 10×20', 'c 10,50 10×30'],
        ];
        yield 'rowspan: empty rows leave it to the last one' => [
            '<table><tr><td rowspan=2 style="height:30px">s<td><tr><td></table>',
            ['s 0,0 10×30', ' 10,0 0×0', ' 10,0 0×30'],
        ];
        // First 30 and 30 for t, then the 30 that s lacks, shared 30 to 30 to 10
        yield 'rowspan: shorter spans first' => [
            '<table><tr><td rowspan=3 style="height:100px">s<td rowspan=2 style="height:60px">t<td>a<tr><td>b<tr><td>c<td>d</table>',
            ['s 0,0 10×100', 't 10,0 10×85.71', 'a 20,0 10×42.86', 'b 20,42.86 10×42.86', 'c 10,85.71 10×14.29', 'd 20,85.71 10×14.29'],
        ];
        yield 'table height goes to rows without a set height' => [
            '<table style="height:200px"><tr><td>a<tr style="height:40px"><td>b</table>',
            ['a 0,0 10×160', 'b 0,160 10×40'],
        ];
        yield 'table height goes to the header if there is nothing else' => ['<table style="height:120px"><thead><tr><td>h</thead></table>', ['h 0,0 10×120']];
        yield 'table height beside a header too high to repeat' => [
            '<table style="height:900px"><thead><tr style="height:300px"><td>h</thead><tr><td>a<tr><td>b</table>', ['h 0,0 10×300', 'a 0,300 10×300', 'b 0,600 10×300'],
        ];
        yield 'table height goes to all rows when each has a set height' => [
            '<table style="height:200px"><tr style="height:20px"><td>a<tr style="height:60px"><td>b</table>',
            ['a 0,0 10×80', 'b 0,80 10×120'],
        ];
        yield 'table height leaves header and footer alone' => [
            '<table style="height:120px"><thead><tr><td>h</thead><tr><td>a</tr><tfoot><tr><td>f</tfoot></table>',
            ['h 0,0 10×10', 'a 0,10 10×100', 'f 0,110 10×10'],
        ];
        yield 'table height leaves out rows without cells' => ['<table style="height:100px"><tr></tr><tr><td>a</table>', ['a 0,0 10×100']];
        yield 'a row group shares its height, spacing included, among rows without a set height' => [
            '<table style="border-spacing:0 10px"><tbody style="height:100px"><tr><td>a<tr style="height:30px"><td>b<tbody><tr><td>c</table>',
            ['a 0,10 10×60', 'b 0,80 10×30', 'c 0,120 10×10'],
        ];
        yield 'table height goes to row groups without a set height' => [
            '<table style="height:200px"><tbody style="height:120px"><tr><td>a<tbody><tr><td>b</table>', ['a 0,0 10×120', 'b 0,120 10×80'],
        ];
        yield 'also if they are empty' => [
            '<table><tbody style="height:100px"><tr></tr><tr><td><tr style="height:30px"><td>a</table>', [' 0,35 10×35', 'a 0,70 10×30'],
        ];
        yield 'table height goes to a row without cells before one with a set height' => [
            '<table style="height:100px"><tr></tr><tr style="height:30px"><td>a</table>', ['a 0,70 10×30'],
        ];
        yield 'a table higher than its only group gives the rest to a row without a set height' => [
            '<table style="height:400px"><tbody style="height:200px"><tr><td>a<tr style="height:50px"><td>b</table>',
            ['a 0,0 10×350', 'b 0,350 10×50'],
        ];
        yield 'or to a group without a set height' => [
            '<table style="height:400px"><tbody style="height:200px"><tr><td>a<tr style="height:50px"><td>b</tbody><tbody><tr style="height:30px"><td>c</table>',
            ['a 0,0 10×150', 'b 0,150 10×50', 'c 0,200 10×200'],
        ];
        yield 'a header group has a height too' => [
            '<table><thead style="height:40px"><tr><td>h</thead><tr><td>a</table>', ['h 0,0 10×40', 'a 0,40 10×10'],
        ];
        yield 'rowspan=0 reaches the end of the group' => [
            '<table><tr><td rowspan=0>a<td>b</tr><tr><td>c</tr><tr><td>d</tr><tbody><tr><td>e<td>f</table>',
            ['b 10,0 10×10', 'c 10,10 10×10', 'a 0,0 10×30', 'd 10,20 10×10', 'e 0,30 10×10', 'f 10,30 10×10'],
        ];
        yield 'a cell goes around a rowspan' => [
            '<table><tr><td>a<td rowspan=2>b<td>c</tr><tr><td>d<td>e</table>',
            ['a 0,0 10×10', 'c 20,0 10×10', 'd 0,10 10×10', 'e 20,10 10×10', 'b 10,0 10×20'],
        ];
        yield 'row and cell heights' => [
            '<table><tr style="height:30px"><td>a</tr><tr><td height=25>b<td>c</table>',
            ['a 0,0 10×30', 'b 0,30 10×25', 'c 10,30 10×25'],
        ];
        yield 'table height is shared by the rows' => ['<table style="height:60px"><tr><td>a</tr><tr><td>b</table>', ['a 0,0 10×30', 'b 0,30 10×30']];
        yield 'tfoot comes last, thead first' => [
            '<table><tfoot><tr><td>f</tfoot><tr><td>b</tr><thead><tr><td>h</thead></table>',
            ['h 0,0 10×10', 'b 0,10 10×10', 'f 0,20 10×10'],
        ];
        yield 'collapsed borders take half their width' => [
            '<table style="border-collapse:collapse"><tr><td style="border:4px solid">a<td style="border:2px solid">b</table>',
            ['a 2,2 14×14', 'b 16,2 13×14'],
        ];
        yield 'centred' => ['<table align=center width=100><tr><td>a</table>', ['a 150,0 100×10']];
        yield 'on the right' => ['<table style="margin-left:auto" width=100><tr><td>a</table>', ['a 300,0 100×10']];
        yield 'caption above and below' => [
            '<table><caption>t</caption><tr><td>aaaa</table><table><caption align=bottom>t</caption><tr><td>b</table>',
            ['aaaa 0,10 40×10', 'b 0,20 10×10'],
        ];
        yield 'no columns' => ['<table></table><table><tr></tr></table><table><tr><td>a</table>', ['a 0,0 10×10']];
    }

    /** @param  list<string>  $expected */
    #[Test]
    #[DataProvider('tables')]
    public function cells_are_placed(string $html, array $expected): void
    {
        $pages = $this->pages($html);
        $cells = self::cells($pages[0]);
        sort($cells);
        sort($expected);

        self::assertCount(1, $pages);
        self::assertSame($expected, $cells);
    }

    #[Test]
    public function a_table_without_rows_has_the_size_it_asks_for(): void
    {
        $sizes = function (string $html, float $height = 1000): array {
            $sizes = [];
            foreach ($this->pages($html, 400, $height) as $number => $page) {
                self::visit($page, 0, 0, static function (Fragment $fragment, float $x, float $y) use (&$sizes, $number): void {
                    if ($fragment->box->style->display === 'table') {
                        $sizes[] = [$number + 1, $y, $fragment->width, $fragment->height];
                    }
                });
            }

            return $sizes;
        };
        $table = '<table style="width:100px;height:50px;border:3px solid;border-spacing:4px"></table>';
        $collapsed = '<table style="width:100px;min-height:50px;border:6px solid;border-collapse:collapse"><tbody></tbody></table>';

        self::assertSame([[1, 0.0, 100.0, 50.0], [1, 50.0, 100.0, 50.0]], $sizes($table.$collapsed));
        self::assertSame([[1, 0.0, 100.0, 50.0], [2, 0.0, 100.0, 50.0]], $sizes($table.$collapsed, 80));
        self::assertSame([[1, 0.0, 100.0, 30.0]], $sizes($table, 30));
        self::assertSame([[1, 0.0, 100.0, 40.0]], $sizes(str_replace('height:50px', 'height:50px;max-height:40px', $table)));
        self::assertSame([[1, 0.0, 100.0, 60.0]], $sizes(str_replace('height:50px', 'height:50px;max-height:40px;min-height:60px', $table)));
        self::assertSame([[1, 0.0, 100.0, 50.0]], $sizes(str_replace('<tbody></tbody>', '<col>', $collapsed)));
    }

    #[Test]
    public function content_is_aligned_in_its_row(): void
    {
        $pages = $this->pages('<table><tr><td style="vertical-align:top">t<td style="vertical-align:middle">m<td style="vertical-align:bottom">b'
            .'<td style="vertical-align:baseline;padding-top:7px">p<td style="vertical-align:baseline">q<td height=50>x</table>');

        self::assertSame([['t 0', 'm 20', 'b 40', 'p 7', 'q 7', 'x 0']], self::lines($pages));
    }

    #[Test]
    public function empty_cells_can_be_hidden(): void
    {
        $html = '<table style="empty-cells:hide"><tr><td>a<td></table>';
        self::assertSame(['a 0,0 10×10'], self::cells($this->pages($html)[0]));

        $collapsed = str_replace('hide', 'hide;border-collapse:collapse', $html);
        self::assertCount(2, self::cells($this->pages($collapsed)[0]));
    }

    #[Test]
    public function headers_and_footers_repeat(): void
    {
        $html = '<table><thead><tr><td>h</thead><tfoot><tr><td>f</tfoot>'.implode('', array_map(static fn (int $i): string => "<tr><td>$i", range(1, 5))).'</table>';

        self::assertSame([['h 0', '1 10', '2 20', '3 30', 'f 40'], ['h 0', '4 10', '5 20', 'f 30']], self::lines($this->pages($html, 400, 50)));
    }

    #[Test]
    public function a_header_does_not_repeat_when_it_is_too_high_or_may_be_split(): void
    {
        $rows = implode('', array_map(static fn (int $i): string => "<tr><td>$i", range(1, 5)));

        self::assertSame(
            [['h 0', 'h 10', '1 20', '2 30', '3 40'], ['4 0', '5 10']],
            self::lines($this->pages("<table><thead><tr><td>h<br>h</thead>$rows</table>", 400, 50)),
        );
        self::assertSame(
            [['h 0', '1 10', '2 20', '3 30', '4 40'], ['5 0']],
            self::lines($this->pages("<table><thead style='break-inside:auto'><tr><td>h</thead>$rows</table>", 400, 50)),
        );
    }

    #[Test]
    public function short_rows_stay_whole_and_tall_ones_are_split(): void
    {
        $lines = static fn (string $letter, int $count): string => implode('<br>', array_fill(0, $count, $letter));

        // 50 is at most half of the page's 100
        self::assertSame(
            [['a 0', 'a 10', 'a 20', 'a 30', 'a 40', 'a 50'], ['b 0', 'b 10', 'b 20', 'b 30', 'b 40', 'c 0']],
            self::lines($this->pages('<table><tr><td>'.$lines('a', 6).'</tr><tr><td>'.$lines('b', 5).'<td>c</table>', 400, 100)),
        );
        self::assertSame(
            [['a 0', 'a 10', 'a 20', 'a 30', 'a 40', 'a 50', 'b 60', 'b 70', 'b 80', 'b 90', 'c 60'], ['b 0', 'b 10']],
            self::lines($this->pages('<table><tr><td>'.$lines('a', 6).'</tr><tr><td>'.$lines('b', 6).'<td>c</table>', 400, 100)),
        );
        self::assertSame(
            [['a 0', 'a 10', 'a 20', 'a 30', 'a 40', 'a 50'], ['b 0', 'b 10', 'b 20', 'b 30', 'b 40', 'b 50', 'c 0']],
            self::lines($this->pages('<table><tr><td>'.$lines('a', 6).'</tr><tr style="break-inside:avoid"><td>'.$lines('b', 6).'<td>c</table>', 400, 100)),
        );
    }

    #[Test]
    public function rows_and_groups_to_be_kept_whole_move_even_if_higher_than_a_page(): void
    {
        $lines = static fn (string $letter, int $count): string => implode('<br>', array_fill(0, $count, $letter));
        $row = '<tr style="break-inside:avoid"><td>'.$lines('b', 4).'</table>';
        $moved = [['a 0'], ['b 0', 'b 10', 'b 20'], ['b 0']];

        self::assertSame($moved, self::lines($this->pages("<table><tr><td>a$row", 400, 30)));
        self::assertSame($moved, self::lines($this->pages("a<table>$row", 400, 30)));
        self::assertSame(
            [['h 0', 'a 10'], ['h 0', 'b 10', 'b 20', 'b 30'], ['h 0', 'b 10']],
            self::lines($this->pages("<table><thead><tr><td>h</thead><tr><td>a$row", 400, 40)),
        );
        self::assertSame(
            [['a 0'], ['b 0', 'b 10', 'c 20'], ['c 0']],
            self::lines($this->pages('a<table><tbody style="break-inside:avoid"><tr><td>b<br>b<tr><td>c<br>c</table>', 400, 30)),
        );
        // Rows tied to it are not left alone on a page.
        self::assertSame(
            [['i 0'], ['a 0', 'b 10', 'b 20'], ['b 0', 'b 10']],
            self::lines($this->pages(str_replace('<table>', 'i<table>', "<table><tr style='break-after:avoid'><td>a$row"), 400, 30)),
        );
        // A forced break inside leaves nothing to keep whole.
        self::assertSame(
            [['a 0', 'b 10'], ['c 0']],
            self::lines($this->pages('<table><tr><td>a<tr style="break-inside:avoid"><td><p>b</p><p style="break-before:page">c</p></table>', 400, 30)),
        );
    }

    #[Test]
    public function a_row_groups_height_ends_with_the_page(): void
    {
        $table = '<table><tbody style="height:80px"><tr><td>a<tr><td>b</tbody></table>';

        self::assertSame([['a 0,0 10×25', 'b 0,25 10×25']], array_map(self::cells(...), $this->pages($table, 400, 50)));
        // A header whose set height is above a quarter of the page does not repeat, rather than being cut.
        self::assertSame(
            [['h 0,0 10×40', 'a 0,40 10×10'], ['b 0,0 10×10']],
            array_map(self::cells(...), $this->pages('<table><thead style="height:40px"><tr><td>h</thead><tr><td>a<tr style="break-before:page"><td>b</table>', 400, 100)),
        );
        // Cut by the page, it does not count.
        self::assertSame([['a 0,0 10×10'], ['b 0,0 10×10']], array_map(self::cells(...), $this->pages($table, 400, 15)));
    }

    #[Test]
    public function a_break_goes_through_a_rowspan(): void
    {
        $html = '<table><tr><td rowspan=4>a<br>b<br>c<br>d<td>1</tr><tr><td>2</tr><tr><td>3</tr><tr><td>4</table>';

        $pages = $this->pages($html, 400, 25);
        self::assertSame([['a 0', 'b 10', '1 0', '2 10'], ['c 0', 'd 10', '3 0', '4 10']], self::lines($pages));
        self::assertSame(['ab 0,0 10×20', '1 10,0 10×10', '2 10,10 10×10'], self::cells($pages[0]));
    }

    #[Test]
    public function breaks_between_rows_are_controlled(): void
    {
        self::assertSame(
            [['1 0', '2 10'], ['3 0'], ['4 0']],
            self::lines($this->pages('<table><tr><td>1<tr style="break-after:page"><td>2<tr><td>3</tr><tbody style="break-before:page"><tr><td>4</table>')),
        );
        self::assertSame(
            [['1 0', '2 10'], ['3 0', '4 10']],
            self::lines($this->pages('<table><tr><td>1<tr><td>2<tr style="break-after:avoid"><td>3<tr><td>4</table>', 400, 35)),
        );
        self::assertSame(
            [['1 0'], ['2 0', '3 10', '4 20']],
            self::lines($this->pages('<table><tr><td>1</tr><tbody style="break-inside:avoid"><tr><td>2<tr><td>3<tr><td>4</table>', 400, 35)),
        );
    }

    #[Test]
    public function the_caption_stays_with_its_table(): void
    {
        self::assertSame(
            [['x 0', 'x 10'], ['t 0', '1 10', '2 20']],
            self::lines($this->pages('x<br>x<table><caption>t</caption><tr><td>1<tr><td>2</table>', 400, 35)),
        );
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function captionMargins(): iterable
    {
        $row = '<tr><td>a</table>x';
        yield 'its content keeps its margins inside' => [
            "<table><caption style='margin:7px 0'><p style='margin:10px 0'>t</p></caption>$row", ['t 17', 'a 44', 'x 54'],
        ];
        yield 'also margins of an empty box' => ["<table><caption><div style='margin:8px 0'></div></caption>$row", ['a 8', 'x 18']];
        yield 'below the table' => [
            "<table><caption align=bottom><p style='margin:10px 0'>t</p></caption>$row", ['a 0', 't 20', 'x 40'],
        ];
        yield 'its own margins stay apart from the table\'s' => [
            "<p>y</p><table style='margin:9px 0'><caption style='margin:7px 0 6px'>t</caption>$row", ['y 0', 't 26', 'a 42', 'x 61'],
        ];
        yield 'and from each other' => [
            "<p>y</p><table style='margin:9px 0'><caption style='margin:7px 0 6px'></caption>$row", ['y 0', 'a 32', 'x 51'],
        ];
    }

    /** @param  list<string>  $expected */
    #[Test]
    #[DataProvider('captionMargins')]
    public function margins_stay_inside_captions(string $html, array $expected): void
    {
        self::assertSame([$expected], self::lines($this->pages($html)));
    }

    #[Test]
    public function nested_tables_go_on_where_they_stopped(): void
    {
        $inner = '<table><thead><tr><td>h</thead>'.implode('', array_map(static fn (int $i): string => "<tr><td>$i", range(1, 6))).'</table>';

        self::assertSame(
            [['h 0', '1 10', '2 20', '3 30', 'z 0'], ['h 0', '4 10', '5 20', '6 30']],
            self::lines($this->pages("<table><tr><td>$inner<td>z</table>", 400, 40)),
        );
    }

    /** A header that is too high to repeat must not be laid out again to find that out on every page. */
    #[Test]
    public function a_high_header_is_tried_once(): void
    {
        $counter = new CountingLines;
        $pages = $this->pages('<table><thead>'.str_repeat('<tr><td>h', 500).'</thead>'.str_repeat('<tr><td>b', 500).'</table>', 400, 100, $counter);

        self::assertCount(100, $pages);
        self::assertLessThan(3000, $counter->laidOut);
    }

    #[Test]
    public function captions_are_measured_once(): void
    {
        $counter = new CountingLines;
        $pages = $this->pages('<table>'.str_repeat('<caption>c</caption>', 500).'<tr><td>a</table>', 400, 100, $counter);

        self::assertGreaterThan(50, count($pages));
        self::assertLessThan(600, $counter->measured);
    }

    /** @return iterable<string, array{string, list<list<string>>}> */
    public static function hugeEdges(): iterable
    {
        yield 'block' => ['<div style="padding-top:250px">a</div>b', [[], ['a 0', 'b 10']]];
        yield 'nested block' => ['<div style="padding-top:20px"><div style="border-top:90px solid">a</div></div>b', [[], ['a 90'], ['b 0']]];
        yield 'cell' => ['<table><tr><td style="padding-top:250px">a<td>b</table>', [['b 0'], ['a 0']]];
        yield 'table' => ['<table style="padding-top:250px"><tr><td>a</table>', [[], ['a 0']]];
        yield 'spacing' => ['<table style="border-spacing:0 250px"><tr><td>a<tr><td>b</table>', [['a 90'], ['b 90']]];
    }

    /** @param  list<list<string>>  $expected */
    #[Test]
    #[DataProvider('hugeEdges')]
    public function an_edge_higher_than_the_page_does_not_hide_the_text(string $html, array $expected): void
    {
        self::assertSame($expected, self::lines($this->pages($html, 400, 100)));
    }

    /** Blocks make tokens of their own around the table's, which must reach the table again as it was. */
    #[Test]
    public function blocks_around_a_table_pass_its_token_on_unchanged(): void
    {
        $pages = $this->pages(
            '<div><div><table><tr><td>a<td rowspan=2>r1<br>r2<br>r3<br>r4<br>r5<br>r6<br>r7'
            .'<tr><td>b1<br>b2<br>b3<br>b4<br>b5<br>b6<br>b7<td>c1<br>c2</table></div></div>',
            400,
            30,
        );

        self::assertSame([
            ['a 0', 'r1 0', 'r2 10', 'r3 20', 'b1 10', 'b2 20', 'c1 10', 'c2 20'],
            ['r4 0', 'r5 10', 'r6 20', 'b3 0', 'b4 10', 'b5 20'],
            ['r7 0', 'b6 0', 'b7 10'],
        ], self::lines($pages));
        foreach (array_slice($pages, 0, 2) as $page) {
            $tables = [];
            self::visit($page, 0, 0, static function (Fragment $fragment) use (&$tables): void {
                if ($fragment->box->style->display === 'table') {
                    $tables[] = $fragment;
                }
            });
            self::assertCount(1, $tables);
            self::assertInstanceOf(TableBreakToken::class, $tables[0]->breakToken);
            $token = $page->breakToken;
            for ($depth = 0; $token !== null && ! $token instanceof TableBreakToken; $depth++) {
                $token = $token->inner;
            }
            self::assertGreaterThanOrEqual(3, $depth);
            self::assertSame($tables[0]->breakToken, $token);
            self::assertSame(1, $token->row);
            self::assertTrue($token->isRowSplit);
            self::assertCount(3, $token->open);
        }
    }

    /** Laying out each level twice would take 2 to the power of 40 steps. */
    #[Test]
    public function deep_nesting_does_not_multiply_the_work(): void
    {
        $words = implode(' ', array_map(static fn (int $i): string => "w$i", range(1, 100)));
        $started = microtime(true);
        $pages = $this->pages(str_repeat('<table><thead><tr><th>h</thead><tr><td>', 40).$words.str_repeat('</table>', 40), 60, 700);

        self::assertStringContainsString('w100 ', implode(' ', self::lines($pages)[count($pages) - 1]));
        self::assertLessThan(20, microtime(true) - $started);
    }

    #[Test]
    public function a_row_background_is_one_area(): void
    {
        $page = $this->pages('<table><tr style="background:red"><td>a<td>b</tr><tr style="background:red"><td>c<td>d</table>')[0];
        $areas = [];
        self::visit($page, 0, 0, static function (object $fragment, float $x, float $y) use (&$areas): void {
            if ($fragment->box->style->backgroundColor->alpha > 0) {
                $areas[] = "$x,$y {$fragment->width}×{$fragment->height}";
            }
        });

        self::assertSame(['0,0 20×20'], $areas);
    }
}
