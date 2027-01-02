<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Layout\Fragment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** <center>, the align attribute and text-align: what they do to text, blocks and tables. As measured in Chromium. */
final class BlockAlignmentTest extends FloatTestCase
{
    /** Without text-align, unlike that of the other tests */
    protected const string STYLE = '<style>body { margin: 0; font-size: 10px; line-height: 10px }
        p, h1 { margin: 0; font-size: 10px } td, th { padding: 0 } table { border-spacing: 0 }</style>';

    private const string TABLE = '<table width=200><tr><td>a1</table>';

    private const string BLOCK = '<div style="width:100px">a1</div>';

    /** @return iterable<string, array{string, array<string, float>}> HTML, and where words begin in 400 of width */
    public static function documents(): iterable
    {
        yield 'text-align goes into a table' => ['<div style="text-align:right">b1'.self::TABLE.'</div>', ['b1' => 380, 'a1' => 180]];
        yield 'center places a table and ends there' => ['<center>b1'.self::TABLE.'</center>', ['b1' => 190, 'a1' => 100]];
        yield 'center places a block and its text' => ['<center>'.self::BLOCK.'</center>', ['a1' => 190]];
        yield 'an element that is only displayed as a table' => [
            '<center><div style="display:table;width:200px"><div style="display:table-cell">a1</div></div></center>', ['a1' => 190],
        ];
        yield 'inherit takes the same way' => ['<center><table width=200 style="text-align:inherit"><tr><td>a1</table></center>', ['a1' => 100]];
        yield 'a table with it itself' => ['<table width=200 style="text-align:-webkit-center"><tr><td>a1</table>', ['a1' => 0]];
        yield 'a cell in it can align again' => ['<center><table width=200><tr align=right><td>a1</table></center>', ['a1' => 280]];
        yield 'a header cell in it is centred' => ['<div align=right><table width=300><tr><th>a1</table></div>', ['a1' => 240]];
        yield 'a header cell under text-align is not' => ['<div style="text-align:right"><table width=300><tr><th>a1</table></div>', ['a1' => 280]];
        yield 'tables in tables' => ['<center><table width=300><tr><td><table width=200><tr><td>a1</table></table></center>', ['a1' => 50]];
        yield 'a floating table' => ['<center><table width=200 align=left><tr><td>a1</table></center>', ['a1' => 0]];
        yield 'with a caption' => ['<center><table width=200><caption>b1</caption><tr><td>a1</table></center>', ['b1' => 190, 'a1' => 100]];
        yield 'a caption is centred whatever its align' => ['<table width=300><caption align=right>b1'.self::BLOCK.'</caption><tr><td>c1</table>', ['b1' => 140, 'a1' => 140, 'c1' => 0]];
        $wide = str_repeat('x', 24);
        $caption = static fn (string $tag, string $style = ''): string => "$tag<table style=\"$style\" width=200><caption>b1$wide</caption><tr><td>a1</table>";
        yield 'a caption wider than its table, both centred' => [$caption('<center>'), ["b1$wide" => 70, 'a1' => 70]];
        yield 'both on the right' => [$caption('<div align=right>'), ["b1$wide" => 140, 'a1' => 140]];
        yield 'both between automatic margins' => [$caption('<div>', 'margin:0 auto'), ["b1$wide" => 70, 'a1' => 70]];
        yield 'both centred from right to left' => [$caption('<center dir=rtl>'), ["b1$wide" => 70, 'a1' => 310]];
        yield 'table parts without a table' => [
            '<center><div style="display:table-caption">b1</div><div style="display:table-cell;width:200px">a1</div></center>', ['b1' => 190, 'a1' => 190],
        ];
        yield 'a float in a narrow block, beside another float' => [
            '<b style="float:left;width:340px;height:50px"></b><div align=right><div style="width:100px;text-align:left"><b style="float:left;width:20px;height:10px"></b>a1</div></div>', ['a1' => 360],
        ];
        $columns = ['left' => [0, 0, 0], 'center' => [190, 100, 190], 'middle' => [190, 100, 190], 'right' => [380, 200, 380], 'justify' => [0, 0, 0]];
        foreach ($columns as $align => [$text, $table, $block]) {
            yield "div align=$align" => ["<div align=$align>b1".self::TABLE.self::block('c1').'</div>', ['b1' => $text, 'a1' => $table, 'c1' => $block]];
            yield "p align=$align" => ["<p align=$align>b1<span style=\"display:block;width:100px\">a1</span></p>", ['b1' => $text, 'a1' => $block]];
        }
        foreach (['tbody', 'tr', 'td'] as $element) {
            $html = '<table width=400><tbody><tr><td>b1'.self::TABLE.'</table>';
            yield "$element align=right" => [str_replace('<table width=400><tbody><tr><td>', str_replace("<$element>", "<$element align=right>", '<table width=400><tbody><tr><td>'), $html), ['b1' => 380, 'a1' => 200]];
        }
        yield 'a heading aligns its text only' => ['<h1 align=right>b1<span style="display:block;width:100px">a1</span></h1>', ['b1' => 380, 'a1' => 80]];
        yield 'right to left, align=left' => ['<div dir=rtl align=left>b1'.self::TABLE.'</div>', ['b1' => 0, 'a1' => 180]];
        yield 'right to left, align=center' => ['<div dir=rtl align=center>b1'.self::TABLE.'</div>', ['b1' => 190, 'a1' => 280]];
        yield 'right to left, align=right' => ['<div dir=rtl align=right>b1'.self::TABLE.'</div>', ['b1' => 380, 'a1' => 380]];
        yield 'text-align below it ends it' => ['<div align=right><div style="text-align:left">'.self::BLOCK.'</div></div>', ['a1' => 0]];
        yield 'margins come first' => [
            '<div align=right>'.self::block('a1', 'margin-right:20px').self::block('b1', 'margin-left:auto').self::block('c1', 'margin:auto').self::block('d1', 'margin-right:auto').'</div>',
            ['a1' => 360, 'b1' => 380, 'c1' => 230, 'd1' => 80],
        ];
        yield 'a block wider than its room starts where others do' => ['<div style="width:80px" align=right>'.self::block('a1').'</div>', ['a1' => 80]];
    }

