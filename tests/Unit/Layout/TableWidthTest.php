<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Limits;
use Papyrus\PapyrusException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Column widths worked out by hand. Column "aaaa" is 40 wide; "bb cc" is 20 to 50. */
final class TableWidthTest extends TableTestCase
{
    private const string ROW = '<tr><td>aaaa<td>bb cc</tr>';

    /** @return iterable<string, array{string, list<float>, 2?: float}> */
    public static function automatic(): iterable
    {
        yield 'enough room: what they prefer' => ['<table>'.self::ROW.'</table>', [40, 50]];
        // 75 is halfway between 40 + 20 and 40 + 50
        yield 'between' => ['<table>'.self::ROW.'</table>', [40, 35], 75];
        yield 'too narrow: the narrowest' => ['<table>'.self::ROW.'</table>', [40, 20], 30];
        // 110 left over, shared 40 to 50
        yield 'wide table' => ['<table width=200>'.self::ROW.'</table>', [88.89, 111.11]];
        yield 'percentage of a set width' => ['<table width=200><tr><td width="25%">aaaa<td>bb cc</table>', [50, 150]];
        // 40 is a quarter of 160
        yield 'percentage in an automatic table' => ['<table><tr><td width="25%">aaaa<td>bb cc</table>', [40, 120]];
        $sum = 'style="width:calc(20% + 80px)"';
        yield 'a sum with a percentage is auto' => ["<table width=400><col $sum><tr><td>aa<td>bb</table>", [200, 200]];
        yield 'also on a cell' => ["<table width=400><tr><td $sum>aa<td>bb</table>", [200, 200]];
        yield 'another cell may set the width' => ["<table width=400><tr><td $sum>aa<td>bb<tr><td width=100>a<td>b</table>", [100, 300]];
        yield 'a sum without pixels is a percentage' => ['<table width=400><tr><td style="width:calc(20% + 0px)">aa<td>bb</table>', [80, 320]];
        yield 'percentages over 100' => ['<table width=200><tr><td width="80%">a<td width="80%">b</table>', [160, 40]];
        yield 'the free column takes the rest' => ['<table width=300><tr><td width=100>aaaa<td>bb cc</table>', [100, 200]];
        yield 'set columns share when none is free' => ['<table width=300><tr><td width=50>a<td width=100>b</table>', [100, 200]];
        yield 'content beats a smaller width' => ['<table><tr><td width=10>aaaa<td>b</table>', [40, 10]];
        yield 'col' => ['<table><col width=70><col style="width:30px">'.self::ROW.'</table>', [70, 30]];
        yield 'colgroup' => ['<table><colgroup span=2 width=70></colgroup>'.self::ROW.'</table>', [70, 70]];
        yield 'col beats colgroup' => ['<table><colgroup width=70><col><col width=60></colgroup>'.self::ROW.'</table>', [70, 60]];
        yield 'min-width' => ['<table><tr><td style="min-width:90px">a<td>b</table>', [90, 10]];
        yield 'max-width' => ['<table><tr><td style="max-width:30px">a b c d e<td>b</table>', [30, 10]];
        yield 'padding and borders count' => ['<table><tr><td style="padding:0 3px;border:2px solid">a<td>b</table>', [20, 10]];
        yield 'box-sizing' => ['<table><tr><td style="padding:0 3px;width:50px;box-sizing:border-box">a<td style="padding:0 3px;width:50px">b</table>', [50, 56]];
        // 60 needed, 20 there, 40 missing: shared 10 to 10
        yield 'span' => ['<table><tr><td>a<td>b</tr><tr><td colspan=2>cccccc</table>', [30, 30]];
        yield 'span over spacing' => ['<table style="border-spacing:4px"><tr><td>a<td>b</tr><tr><td colspan=2>cccccc</table>', [28, 28]];
        // Shared by what the columns prefer, 10 to 30
        yield 'span, unequal' => ['<table><tr><td>a<td>bbb</tr><tr><td colspan=2>cccccccc</table>', [20, 60]];
        yield 'span leaves set columns alone' => ['<table><tr><td width=20>a<td>b</tr><tr><td colspan=2>cccccccc</table>', [20, 60]];
        yield 'span with a percentage' => ['<table width=200><tr><td>a<td>b<td>c</tr><tr><td colspan=2 width="60%">d<td>e</table>', [60, 60, 80]];
        yield 'columns that only one span covers are one' => ['<table><tr><td colspan=5>aaaa<td>b</table>', [40, 10]];
        yield 'nested' => ['<table><tr><td><table><tr><td>aaaa<td>b</table><td>c</table>', [50, 10]];
        yield 'a set width holds for the whole column' => ['<table><tr><td width=30>a</tr><tr><td>bb cc</table>', [30]];
        // From 10 + 10 with broken words to 80 + 20 without: 30 of 80
        yield 'break-word gives way only when needed' => ['<table style="overflow-wrap:break-word"><tr><td>aaaaaaaa<td>bb</table>', [36.25, 13.75], 50];
    }

