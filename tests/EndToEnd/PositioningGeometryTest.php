<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Papyrus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The places of the backgrounds of positioned boxes and inline-blocks, as Chromium has them. An
 * element with class="k1" has a background of its own; its place is [left, top, width, height] in
 * CSS pixels of the page area of 300 × 200px.
 */
final class PositioningGeometryTest extends TestCase
{
    private const string PAGE = '<style>@page { size: 400px 300px; margin: 50px } body { margin: 0; font-size: 10px; line-height: 20px }
        p { margin: 0 } td { padding: 0 } table { border-spacing: 0 } i { font-style: normal }
        .k1 { background: #010000 } .k2 { background: #020000 } .k3 { background: #030000 }
        .r { position: relative } .a { position: absolute } .i { display: inline-block }</style>';

    private const string CB = '<div class="r" style="width:200px;height:100px">';

    /** @return iterable<string, array{string, array<int, list<array{float|null, float|null, float|null, float|null}>>}> by page: one per class */
    public static function places(): iterable
    {
        $box = static fn (string $style, string $inside = ''): string => '<div class="a k1" style="'.$style.'">'.$inside.'</div>';
        yield 'a transformed ancestor contains' => ['<div style="transform:translate(0,0);margin-left:30px;width:100px;height:60px">'.$box('bottom:0;right:0;width:20px;height:10px').'</div>', [1 => [[110, 50, 20, 10]]]];
        yield 'and it holds a fixed box' => ['<div style="transform:translate(0,0);margin-left:30px;width:100px;height:60px"><div class="k1" style="position:fixed;bottom:0;right:0;width:20px;height:10px"></div></div>', [1 => [[110, 50, 20, 10]]]];
        yield 'an inline element contains, from its first part to its last' => [
            '<p style="width:100px"><i class="r" style="border-left:3px solid"><i class="i" style="width:80px;height:5px"></i> <i class="i" style="width:40px;height:5px"></i><span class="a k1" style="left:0;bottom:0;right:0;height:4px"></span></i></p>',
            [1 => [[3, null, 37, 4]]],
        ];
        yield 'shrink to fit, as far as there is room' => [self::CB.'<div class="a k1" style="left:120px"><i class="i" style="width:60px">a</i> <i class="i" style="width:60px">b</i></div></div>', [1 => [[120, 0, 80, 40]]]];
        yield 'shrink to fit, no wider than the content' => [self::CB.'<div class="a k1" style="right:0"><i class="i" style="width:60px">a</i></div></div>', [1 => [[140, 0, 60, 20]]]];
        yield 'a picture keeps its ratio' => [self::CB.'<img class="a k1" style="right:0;bottom:0;height:40px" src="'.self::PICTURE.'"></div>', [1 => [[160, 60, 40, 40]]]];
        yield 'too wide, from the left' => [self::CB.$box('left:10px;right:10px;width:300px;height:10px;margin:auto').'</div>', [1 => [[10, 0, 300, 10]]]];
        yield 'too wide, from the right when the containing block reads so' => [
            '<div class="r" style="direction:rtl;width:200px;height:100px;margin-left:80px">'.$box('left:10px;right:10px;width:250px;height:10px').'</div>',
            [1 => [[20, 0, 250, 10]]],
        ];
        yield 'static position from right to left' => ['<div class="r" style="direction:rtl;width:200px"><span class="a k1" style="width:20px;height:10px"></span>cccc</div>', [1 => [[180, 0, 20, 10]]]];
        yield 'static position of a block after text from right to left' => ['<div class="r" style="direction:rtl;width:200px">cccc'.$box('width:20px;height:10px').'</div>', [1 => [[180, 20, 20, 10]]]];
        yield 'static position after the indent of an empty block' => [
            '<div class="r" style="text-indent:30px;width:200px;height:20px"><span class="a k1" style="width:20px;height:10px"></span></div>', [1 => [[30, 0, 20, 10]]],
        ];
        yield 'a table with a percentage of the containing block as its least width' => [
            '<div class="r" style="width:200px;padding-left:20px"><table class="a k1" style="min-width:100%"><tr><td>a</td></tr></table></div>', [1 => [[20, 0, 220, 20]]],
        ];
        yield 'the background of a shifted row moves with it' => ['<table style="width:100px"><tr class="r k1" style="left:10px;top:30px"><td>a</td></tr></table>', [1 => [[10, 30, 100, 20]]]];
        yield 'top and bottom fill each page of a block that goes on' => [
            '<div class="r">'.$box('top:10px;bottom:10px;right:0;width:20px').str_repeat('<p>a</p>', 15).'</div>',
            [1 => [[280, 10, 20, 190]], 2 => [[280, 0, 20, 90]]],
        ];
        yield 'a block with a height in pixels needs no waiting' => [
            '<div class="r" style="height:300px">'.$box('bottom:280px;width:20px;height:10px').str_repeat('<p>a</p>', 15).'</div>', [1 => [[0, 10, 20, 10]]],
        ];
        yield 'a top on a finished page starts the last one' => [
            '<div class="r">'.str_repeat('<p>a</p>', 12).$box('bottom:0;width:20px;height:100px').'</div>', [2 => [[0, 0, 20, 100]]],
        ];
        yield 'a fixed box is not split' => ['<div class="k1" style="position:fixed;top:190px;width:20px;height:50px"></div><p>a</p>', [1 => [[0, 190, 20, 50]]]];
        yield 'a fixed box without top or bottom stands at the top before its own page' => [
            str_repeat('<p>a</p>', 14).'<div class="k1" style="position:fixed;width:20px;height:10px"></div>', [1 => [[0, 0, 20, 10]], 2 => [[0, 80, 20, 10]]],
        ];
        yield 'cells that are not aligned to it give an inline-table the bottom of its first row as baseline' => [
            '<div><i class="i k2" style="width:10px;height:30px"></i><table class="k1" style="display:inline-table"><tr><td style="padding-bottom:10px">a</td></tr></table></div>',
            [1 => [[10, 10, null, 30], [0, 0, 10, 30]]],
        ];
        // The baseline of the text beside them is where an inline-block with only a margin edge stands.
        $empty = '<i class="i k2" style="width:10px;height:10px"></i>';
        $two = '<i class="i k1" style="width:30px">a<br>b</i>';
        yield 'the baseline of an inline-block is that of its last line' => ['<p>'.$two.$empty.'</p>', [1 => [[0, 0, 30, 40], [30, 23.5, 10, 10]]]];
        yield 'with overflow, its bottom edge' => ['<p><i class="i k1" style="width:30px;overflow:hidden">a<br>b</i>'.$empty.'</p>', [1 => [[0, 0, 30, 40], [30, 30, 10, 10]]]];
        $tall = '<i class="i" style="width:5px;height:60px"></i>';
        $aligned = static fn (string $align): string => '<p>'.$tall.'<i class="i k1" style="width:10px;height:10px;vertical-align:'.$align.'"></i></p>';
        yield 'vertical-align top' => [$aligned('top'), [1 => [[5, 0, 10, 10]]]];
        yield 'vertical-align bottom' => [$aligned('bottom'), [1 => [[5, 56, 10, 10]]]];
        // The baseline is 60px down, and the middle of the box a quarter of the font size above it.
        yield 'vertical-align middle' => [str_replace('height:10px;vertical', 'height:30px;vertical', $aligned('middle')), [1 => [[5, 42.5, 10, 30]]]];
        yield 'a box placed from the bottom waits for the last page of its block' => [
            '<div class="r">'.$box('bottom:0;width:20px;height:10px').str_repeat('<p>a</p>', 15).'</div>', [2 => [[0, 90, 20, 10]]],
        ];
        yield 'a percentage width of a picture is one of the containing block' => [
            self::CB.'<img class="a k1" style="right:0;width:25%" src="'.self::PICTURE.'"></div>', [1 => [[150, 0, 50, 50]]],
        ];
    }

    private const string PICTURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /** @param array<int, list<array{float|null, float|null, float|null, float|null}>> $expected null where it depends on the font */
    #[Test]
    #[DataProvider('places')]
    public function backgrounds_stand_where_chromium_puts_them(string $html, array $expected): void
    {
        $pages = self::rectangles($html);
        foreach ($expected as $page => $boxes) {
            foreach ($boxes as $i => $box) {
                $found = $pages[$page - 1][$i + 1][0] ?? null;
                self::assertNotNull($found, 'k'.($i + 1)." is not on page $page");
                foreach ($box as $side => $value) {
                    if ($value !== null) {
                        self::assertEqualsWithDelta($value, $found[$side], 0.6, 'k'.($i + 1).", page $page, value $side");
                    }
                }
            }
        }
    }

    #[Test]
    public function in_latin_text_from_right_to_left_a_static_position_follows_the_word_before_it(): void
    {
        $boxes = self::rectangles('<div class="r" style="direction:rtl;width:200px"><i class="k2">aaaa</i> <span class="a k1" style="width:20px;height:10px"></span> <i>b</i></div>')[0];

        // Its left edge stands a space after the first word; from the right edge it would lie over it.
        self::assertGreaterThan($boxes[2][0][0] + $boxes[2][0][2], $boxes[1][0][0]);
    }

    #[Test]
    public function vertical_align_text_top_and_text_bottom_follow_the_text(): void
    {
        $tops = [];
        foreach (['text-top', 'text-bottom'] as $align) {
            $tops[] = self::rectangles('<p style="font-size:20px;line-height:60px">x<i class="i k1" style="width:10px;height:10px;vertical-align:'.$align.'"></i></p>')[0][1][0][1];
        }

        // The text of 20px is about 27px high and stands in the middle of the line.
        self::assertEqualsWithDelta(16.0, $tops[0], 2.0);
        self::assertEqualsWithDelta(34.0, $tops[1], 2.0);
    }

    /** @return iterable<string, array{string, int}> what is painted last where all three overlap */
    public static function orders(): iterable
    {
        $under = static fn (string $style): string => '<div class="r k1" style="width:50px;height:50px;'.$style.'"><div class="a k2" style="z-index:-1;top:0;width:20px;height:20px"></div></div>';
        yield 'a negative one lies over the background of its stacking context' => [$under('z-index:0'), 2];
        yield 'a fixed box is a stacking context' => [str_replace('class="r k1" style="', 'class="k1" style="position:fixed;', $under('')), 2];
        yield 'so is a transformed box' => [$under('transform:translate(0,0)'), 2];
        yield 'another positioned box is not' => [$under(''), 1];
    }

    #[Test]
    #[DataProvider('orders')]
    public function stacking_contexts_keep_negative_boxes_inside(string $html, int $last): void
    {
        $classes = array_keys(self::rectangles($html)[0]);

        self::assertSame($last, $classes[count($classes) - 1]);
    }

    #[Test]
    public function z_index_does_not_carry_the_body_over_a_header(): void
    {
        $html = '<style>@page { @top-left { content: element(head) } } .h { position: running(head) }</style>'
            .'<div class="h"><div class="k2" style="width:20px;height:20px"></div></div>'
            .'<div class="r k1" style="z-index:9;margin-top:-50px;width:50px;height:50px"></div>';

        self::assertSame([1, 2], array_keys(self::rectangles($html)[0]));
    }

    /** @return list<array<int, list<array{float, float, float, float}>>> by page and class, classes in the order of painting */
    private static function rectangles(string $html): array
    {
        $result = Papyrus::html('<!DOCTYPE html>'.self::PAGE.$html)->render();
        $pages = [];
        foreach (PdfInspector::contents($result->bytes()) as ['content' => $content]) {
            preg_match_all('/^(0\.00\d+) 0 0 rg\n(-?[\d.]+) (-?[\d.]+) (-?[\d.]+) (-?[\d.]+) re$/m', $content, $matches, PREG_SET_ORDER);
            $boxes = [];
            foreach ($matches as [, $red, $x, $y, $width, $height]) {
                $class = (int) round((float) $red * 255);
                unset($boxes[$class]);
                $boxes[$class][] = [(float) $x / 0.75 - 50, (300 * 0.75 - (float) $y - (float) $height) / 0.75 - 50, (float) $width / 0.75, (float) $height / 0.75];
            }
            $pages[] = $boxes;
        }

        return $pages;
    }
}
