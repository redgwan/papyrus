<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Layout\Fragment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Rare cases of floats, where the sizes of the boxes matter as well as the places of the words. */
final class FloatShapeTest extends FloatTestCase
{
    private const string CSS = '<style>p { margin: 0 } b { font-weight: normal } ol { padding: 0 0 0 40px; margin: 0 }
        td { padding: 0 } table { border-spacing: 0 }</style>';

    /**
     * HTML, width and height of the page, and what is on each page: the words, then every box that
     * has a height, a float as F and others by the first letter of their display. "i" is how far
     * floats push the marker of a list item.
     *
     * @return iterable<string, array{string, float, float, list<string>}>
     */
    public static function documents(): iterable
    {
        yield 'a float in a cell aligned to the bottom' => [
            '<table width=100><tr><td style="vertical-align:bottom"><b style="float:left;width:20px">F1</b></td><td>c1<br>c2<br>c3</td></tr></table>',
            100,
            100,
            [
                'F1@0,20 c1@50,0 c2@50,10 c3@50,20 [b 0,0 100x30][b 0,0 100x30][t 0,0 100x30][b 0,0 100x30][t 0,0 50x30][F 0,20 20x10][t 50,0 50x30]',
            ],
        ];
        yield 'a float beside text in a cell aligned to the middle' => [
            '<table width=100><tr><td style="vertical-align:middle"><b style="float:left;width:20px">F1</b>a1</td><td>c1<br>c2<br>c3</td></tr></table>',
            100,
            100,
            [
                'a1@20,10 F1@0,10 c1@66.67,0 c2@66.67,10 c3@66.67,20 [b 0,0 100x30][b 0,0 100x30][t 0,0 100x30][b 0,0 100x30][t 0,0 66.7x30][F 0,10 20x10][t 66.7,0 33.3x30]',
            ],
        ];
        yield 'a cell with only a float begins, the next one waits' => [
            '<p>x1<br>x2</p><table width=100><tr><td><b style="float:left;width:50px">F1<br>F2<br>F3<br>F4<br>F5<br>F6</b></td><td><div style="break-inside:avoid">c1<br>c2<br>c3</div></td></tr></table>',
            100,
            40,
            [
                'x1@0,0 x2@0,10 F1@0,20 F2@0,30 [b 0,0 100x40][b 0,0 100x40][b 0,0 100x20][t 0,20 100x20][b 0,20 100x20][t 0,20 71.4x20][F 0,20 50x20][t 71.4,20 28.6x20]',
                'F3@0,0 F4@0,10 F5@0,20 F6@0,30 c1@71.43,0 c2@71.43,10 c3@71.43,20 [b 0,0 100x40][b 0,0 100x40][t 0,0 100x40][b 0,0 100x40][t 0,0 71.4x40][F 0,0 50x40][t 71.4,0 28.6x40][b 71.4,0 28.6x30]',
            ],
        ];
        yield 'a line higher than the page, in a float in a cell' => [
            '<table width=100><tr><td><b style="float:left;width:40px"><span style="line-height:30px">F1</span><br>F2</b></td></tr></table><p>b2</p>',
            100,
            15,
            [
                'F1@0,0 [b 0,0 100x30][b 0,0 100x30][t 0,0 100x30][b 0,0 100x30][t 0,0 100x30][F 0,0 40x30]',
                'F2@0,0 [b 0,0 100x15][b 0,0 100x15][t 0,0 100x10][b 0,0 100x10][t 0,0 100x10][F 0,0 40x10]',
                'b2@0,0 [b 0,0 100x10][b 0,0 100x10][b 0,0 100x10]',
            ],
        ];
        yield 'the page cuts a bottom margin, but not the bottom edge of the context' => [
            '<div style="display:flow-root;padding-bottom:10px;border-bottom:1px solid"><b style="float:left;width:20px;height:20px;margin-bottom:30px"></b>a1</div><p>b2</p>',
            100,
            40,
            [
                'a1@20,0 [b 0,0 100x40][b 0,0 100x40][b 0,0 100x40][F 0,0 20x20]',
                'b2@0,0 [b 0,0 100x10][b 0,0 100x10][b 0,0 100x10]',
            ],
        ];
        yield 'a context with only a float that does not fit moves on whole' => [
            '<p>x1<br>x2</p><div style="display:flow-root;border:1px solid"><b style="float:left;width:20px;height:20px;break-inside:avoid"></b></div><p>b2</p>',
            100,
            30,
            [
                'x1@0,0 x2@0,10 [b 0,0 100x30][b 0,0 100x30][b 0,0 100x20]',
                '[b 0,0 100x30][b 0,0 100x30][b 0,0 100x22][F 1,1 20x20]',
                'b2@0,0 [b 0,0 100x10][b 0,0 100x10][b 0,0 100x10]',
            ],
        ];
        yield 'clear on one side after floats of both sides moved' => [
            '<p>x1</p><b style="float:left;width:20px;height:30px;break-inside:avoid"></b><b style="float:right;width:20px;height:15px;break-inside:avoid"></b><p>a1</p><p style="clear:left">b2</p>',
            100,
            30,
            [
                'x1@0,0 a1@0,10 [b 0,0 100x30][b 0,0 100x30][b 0,0 100x10][b 0,10 100x10]',
                '[b 0,0 100x30][F 0,0 20x30][F 80,0 20x15]',
                'b2@0,0 [b 0,0 100x10][b 0,0 100x10][b 0,0 100x10]',
            ],
        ];
        yield 'an outer height below zero counts as zero' => [
            '<b style="float:left;width:100px;height:30px"></b><b style="float:right;width:100px;height:5px;margin-bottom:-20px"></b><p style="clear:right">b2</p>',
            100,
            100,
            [
                'b2@0,30 [b 0,0 100x40][b 0,0 100x40][F 0,0 100x30][F 0,30 100x5][b 0,30 100x10]',
            ],
        ];
        yield 'clear after a float in an empty box' => [
            '<p style="margin-bottom:10px">x1</p><div><div style="margin-top:5px"><b style="float:left;width:20px;height:20px"></b></div><div style="clear:left;margin-top:30px">b2</div></div>',
            100,
            100,
            [
                'x1@0,0 b2@0,40 [b 0,0 100x50][b 0,0 100x50][b 0,0 100x10][b 0,20 100x30][F 0,20 20x20][b 0,40 100x10]',
            ],
        ];
        yield 'a context after a float in an empty box' => [
            '<p style="margin-bottom:10px">x1</p><div><div style="margin-top:5px"><b style="float:left;width:60px;height:20px"></b></div><div style="display:flow-root;width:60px;margin-top:30px">b2</div></div>',
            100,
            100,
            [
                'x1@0,0 b2@0,40 [b 0,0 100x50][b 0,0 100x50][b 0,0 100x10][b 0,20 100x30][F 0,20 60x20][b 0,40 60x10]',
            ],
        ];
        yield 'a context after floats on both sides in an empty box' => [
            '<p style="margin-bottom:10px">x1</p><div><div><b style="float:left;width:30px;height:20px"></b><b style="float:right;width:30px;height:20px"></b></div><div style="display:flow-root;width:60px;margin-top:30px">b2</div></div>',
            100,
            100,
            [
                'x1@0,0 b2@0,40 [b 0,0 100x50][b 0,0 100x50][b 0,0 100x10][b 0,20 100x30][F 0,20 30x20][F 70,20 30x20][b 0,40 60x10]',
            ],
        ];
        yield 'a float moves on from a container with a margin' => [
            '<div style="margin-left:20px"><p>x1<br>x2</p><b style="float:left;width:30px;height:20px;break-inside:avoid">F1</b><p>a1</p></div>',
            100,
            30,
            [
                'x1@20,0 x2@20,10 a1@20,20 [b 0,0 100x30][b 0,0 100x30][b 20,0 80x30][b 20,0 80x20][b 20,20 80x10]',
                'F1@20,0 [b 0,0 100x20][F 20,0 30x20]',
            ],
        ];
        yield 'a float on the right goes on from a container with margins' => [
            '<div style="margin:0 20px"><p>x1<br>x2</p><b style="float:right;width:20px">F1<br>F2</b><p>a1</p></div>',
            100,
            30,
            [
                'x1@20,0 x2@20,10 F1@60,20 a1@20,20 [b 0,0 100x30][b 0,0 100x30][b 20,0 60x30][b 20,0 60x20][F 60,20 20x10][b 20,20 60x10]',
                'F2@60,0 [b 0,0 100x10][F 60,0 20x10]',
            ],
        ];
        yield 'a top margin higher than the page' => [
            '<b style="float:left;width:30px;margin-top:50px">F1</b><p>a1</p>',
            100,
            30,
            [
                'F1@0,0 a1@30,0 [b 0,0 100x10][b 0,0 100x10][F 0,0 30x10][b 0,0 100x10]',
            ],
        ];
        yield 'a top margin that leaves room' => [
            '<b style="float:left;width:30px;margin-top:20px">F1</b><p>a1</p>',
            100,
            30,
            [
                'F1@0,0 a1@30,0 [b 0,0 100x10][b 0,0 100x10][F 0,0 30x10][b 0,0 100x10]',
            ],
        ];
        yield 'the page cuts the margin above an empty box with clear' => [
            '<p>x1</p><b style="float:left;width:20px;height:15px;margin-bottom:40px"></b><div style="clear:both"></div>',
            100,
            30,
            [
                'x1@0,0 [b 0,0 100x30][b 0,0 100x30][b 0,0 100x10][F 0,10 20x15]',
            ],
        ];
        yield 'a float in a box without height stands below its top margin only' => [
            '<p style="margin-bottom:4px">x1</p><div style="margin:10px 0 30px"><b style="float:left;width:20px;height:20px">F1</b></div><p>b1</p>',
            100,
            90,
            [
                'x1@0,0 F1@0,20 b1@0,40 [b 0,0 100x50][b 0,0 100x50][b 0,0 100x10][F 0,20 20x20][b 0,40 100x10]',
            ],
        ];
        yield 'a clearing box at the end of a block keeps its margin inside' => [
            '<div><b style="float:left;width:20px;height:20px"></b><div style="clear:both;margin-bottom:9px"></div></div><p style="margin-top:5px">b1</p>',
            100,
            60,
            [
                'b1@0,34 [b 0,0 100x44][b 0,0 100x44][b 0,0 100x29][F 0,0 20x20][b 0,34 100x10]',
            ],
        ];
        yield 'the same in two blocks' => [
            '<div><div><b style="float:left;width:20px;height:20px"></b><div style="clear:both;margin-bottom:9px"></div></div></div><p style="margin-top:5px">b1</p>',
            100,
            60,
            [
                'b1@0,34 [b 0,0 100x44][b 0,0 100x44][b 0,0 100x29][b 0,0 100x29][F 0,0 20x20][b 0,34 100x10]',
            ],
        ];
        yield 'the same with margins of the blocks around it' => [
            '<div style="margin-bottom:7px"><div style="margin-bottom:12px"><b style="float:left;width:20px;height:20px"></b><div style="clear:both;margin-bottom:30px"></div></div></div><p>b1</p>',
            100,
            90,
            [
                'b1@0,62 [b 0,0 100x72][b 0,0 100x72][b 0,0 100x50][b 0,0 100x50][F 0,0 20x20][b 0,62 100x10]',
            ],
        ];
        yield 'the bottom margin of an empty clearing box' => [
            '<b style="float:left;width:20px;height:60px"></b><div style="clear:both;margin-bottom:20px"></div><p>b1</p>',
            100,
            200,
            [
                'b1@0,80 [b 0,0 100x90][b 0,0 100x90][F 0,0 20x60][b 0,80 100x10]',
            ],
        ];
        yield 'both margins of an empty clearing box' => [
            '<b style="float:left;width:20px;height:60px"></b><div style="clear:both;margin:20px 0"></div><p style="margin-top:30px">b1</p>',
            100,
            200,
            [
                'b1@0,70 [b 0,0 100x80][b 0,0 100x80][F 0,0 20x60][b 0,70 100x10]',
            ],
        ];
        yield 'a context keeps its width over a page without room' => [
            '<div style="display:flow-root"><b style="float:left;width:30px;height:20px"></b><b style="float:left;width:100px;height:25px;break-inside:avoid"></b><div style="display:flow-root">a1 a2 b1 b2 c1 c2 d1 d2 e1 e2</div></div>',
            100,
            30,
            [
                'a1@30,0 a2@60,0 b1@30,10 b2@60,10 c1@30,20 c2@60,20 [b 0,0 100x30][b 0,0 100x30][b 0,0 100x30][F 0,0 30x20][b 30,0 70x30]',
                '[b 0,0 100x30][b 0,0 100x30][b 0,0 100x30][F 0,0 100x25]',
                'd1@0,0 d2@30,0 e1@0,10 e2@30,10 [b 0,0 100x20][b 0,0 100x20][b 0,0 100x20][b 0,0 70x20]',
            ],
        ];
        yield 'marker: float on the other side' => [
            '<b style="float:right;width:20px;height:30px"></b><ol><li>b1</li></ol>',
            100,
            200,
            [
                'b1@40,0 [b 0,0 100x30][b 0,0 100x10][F 80,0 20x30][b 0,0 100x10][l 40,0 60x10]',
            ],
        ];
        yield 'marker: own float' => [
            '<ol><li><b style="float:left;width:20px;height:10px"></b><p>b1</p></li><li><div><b style="float:left;width:30px;height:30px"></b></div><p>b2</p></li><li>b3</li></ol>',
            100,
            200,
            [
                'b1@60,0 b2@70,10 b3@70,20 [b 0,0 100x40][b 0,0 100x30][b 0,0 100x30][l 40,0 60x10][F 40,0 20x10][b 40,0 60x10][l 40,10 60x10][F 40,10 30x30][b 40,10 60x10][l 40,20 60x10 i30]',
            ],
        ];
        yield 'marker: outer and own' => [
            '<b style="float:left;width:50px;height:30px"></b><ol><li><b style="float:left;width:20px;height:10px"></b>b1</li></ol>',
            100,
            200,
            [
                'b1@70,0 [b 0,0 100x30][b 0,0 100x10][F 0,0 50x30][b 0,0 100x10][l 40,0 60x10 i10][F 50,0 20x10]',
            ],
        ];
        yield 'marker: outer higher up' => [
            '<b style="float:left;width:50px;height:10px"></b><ol><li><p style="clear:left">b1</p></li></ol>',
            100,
            200,
            [
                'b1@40,10 [b 0,0 100x20][b 0,0 100x20][F 0,0 50x10][b 0,0 100x20][l 40,0 60x20][b 40,10 60x10]',
            ],
        ];
        yield 'marker: item without a line' => [
            '<b style="float:left;width:50px;height:30px"></b><ol><li></li></ol>',
            100,
            200,
            [
                '[b 0,0 100x30][b 0,0 100x10][F 0,0 50x30][b 0,0 100x10][l 40,0 60x10 i10]',
            ],
        ];
        yield 'marker: nested' => [
            '<ol><li><b style="float:left;width:50px;height:30px"></b><ol style="padding-left:20px"><li>b1</li></ol></li></ol>',
            150,
            200,
            [
                'b1@90,0 [b 0,0 150x30][b 0,0 150x10][b 0,0 150x10][l 40,0 110x10][F 40,0 50x30][b 40,0 110x10][l 60,0 90x10 i30]',
            ],
        ];
        yield 'marker: right to left' => [
            '<b style="float:right;width:50px;height:20px"></b><ol dir="rtl" style="padding:0 40px 0 0"><li><b style="float:right;width:20px;height:10px"></b>b1</li></ol>',
            100,
            200,
            [
                'b1@10,0 [b 0,0 100x20][b 0,0 100x10][F 50,0 50x20][b 0,0 100x10][l 0,0 60x10 i10][F 30,0 20x10]',
            ],
        ];
        yield 'marker: own float goes on to the next page' => [
            '<ol><li>a1<br>a2</li><li><b style="float:left;width:20px;height:40px"></b><p style="break-inside:avoid">b1<br>b2</p></li></ol>',
            100,
            30,
            [
                'a1@40,0 a2@40,10 [b 0,0 100x30][b 0,0 100x30][b 0,0 100x30][l 40,0 60x20][l 40,20 60x10][F 40,20 20x10]',
                'b1@60,0 b2@60,10 [b 0,0 100x30][F 40,0 20x30][b 0,0 100x20][b 0,0 100x20][l 40,0 60x20][b 40,0 60x20]',
            ],
        ];
        yield 'marker: outer float goes on to the next page' => [
            '<p>x1</p><b style="float:left;width:50px;height:50px"></b><ol><li><b style="float:left;width:10px;height:40px"></b><p style="break-inside:avoid">b1<br>b2<br>b3</p></li></ol>',
            100,
            30,
            [
                'x1@0,0 [b 0,0 100x30][b 0,0 100x30][b 0,0 100x10][F 0,10 50x20][b 0,10 100x20][l 40,10 60x20 i10][F 50,10 10x20]',
                'b1@60,0 b2@60,10 b3@50,20 [b 0,0 100x30][F 0,0 50x30][F 50,0 10x20][b 0,0 100x30][b 0,0 100x30][l 40,0 60x30 i10][b 40,0 60x30]',
            ],
        ];
        yield 'marker: outer float below the first line' => [
            '<b style="float:right;width:360px;height:10px"></b><b style="float:left;width:60px;height:10px"></b><ol style="padding-left:20px"><li>b1</li></ol>',
            400,
            200,
            [
                'b1@20,0 [b 0,0 400x20][b 0,0 400x10][F 40,0 360x10][F 0,10 60x10][b 0,0 400x10][l 20,0 380x10]',
            ],
        ];
        yield 'marker: padding above the first line' => [
            '<b style="float:left;width:50px;height:12px"></b><ol><li><p style="border-top:5px solid;padding-top:8px">b1</p></li></ol>',
            100,
            200,
            [
                'b1@40,13 [b 0,0 100x23][b 0,0 100x23][F 0,0 50x12][b 0,0 100x23][l 40,0 60x23][b 40,0 60x23]',
            ],
        ];
        yield 'marker: border above the first line' => [
            '<b style="float:left;width:50px;height:12px"></b><ol><li style="border-top:5px solid"><p style="padding-top:8px">b1</p></li></ol>',
            100,
            200,
            [
                'b1@40,13 [b 0,0 100x23][b 0,0 100x23][F 0,0 50x12][b 0,0 100x23][l 40,0 60x23][b 40,5 60x18]',
            ],
        ];
        yield 'clear the first of two sides after floats in an empty box' => [
            '<p style="margin-bottom:10px">x1</p><div><div style="margin-top:5px"><b style="float:left;width:20px;height:20px"></b><b style="float:right;width:20px;height:9px"></b></div><div style="clear:left;margin-top:30px">b2</div></div>',
            100,
            100,
            [
                'x1@0,0 b2@0,40 [b 0,0 100x50][b 0,0 100x50][b 0,0 100x10][b 0,20 100x30][F 0,20 20x20][F 80,20 20x9][b 0,40 100x10]',
            ],
        ];
        yield 'clear the other side after a float in an empty box' => [
            '<p style="margin-bottom:10px">x1</p><div><div style="margin-top:5px"><b style="float:left;width:20px;height:20px"></b></div><div style="clear:right;margin-top:30px">b2</div></div>',
            100,
            100,
            [
                'x1@0,0 b2@20,40 [b 0,0 100x60][b 0,0 100x50][b 0,0 100x10][b 0,40 100x10][F 0,40 20x20][b 0,40 100x10]',
            ],
        ];
        yield 'a float waits though it fits in the line, as one before it waits' => [
            '<p><b style="float:left;width:100px;height:15px"></b>a1 b1 <b style="float:right;width:20px">F1</b><b style="float:right;width:70px">G1</b></p>',
            100,
            20,
            [
                '[b 0,0 100x20][b 0,0 100x20][b 0,0 100x20][F 0,0 100x15]',
                'F1@80,0 G1@10,0 a1@0,10 b1@30,10 [b 0,0 100x20][F 80,0 20x10][F 10,0 70x10][b 0,0 100x20][b 0,0 100x20]',
            ],
        ];
        yield 'marker: two items, the second below the float' => [
            '<b style="float:left;width:50px;height:10px"></b><ol><li>a1</li><li>b1</li></ol>',
            100,
            200,
            [
                'a1@50,0 b1@40,10 [b 0,0 100x20][b 0,0 100x20][F 0,0 50x10][b 0,0 100x20][l 40,0 60x10 i10][l 40,10 60x10]',
            ],
        ];
        yield 'marker: items at one height, a float more before the second' => [
            '<b style="float:left;width:20px;height:30px"></b><ol><li style="height:0"><b style="float:left;width:30px;height:30px"></b></li><li style="height:0">b1</li></ol>',
            150,
            200,
            [
                'b1@70,0 [b 0,0 150x30][F 0,0 20x30][F 40,0 30x30][l 40,0 110x0 i30]',
            ],
        ];
        yield 'marker: a tall float before short ones that have ended' => [
            '<b style="float:left;width:60px;height:100px"></b><b style="float:left;width:10px;height:10px"></b><b style="float:left;width:10px;height:10px"></b><div style="height:50px"></div><ol><li>b1</li></ol>',
            150,
            200,
            [
                'b1@60,50 [b 0,0 150x100][b 0,0 150x60][F 0,0 60x100][F 60,0 10x10][F 70,0 10x10][b 0,0 150x50][b 0,50 150x10][l 40,50 110x10 i20]',
            ],
        ];
        yield 'marker: right to left, beside two floats at the right' => [
            '<div dir="rtl"><b style="float:right;width:20px;height:30px"></b><b style="float:right;width:30px;height:30px"></b><ol><li>b1</li></ol></div>',
            150,
            200,
            ['b1@80,0 [b 0,0 150x30][b 0,0 150x10][b 0,0 150x10][F 130,0 20x30][F 100,0 30x30][b 0,0 150x10][l 40,0 110x10 i50]'],
        ];
        yield 'marker: a float that does not reach the edge of the list' => [
            '<b style="float:left;width:20px;height:30px"></b><ol style="margin-left:40px;padding-left:20px"><li>b1</li></ol>',
            150,
            200,
            ['b1@60,0 [b 0,0 150x30][b 0,0 150x10][F 0,0 20x30][b 40,0 110x10][l 60,0 90x10]'],
        ];
        yield 'marker: nested, with a float before the outer list' => [
            '<b style="float:left;width:50px;height:30px"></b><ol><li><b style="float:left;width:20px;height:30px"></b><ol style="padding-left:20px"><li>b1</li></ol></li></ol>',
            150,
            200,
            [
                'b1@70,0 [b 0,0 150x30][b 0,0 150x10][F 0,0 50x30][b 0,0 150x10][l 40,0 110x10 i10][F 50,0 20x30][b 40,0 110x10][l 60,0 90x10 i10]',
            ],
        ];
    }