    /** @param  list<float>  $expected */
    #[Test]
    #[DataProvider('automatic')]
    public function automatic_widths(string $html, array $expected, float $width = 400): void
    {
        self::assertEquals($expected, $this->widths($html, $width));
    }

    /**
     * What stands in a cell beside a cell with "bb cc", with 230 of room. The table in it needs 208.
     * Chromium gives the same columns.
     *
     * @return iterable<string, array{string, list<float>, 2?: float, 3?: string}>
     */
    public static function nested(): iterable
    {
        $table = static fn (string $style, string $cells = '<td>a<td>b'): string => "<table style=\"$style\"><tr>$cells</table>";
        yield 'a set width is the least' => [$table('width:208px'), [208, 22]];
        yield 'with less room than that' => [$table('width:208px'), [208, 20], 150];
        yield 'with enough room' => [$table('width:208px'), [208, 50], 400];
        yield 'as an attribute' => ['<table width=208><tr><td>a</table>', [208, 22]];
        yield 'fixed layout' => [$table('table-layout:fixed;width:208px'), [208, 22]];
        yield 'fixed layout outside' => [$table('width:208px'), [115, 115], 230, 'table-layout:fixed;width:230px'];
        yield 'padding, borders and margins' => [$table('box-sizing:content-box;width:180px;padding:5px;border:2px solid;margin:7px'), [208, 22]];
        yield 'collapsed borders' => [$table('width:208px;border-collapse:collapse;border:4px solid'), [208, 22]];
        yield 'from right to left' => [$table('width:208px'), [208, 22], 230, 'direction:rtl'];
        yield 'a percentage' => [$table('width:100%'), [20, 50]];
        yield 'max-width' => [$table('width:208px;max-width:150px'), [150, 50], 400];
        yield 'max-width, fixed layout' => [$table('table-layout:fixed;width:208px;max-width:150px'), [150, 50], 400];
        yield 'fixed layout with wider cells' => [$table('table-layout:fixed;width:60px', '<td width=104>a<td width=104>b'), [208, 22]];
        yield 'fixed layout with wider columns' => ['<table style="table-layout:fixed;width:60px"><col width=104><col width=104><tr><td>a<td>b</table>', [208, 22]];
        yield 'fixed layout, wider than max-width' => [$table('table-layout:fixed;width:60px;max-width:50px', '<td width=208>a<td>b'), [208, 22]];
        yield 'fixed layout, spacing and padding' => [$table('table-layout:fixed;width:60px;border-spacing:4px;padding:0', '<td style="width:90px;padding:0 3px">a<td style="width:100px">b'), [208, 22]];
        yield 'fixed layout, a percentage beside pixels' => [$table('table-layout:fixed;width:60px', '<td width="50%">a<td width=100>b'), [100, 50]];
        yield 'max-width of the content box' => [$table('box-sizing:content-box;width:208px;max-width:130px;padding:0 8px;border:solid;border-width:0 2px'), [150, 50], 400];
        yield 'min-width of the content box' => [$table('box-sizing:content-box;min-width:188px;padding:0 8px;border:solid;border-width:0 2px'), [208, 22]];
        yield 'max-width below the content' => [$table('width:208px;max-width:15px'), [20, 50]];
        yield 'max-width alone' => [$table('max-width:30px', '<td>a b c d e'), [30, 50]];
        yield 'max-width in per cent' => [$table('width:208px;max-width:100%'), [208, 22]];
        yield 'min-width' => [$table('min-width:208px'), [208, 22]];
        yield 'min-width over width' => [$table('width:50px;min-width:208px'), [208, 22]];
        yield 'min-width in per cent' => [$table('min-width:50%'), [20, 50]];
        // The 2 left over go to the words that are broken.
        yield 'long words in it' => [$table('width:208px;overflow-wrap:anywhere', '<td>'.str_repeat('a', 30)), [210, 20]];
        yield 'float' => [$table('float:right;width:208px'), [208, 22]];
        yield 'in a float' => ['<div style="float:left">'.$table('width:208px').'</div>', [208, 22]];
        yield 'in another table' => [$table('', '<td>'.$table('width:208px')), [208, 22]];
        yield 'in a block with less' => ['<div style="width:100px">'.$table('width:208px').'</div>', [100, 50]];
    }

