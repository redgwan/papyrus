<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Html;

use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Which boxes a table gets, whatever its elements are. */
final class TableFixupTest extends HtmlTestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function tables(): iterable
    {
        $cell = "table-cell['x']";
        $table = "table[table-row-group[table-row[$cell]]]";
        yield 'complete' => ['<table><tr><td>x</table>', $table];
        yield 'cell alone' => ['<div style="display:table-cell">x</div>', $table];
        yield 'neighbouring cells share a row' => [
            '<div style="display:table-cell">x</div> <div style="display:table-cell">y</div>',
            "table[table-row-group[table-row[$cell table-cell['y']]]]",
        ];
        yield 'row alone' => ['<div style="display:table-row"><div style="display:table-cell">x</div></div>', $table];
        yield 'text in a table' => ['<div style="display:table">x</div>', $table];
        yield 'text in a row' => ['<div style="display:table"><div style="display:table-row">x</div></div>', $table];
        yield 'block in a row' => [
            '<div style="display:table-row"><p>x</p></div>', "table[table-row-group[table-row[table-cell[block['x']]]]]",
        ];
        yield 'groups are ordered' => [
            '<table><tfoot><tr><td>f</tfoot><tbody><tr><td>x</tbody><thead><tr><td>h</thead></table>',
            "table[table-header-group[table-row[table-cell['h']]] table-row-group[table-row[$cell]] table-footer-group[table-row[table-cell['f']]]]",
        ];
        yield 'second header is an ordinary group' => [
            '<table><thead><tr><td>x</thead><thead><tr><td>y</thead></table>',
            "table[table-header-group[table-row[$cell]] table-row-group[table-row[table-cell['y']]]]",
        ];
        yield 'captions stay outside' => [
            '<table><caption>c</caption><caption align=bottom>d</caption><tr><td>x</table>', "block[table-caption['c'] $table table-caption['d']]",
        ];
        yield 'hidden cell' => ['<table><tr><td style="display:none">y<td>x</table>', $table];
    }

    #[Test]
    #[DataProvider('tables')]
    public function missing_boxes_are_added(string $html, string $expected): void
    {
        self::assertSame($expected, implode(' ', array_map(self::roles(...), $this->body($html)->children)));
    }

    #[Test]
    public function table_attributes_are_hints(): void
    {
        $table = $this->body('<table border=3 cellpadding=5 cellspacing=7 width="50%" bgcolor=red align=right><tr valign=bottom><td nowrap width=40 height=30>x<td align=center style="padding:0">y</table>')->children[0];
        $cells = $table->children[0]->children[0]->children;

        self::assertSame(3.0, $table->style->borderTopWidth);
        self::assertSame([7.0, 7.0], $table->style->borderSpacing);
        self::assertSame(50.0, $table->style->width?->percent);
        self::assertSame(1.0, $table->style->backgroundColor->red);
        self::assertNull($table->style->marginLeft);
        self::assertSame([1.0, 5.0, 'bottom', 40.0, 30.0], [
            $cells[0]->style->borderTopWidth, $cells[0]->style->paddingLeft->px, $cells[0]->style->verticalAlign, $cells[0]->style->width?->px, $cells[0]->style->height?->px,
        ]);
        self::assertSame([0.0, '-webkit-center'], [$cells[1]->style->paddingLeft->px, $cells[1]->style->textAlign]);
    }

    #[Test]
    public function spans_are_read_as_html_does(): void
    {
        $row = $this->body('<table><tr><td colspan=0>a<td colspan=2000>b<td colspan=x rowspan=0>c<td rowspan=99999>d<td colspan=" 3px">e</table>')->children[0]->children[0]->children[0];

        self::assertSame(
            [[1, 1], [1000, 1], [1, 0], [1, 65534], [3, 1]],
            array_map(static fn (Box $cell): array => [$cell->colSpan, $cell->rowSpan], $row->children),
        );
    }

    private static function roles(Box $box): string
    {
        return $box->kind === BoxKind::Text ? "'".trim($box->text)."'"
            : $box->style->display.'['.implode(' ', array_map(self::roles(...), $box->children)).']';
    }
}