    /** @return iterable<string, array{string, string}> HTML with one rule, and its "x width×height" in 400 of width */
    public static function rules(): iterable
    {
        yield 'plain' => ['<hr>', '0 400×2'];
        yield 'width' => ['<hr width=100>', '149 102×2'];
        yield 'percentage' => ['<hr width="50%">', '99 202×2'];
        yield 'width in CSS' => ['<hr style="width:100px">', '149 102×2'];
        yield 'no margin in CSS' => ['<hr style="width:100px;margin:0">', '0 102×2'];
        yield 'left' => ['<hr width=100 align=left>', '0 102×2'];
        yield 'right' => ['<hr width=100 align=right>', '298 102×2'];
        yield 'center' => ['<hr width=100 align=center>', '149 102×2'];
        yield 'thin' => ['<hr size=1>', '0 400×1'];
        yield 'size' => ['<hr size=5>', '0 400×5'];
        yield 'no number as size' => ['<hr size=x>', '0 400×1'];
        yield 'size with a plus' => ['<hr size=+5>', '0 400×5'];
        yield 'aligned block' => ['<div align=right><hr width=100></div>', '149 102×2'];
        yield 'aligned block, no margin' => ['<div align=right><hr width=100 style="margin:0"></div>', '298 102×2'];
        yield 'center element' => ['<center><hr width=100></center>', '149 102×2'];
        yield 'right to left' => ['<div dir=rtl><hr width=100 align=left></div>', '0 102×2'];
        yield 'beside a float' => ['<b style="float:left;width:60px;height:9px"></b><hr width=100>', '179 102×2'];
    }

    #[Test]
    #[DataProvider('rules')]
    public function a_rule_stands_here(string $html, string $expected): void
    {
        $found = null;
        self::walk($this->pages($html)[0], 0.0, 0.0, 0.0, static function (Fragment $fragment, float $x) use (&$found): void {
            if ($fragment->box->style->borderTopWidth > 0) {
                $found = round($x, 2).' '.round($fragment->width, 2).'×'.round($fragment->height, 2);
            }
        });

        self::assertSame($expected, $found);
    }

    #[Test]
    public function a_rule_takes_its_colour_from_attributes(): void
    {
        $colours = [];
        foreach ($this->body('<hr><hr color=red><hr noshade><hr color=blue noshade>')->children as $rule) {
            $back = $rule->style->backgroundColor;
            $border = $rule->style->borderTopColor;
            $colours[] = $back->alpha === 0.0 ? null : [round($back->red, 1), round($back->blue, 1), $back->red === $border->red && $back->blue === $border->blue];
        }

        self::assertSame([null, [1.0, 0.0, true], [0.5, 0.5, true], [0.0, 1.0, true]], $colours);
    }

    #[Test]
    public function a_rule_is_the_colour_of_its_text(): void
    {
        $colours = [];
        foreach ($this->body('<hr><hr style="color:red"><div style="color:red"><hr></div><hr noshade color="">')->children as $child) {
            $rule = $child->children[0] ?? $child;
            $border = $rule->style->borderTopColor;
            $colours[] = [round($border->red, 1), round($border->blue, 1), $rule->style->backgroundColor->alpha];
        }

        self::assertSame([[0.5, 0.5, 0.0], [1.0, 0.0, 0.0], [0.5, 0.5, 0.0], [0.5, 0.5, 0.0]], $colours);
    }

    private static function block(string $word, string $style = ''): string
    {
        return "<div style=\"width:100px;$style\">$word</div>";
    }

    /** @param array<string, float> $expected */
    #[Test]
    #[DataProvider('documents')]
    public function words_begin_here(string $html, array $expected): void
    {
        $words = self::words($this->pages($html))[0];

        self::assertEquals($expected, array_map(static fn (string $word): float => $words[$word][0], array_combine(array_keys($expected), array_keys($expected))));
    }
}