    /** @param  list<float>  $expected */
    #[Test]
    #[DataProvider('nested')]
    public function nested_tables_keep_their_width(string $content, array $expected, float $width = 230, string $style = ''): void
    {
        self::assertEquals($expected, $this->widths("<table style=\"$style\"><tr><td>$content<td>bb cc</table>", $width));
    }

    #[Test]
    public function long_words_beside_a_nested_table_break_before_it_gets_narrower(): void
    {
        $html = '<table><tr><td><table style="width:208px"><tr><td>a</table><td style="overflow-wrap:break-word">bbbbbbbb</table>';

        self::assertEquals([208, 22], $this->widths($html, 230));
        self::assertSame([], $this->warnings->all());
        $this->widths($html, 210);
        self::assertStringContainsString('A table is wider', implode("\n", $this->warnings->all()));
    }

    /** @return iterable<string, array{string, list<float>}> */
    public static function fixed(): iterable
    {
        $table = '<table style="table-layout:fixed;width:300px">';
        yield 'pixels, percentage, automatic' => ["$table<tr><td width=50>a<td width='20%'>b<td>c</table>", [50, 60, 190]];
        yield 'content does not count' => ["$table<tr><td>aaaaaaaaaaaaaaaaaaaaaaaaa<td>b<td>c</table>", [100, 100, 100]];
        yield 'later rows do not count' => ["$table<tr><td>a<td>b</tr><tr><td width=200>c<td>d</table>", [150, 150]];
        yield 'a span shares its width' => ["$table<tr><td colspan=2 width=100>a<td>b</table>", [50, 50, 200]];
        yield 'col beats the first row' => ["$table<col width=80><tr><td width=50>a<td>b</table>", [80, 220]];
        $sum = 'style="width:calc(20% + 90px)"';
        yield 'a sum with a percentage is auto' => ["$table<col $sum><tr><td>a<td>b</table>", [150, 150]];
        yield 'below it the group or the first row counts' => ["$table<colgroup width=90><col $sum></colgroup><col $sum><tr><td>a<td width=60>b<td>c</table>", [90, 60, 150]];
        $edges = 'padding:0 15px;border:solid;border-width:0 5px';
        yield 'padding and border come on top of a percentage' => ["$table<tr><td style='width:50%;$edges'>a<td>b</table>", [190, 110]];
        yield 'not with border-box' => ["$table<tr><td style='width:50%;box-sizing:border-box;$edges'>a<td>b</table>", [150, 150]];
        yield 'nor for the width of a column' => ["$table<col width='50%'><tr><td style='$edges'>a<td>b</table>", [150, 150]];
        // 75 + 40 and 75, grown to 300
        yield 'percentages below 100 grow with their padding' => ["$table<tr><td style='width:25%;$edges'>a<td width='25%'>b</table>", [181.58, 118.42]];
        yield 'pixels grow before percentages' => ["$table<tr><td style='width:25%;$edges'>a<td width=50>b</table>", [115, 185]];
        // 60 + 40 and 240 + 40, shrunk to 300
        yield 'too much shrinks with its padding' => ["$table<tr><td style='width:20%;$edges'>a<td style='width:80%;$edges'>b</table>", [78.95, 221.05]];
        yield 'padding of a percentage does not widen the table' => [
            "$table<tr><td style='width:30%;padding:10px;border:3px solid'>a<td style='width:260px;padding:10px;border:3px solid'>b</table>", [14, 286],
        ];
        yield 'percentages over 100' => ["$table<tr><td width=50>a<td width='100%'>b<td width='100%'>c</table>", [50, 125, 125]];
        yield 'nothing free' => ["$table<tr><td width=50>a<td width=100>b</table>", [100, 200]];
        yield 'too wide' => ["$table<tr><td width=250>a<td width=250>b</table>", [250, 250]];
        yield 'spacing' => ['<table style="border-spacing:10px;table-layout:fixed;width:300px"><tr><td>a<td>b</table>', [135, 135]];
        yield 'needs a width' => ['<table style="table-layout:fixed"><tr><td>aaaa<td>b</table>', [40, 10]];
        // Values measured in Chromium 147 with a 300 px table. A percentage is of the content width; a cell's padding or border comes on top.
        yield 'padding adds to a percentage' => ['<table style="table-layout:fixed;width:300px"><tr><td style="width:50%;padding:0 5px">a<td>b</table>', [160, 140]];
        yield 'padding and spacing' => ['<table style="border-spacing:2px;table-layout:fixed;width:300px"><tr><td style="width:50%;padding:0 5px">a<td>b</table>', [157, 137]];
        yield 'padding; the rest goes to the pixel column' => ['<table style="table-layout:fixed;width:300px"><tr><td style="width:30%;padding:0 5px">a<td style="width:40px;padding:0">b</table>', [100, 200]];
        yield 'border and spacing' => ['<table style="border-spacing:2px;table-layout:fixed;width:300px"><tr><td style="width:30%;padding:0;border:2px solid">a<td style="width:40px;padding:0;border:2px solid">b</table>', [92.2, 201.8]];
        yield 'three columns, padding 1px' => ['<table style="border-spacing:2px;table-layout:fixed;width:300px"><tr><td style="width:20%;padding:1px">a<td style="width:30%;padding:1px">b<td style="padding:1px">c</table>', [60.4, 89.6, 142]];
        yield 'border-collapse' => ['<table style="border-collapse:collapse;table-layout:fixed;width:300px"><tr><td style="width:30%;padding:0;border:2px solid">a<td style="width:40px;padding:0;border:2px solid">b</table>', [91.4, 206.6]];
        // With border-box the percentage already includes the padding.
        yield 'border-box is unchanged' => ['<table style="table-layout:fixed;width:300px"><tr><td style="width:50%;padding:0 5px;box-sizing:border-box">a<td>b</table>', [150, 150]];
    }

