<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Layout\Fragment;
use Papyrus\Limits;
use Papyrus\Layout\TableBorders;
use Papyrus\Layout\TableGrid;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Conflicts between collapsed borders: CSS 2.2, section 17.6.2.1. */
final class TableBordersTest extends TableTestCase
{
    private const string TABLE = '<table style="border-collapse:collapse;%s">%s</table>';

    /** @return iterable<string, array{string, string}> cells, and the border between the first two */
    public static function conflicts(): iterable
    {
        $cells = static fn (string $left, string $right): string => "<tr><td style='border-right:$left'>a<td style='border-left:$right'>b";
        yield 'the wider wins' => [$cells('1px double red', '2px dotted blue'), '2 dotted blue'];
        yield 'then the style' => [$cells('2px dashed red', '2px solid blue'), '2 solid blue'];
        yield 'double before solid' => [$cells('2px solid red', '2px double blue'), '2 double blue'];
        yield 'dotted before ridge' => [$cells('2px ridge red', '2px dotted blue'), '2 dotted blue'];
        yield 'groove before inset' => [$cells('2px inset red', '2px groove blue'), '2 groove blue'];
        yield 'then the left one' => [$cells('2px solid red', '2px solid blue'), '2 solid red'];
        yield 'hidden beats all' => [$cells('9px double red', '0 hidden blue'), 'none'];
        yield 'none loses to all' => [$cells('9px none red', '1px inset blue'), '1 ridge blue'];
        yield 'a cell beats a column' => ['<col style="border-right:2px solid blue"><tr><td style="border-right:2px solid red">a<td>b', '2 solid red'];
        yield 'a wider column beats a cell' => ['<col style="border-right:3px solid blue"><tr><td style="border-right:2px solid red">a<td>b', '3 solid blue'];
        yield 'a column beats its group' => [
            '<colgroup><col></colgroup><colgroup style="border-left:2px solid blue"><col style="border-left:2px solid red"></colgroup><tr><td>a<td>b', '2 solid red',
        ];
    }

    #[Test]
    #[DataProvider('conflicts')]
    public function the_right_border_wins(string $rows, string $expected): void
    {
        [$borders] = $this->borders(sprintf(self::TABLE, '', $rows));

        self::assertSame($expected, $this->describe($borders, $borders->down(0, 1)));
    }

    /** @return iterable<string, array{string, string}> rows, and the border between the first two rows */
    public static function rows(): iterable
    {
        yield 'a cell beats a row' => ['<tr style="border-bottom:2px solid blue"><td style="border-bottom:2px solid red">a<tr><td>b', '2 solid red'];
        yield 'a row beats a group' => [
            '<tbody><tr style="border-bottom:2px solid red"><td>a</tbody><tbody style="border-top:2px solid blue"><tr><td>b</tbody>', '2 solid red',
        ];
        yield 'the upper row wins' => ['<tr style="border-bottom:2px solid red"><td>a<tr style="border-top:2px solid blue"><td>b', '2 solid red'];
        yield 'no line inside a rowspan' => ['<tr style="border-bottom:2px solid red"><td rowspan=2>a<tr><td>b', 'none'];
    }

    #[Test]
    #[DataProvider('rows')]
    public function borders_between_rows(string $rows, string $expected): void
    {
        [$borders] = $this->borders(sprintf(self::TABLE, '', $rows));

        self::assertSame($expected, $this->describe($borders, $borders->across(1, 0)));
    }

    #[Test]
    public function the_table_loses_to_everything_inside_it(): void
    {
        [$borders, $grid] = $this->borders(sprintf(self::TABLE, 'border:2px solid blue', '<col style="border-top:2px solid red"><col><tr><td>a<td>b'));

        self::assertSame('2 solid red', $this->describe($borders, $borders->across(0, 0)));
        self::assertSame('2 solid blue', $this->describe($borders, $borders->across(0, 1)));
        self::assertSame([1.0, 1.0, 1.0, 1.0], $borders->outside(1, $grid->columns));
        self::assertSame([1.0, 0.0, 1.0, 1.0], $borders->around($grid->cells[0][0]));
    }

    #[Test]
    public function equal_borders_are_painted_as_one_line(): void
    {
        $html = '<table style="border-collapse:collapse"><tr><td style="border:2px solid">a<td style="border:2px solid">b<tr><td style="border:2px solid">c<td style="border:2px solid">d</table>';
        $lines = [];
        self::visit($this->pages($html)[0], 0, 0, static function (Fragment $fragment, float $x, float $y) use (&$lines): void {
            if ($fragment->box->children === [] && $fragment->box->style->borderTopWidth + $fragment->box->style->borderLeftWidth > 0
                && $fragment->box->style->display === 'block') {
                $lines[] = "$x,$y {$fragment->width}×{$fragment->height}";
            }
        });
        sort($lines, SORT_STRING);

        // Cells are 12 by 12; half of the outer borders lies outside them.
        self::assertSame(['0,0 26×2', '0,0 2×26', '0,12 26×2', '0,24 26×2', '12,0 2×26', '24,0 2×26'], $lines);
    }

    #[Test]
    public function a_repeated_header_keeps_its_line(): void
    {
        $rows = '<tr><td>1<tr><td>2<tr><td>3<tr><td>4';
        $html = "<table style='border-collapse:collapse'><thead style='border-bottom:4px solid'><tr><td>h</thead>$rows</table>";

        $pages = $this->pages($html, 400, 50);
        self::assertSame([['h 0', '1 14', '2 24', '3 34'], ['h 0', '4 14']], self::lines($pages));
        foreach ($pages as $page) {
            $found = 0;
            self::visit($page, 0, 0, static function (Fragment $fragment, float $x, float $y) use (&$found): void {
                $found += $fragment->height === 4.0 && $y === 10.0 ? 1 : 0;
            });
            self::assertSame(1, $found);
        }
    }

    /** @return array{TableBorders, TableGrid} */
    private function borders(string $html): array
    {
        $table = self::find($this->build(self::STYLE.$html), 'table');
        self::assertNotNull($table);
        $grid = new TableGrid($table, new Limits);

        return [new TableBorders($grid, $table->style), $grid];
    }

    private function describe(TableBorders $borders, int $border): string
    {
        if (! $borders->isDrawn($border)) {
            return 'none';
        }
        $style = $borders->box($border, true)->style;

        return "$style->borderTopWidth {$style->borderTopStyle->value} ".($style->borderTopColor->red > 0 ? 'red' : 'blue');
    }
}