    /** @param list<string> $expected */
    #[Test]
    #[DataProvider('documents')]
    public function has_these_shapes(string $html, float $width, float $height, array $expected): void
    {
        $pages = $this->pages(self::CSS.$html, $width, $height);
        $found = [];
        foreach (self::words($pages) as $i => $words) {
            $text = '';
            foreach ($words as $word => [$x, $y]) {
                $text .= "$word@$x,$y ";
            }
            $found[] = trim($text.self::shape($pages[$i], 0.0, 0.0));
        }

        self::assertSame($expected, $found);
    }

    private static function shape(Fragment $fragment, float $x, float $y): string
    {
        $x += $fragment->x;
        $y += $fragment->y;
        $style = $fragment->box->style;
        $result = $fragment->height <= 0 && $fragment->lines === [] ? '' : sprintf(
            '[%s %s,%s %sx%s%s]',
            $style->placement?->float === null ? $style->display[0] : 'F',
            round($x, 1),
            round($y, 1),
            round($fragment->width, 1),
            round($fragment->height, 1),
            $fragment->intrusion === 0.0 ? '' : " i$fragment->intrusion",
        );
        foreach ([...$fragment->floats, ...$fragment->children] as $child) {
            $result .= self::shape($child, $x, $y);
        }

        return $result;
    }
}