    /** @param  list<float>  $expected */
    #[Test]
    #[DataProvider('fixed')]
    public function fixed_widths(string $html, array $expected): void
    {
        self::assertEquals($expected, $this->widths($html));
    }

    #[Test]
    public function a_table_that_cannot_fit_is_reported(): void
    {
        $this->widths('<table><tr><td>aaaaaaaa</table>', 50);

        self::assertStringContainsString('A table is wider', implode("\n", $this->warnings->all()));
    }

    #[Test]
    public function too_many_cells_are_refused(): void
    {
        $rows = str_repeat('<tr><td colspan=1000>x', 1100);

        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage((string) (new Limits)->maxTableSlots);
        $this->widths("<table>$rows</table>");
    }

    /** Each table alone is allowed, but their grids are in memory together. */
    #[Test]
    public function the_columns_of_all_tables_count_together(): void
    {
        $table = '<table>'.str_repeat('<col span=1000>', 40).'<tr><td>x</table>';
        self::assertCount(1, $this->pages($table));

        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('Limits::$maxTableSlots');
        $this->pages(str_repeat($table, 3));
    }

    /** Columns that one span covers are kept as one, so they do not use up the limit. */
    #[Test]
    public function wide_spans_in_many_tables_are_fine(): void
    {
        $page = $this->pages(str_repeat('<table><tr><td colspan=1000>x</table>', 150), 400, 5000);

        self::assertCount(150, self::cells($page[0]));
    }

    #[Test]
    public function too_many_columns_are_refused(): void
    {
        $this->expectException(PapyrusException::class);
        $this->widths('<table>'.str_repeat('<col span=1000>', 200).'<tr><td>x</table>');
    }
}
