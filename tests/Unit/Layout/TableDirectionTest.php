<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Layout\TableBorders;
use Papyrus\Layout\TableGrid;
use Papyrus\Limits;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Tables from right to left. Every character of the fake fonts is 10 by 10. */
final class TableDirectionTest extends TableTestCase
{
    /** @return iterable<string, array{string, list<string>}> */
    public static function tables(): iterable
    {
        yield 'the first column is on the right' => [
            '<table dir=rtl><col style="width:20px"><col><col style="width:30px"><tr><td>a<td>b<td>c</table>',
            ['a 40,0 20×10', 'b 30,0 10×10', 'c 0,0 30×10'],
        ];
        yield 'spans' => [
            '<table dir=rtl><tr><td rowspan=2>a<td colspan=2>b<tr><td>c<td>d</table>',
            ['a 20,0 10×20', 'b 0,0 20×10', 'c 10,10 10×10', 'd 0,10 10×10'],
        ];
        yield 'rows, groups and cells do not move columns' => [
            '<table><tbody dir=rtl><tr dir=rtl><td dir=rtl>a<td>b</table><table dir=rtl><tr dir=ltr><td dir=ltr>c<td>d</table>',
            ['a 0,0 10×10', 'b 10,0 10×10', 'c 10,10 10×10', 'd 0,10 10×10'],
        ];
        yield 'the containing block says where the table stands' => [
            '<div dir=rtl><table><tr><td>a</table><table dir=ltr><tr><td>b</table><table style="margin-right:auto"><tr><td>c</table></div>',
            ['a 390,0 10×10', 'b 390,10 10×10', 'c 0,20 10×10'],
        ];
        yield 'a wide caption sticks out at the end' => [
            '<div dir=rtl><table><caption>ttt</caption><tr><td>a</table></div>',
            ['a 390,10 10×10'],
        ];
    }

    /** @param  list<string>  $expected */
    #[Test]
    #[DataProvider('tables')]
    public function cells_are_placed(string $html, array $expected): void
    {
        $cells = self::cells($this->pages($html)[0]);
        sort($cells);

        self::assertSame($expected, $cells);
    }

    #[Test]
    public function headers_repeat_and_rows_split_as_from_left_to_right(): void
    {
        $html = '<table><thead><tr><td>h<td>i</thead><tr><td>1<br>2<br>3<br>4<br>5<br>6<td>b</table>';
        $ltr = $this->pages($html, 400, 40);
        $rtl = $this->pages(str_replace('<table>', '<table dir=rtl>', $html), 400, 40);

        self::assertCount(count($ltr), $rtl);
        self::assertSame(self::lines($ltr), self::lines($rtl));
        foreach ($rtl as $i => $page) {
            self::assertNotSame(self::cells($ltr[$i]), self::cells($page));
        }
    }

    #[Test]
    public function of_two_equal_borders_the_one_nearer_the_start_wins(): void
    {
        $table = '<table dir=rtl style="border-collapse:collapse;border-right:4px solid red"><tr>'
            .'<td style="border-left:2px solid red">a<td style="border-right:2px solid blue">b</table>';
        $root = $this->build(self::STYLE.$table);
        $found = self::find($root, 'table');
        self::assertNotNull($found);
        $grid = new TableGrid($found, new Limits);
        $borders = new TableBorders($grid, $found->style);

        self::assertSame(1.0, $borders->box($borders->down(0, 1), true)->style->borderTopColor->red);
        // [top, right, bottom, left]: the table's right border is that of the first cell.
        self::assertSame([0.0, 2.0, 0.0, 1.0], $borders->around($grid->cells[0][0]));
        self::assertSame([0.0, 1.0, 0.0, 0.0], $borders->around($grid->cells[0][1]));
    }
}
