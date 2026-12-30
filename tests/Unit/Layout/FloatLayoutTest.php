<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Layout\BlockLayout;
use Papyrus\Layout\BreakToken;
use Papyrus\Layout\Constraints;
use Papyrus\Layout\Fragment;
use Papyrus\Layout\LineBuilder;
use Papyrus\Layout\TableBreakToken;
use Papyrus\Layout\TableModels;
use Papyrus\Limits;
use Papyrus\Paged\LineCache;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Where words and floats stand. Letters are 10 by 10 pixels. A page is written as
 * "y: word x, word x | y: word x # x,y width×height & ...", with the floats after the "#".
 */
final class FloatLayoutTest extends FloatTestCase
{
    private const string CSS = '<style>h1 { font-size: 10px; margin: 0; font-weight: normal; break-after: avoid } i, u { font-style: normal } b { font-weight: normal } ul { margin: 0 }</style>';

    /** @return iterable<string, array{string, float, string}> HTML, width, the page; Chromium gives the same places */
    public static function onOnePage(): iterable
    {
        yield 'beside and below a left float' => [
            '<p><i style="float:left;width:40px;height:15px"></i>a1 b2 c3 d4 e5 f6 g7 h8</p>',
            100,
            '0: a1 40, b2 70 | 10: c3 40, d4 70 | 20: e5 0, f6 30, g7 60 | 30: h8 0 # 0,0 40×15',
        ];
        yield 'the same on the right' => [
            '<p><i style="float:right;width:40px;height:15px"></i>a1 b2 c3 d4 e5 f6 g7 h8</p>',
            100,
            '0: a1 0, b2 30 | 10: c3 0, d4 30 | 20: e5 0, f6 30, g7 60 | 30: h8 0 # 60,0 40×15',
        ];
        yield 'floats on both sides' => [
            '<p><i style="float:left;width:20px;height:20px"></i><i style="float:right;width:30px;height:10px"></i>a1 b2 c3 d4 e5 f6 g7 h8</p>',
            100,
            '0: a1 20, b2 50 | 10: c3 20, d4 50, e5 80 | 20: f6 0, g7 30, h8 60 # 0,0 20×20 & 70,0 30×10',
        ];
        yield 'a second row of floats' => [
            '<b style="float:left;width:40px;height:10px"></b><b style="float:left;width:40px;height:20px"></b><b style="float:left;width:40px;height:10px"></b><p>a1 b2 c3 d4 e5 f6 g7 h8</p>',
            100,
            '0: a1 80 | 10: b2 80 | 20: c3 40, d4 70 | 30: e5 0, f6 30, g7 60 | 40: h8 0 # 0,0 40×10 & 40,0 40×20 & 0,20 40×10',
        ];
        yield 'a shorter float after a taller one' => [
            '<b style="float:left;width:20px;height:40px"></b><b style="float:left;width:30px;height:10px"></b><p>a1 b2 c3 d4 e5 f6 g7 h8</p>',
            100,
            '0: a1 50, b2 80 | 10: c3 20, d4 50, e5 80 | 20: f6 20, g7 50, h8 80 # 0,0 20×40 & 20,0 30×10',
        ];
        yield 'too wide for its container' => [
            '<p>a1 <i style="float:left;width:130px;height:10px"></i>b2 c3 d4 e5</p>',
            100,
            '0: a1 0, b2 30, c3 60 | 20: d4 0, e5 30 # 0,10 130×10',
        ];
        yield 'in a line that has room' => [
            '<p>a1 b2 <i style="float:left;width:20px;height:15px"></i>c3 d4 e5 f6</p>',
            100,
            '0: a1 20, b2 50, c3 80 | 10: d4 20, e5 50, f6 80 # 0,0 20×15',
        ];
        yield 'in a line without room' => [
            '<p>a1 b2 c3 <i style="float:left;width:20px;height:15px"></i>d4 e5 f6 g7</p>',
            100,
            '0: a1 20, b2 50, c3 80 | 10: d4 20, e5 50, f6 80 | 20: g7 0 # 0,0 20×15',
        ];
        yield 'inside a word' => [
            '<p>a1 bb<i style="float:left;width:20px;height:15px"></i>22 c3 d4 e5</p>',
            100,
            '0: a1 20, bb 50, 22 70 | 10: c3 20, d4 50, e5 80 # 0,0 20×15',
        ];
        yield 'a long word beside a float' => [
            '<p><i style="float:left;width:40px;height:15px"></i>abcdefgh i9</p>',
            100,
            '15: abcdefgh 0 | 25: i9 0 # 0,0 40×15',
        ];
        yield 'a long word that may break' => [
            '<p style="overflow-wrap:break-word"><i style="float:left;width:40px;height:15px"></i>abcdefghijklmn o1</p>',
            100,
            '0: abcdef 40 | 10: ghijkl 40 | 20: mn 0, o1 30 # 0,0 40×15',
        ];
        yield 'a tall line that reaches a wider float' => [
            '<b style="float:left;width:20px;height:10px"></b><b style="float:left;clear:left;width:50px;height:20px"></b><p>a1 b2 <u style="line-height:20px">c3</u> d4 e5</p>',
            100,
            '0: a1 50, b2 80 | 10: c3 50, d4 80 | 30: e5 0 # 0,0 20×10 & 0,10 50×20',
        ];
        yield 'centred lines' => [
            '<p style="text-align:center"><i style="float:left;width:20px;height:10px"></i>a1 b2 c3 d4</p>',
            100,
            '0: a1 20, b2 50, c3 80 | 10: d4 40 # 0,0 20×10',
        ];
        yield 'justified lines' => [
            '<p style="text-align:justify"><i style="float:left;width:25px;height:10px"></i>a1 b2 c3 d4 e5</p>',
            100,
            '0: a1 25, b2 80 | 10: c3 0, d4 30, e5 60 # 0,0 25×10',
        ];
        yield 'text-indent' => [
            '<p style="text-indent:10px"><i style="float:left;width:20px;height:15px"></i>a1 b2 c3 d4 e5 f6</p>',
            100,
            '0: a1 30, b2 60 | 10: c3 20, d4 50, e5 80 | 20: f6 0 # 0,0 20×15',
        ];
        yield 'as wide as its text' => [
            '<div style="float:left">a1 b2</div><div style="float:right">c3<br>dd44</div>e5',
            150,
            '0: a1 0, b2 30, e5 50, c3 110 | 10: dd44 110 # 0,0 50×10 & 110,0 40×20',
        ];
        yield 'as wide as there is room' => [
            '<div style="float:left">a1 b2 c3 d4 e5</div>f6',
            100,
            '0: a1 0, b2 30, c3 60 | 10: d4 0, e5 30 | 20: f6 0 # 0,0 100×20',
        ];
        yield 'a float in a float' => [
            '<div style="float:left"><div style="float:right">a1</div>b2 c3</div>d4 e5 f6',
            120,
            '0: b2 0, c3 30, a1 50, d4 70, e5 100 | 10: f6 0 # 0,0 70×10 & 50,0 20×10',
        ];
        yield 'two columns with a negative margin' => [
            '<div style="float:left;width:100%;margin-right:-30px"><p style="margin-right:30px">a1 b2 c3 d4</p></div><div style="float:right;width:30px">e5 f6</div><p style="clear:both">g7</p>',
            100,
            '0: a1 0, b2 30, e5 70 | 10: c3 0, d4 30, f6 70 | 20: g7 0 # 0,0 100×20 & 70,0 30×20',
        ];
        yield 'a negative top margin' => [
            '<p>a1</p><p><i style="float:left;margin-top:-5px;width:30px;height:20px"></i>b2 c3 d4 e5</p>',
            100,
            '0: a1 0 | 10: b2 30, c3 60 | 20: d4 30, e5 60 # 0,5 30×20',
        ];
        yield 'between margins that collapse' => [
            '<p style="margin-bottom:10px">a1</p><i style="float:left;width:30px;height:10px"></i><p style="margin-top:20px">b2 c3</p>',
            100,
            '0: a1 0 | 30: b2 0, c3 30 # 0,20 30×10',
        ];
        yield 'clear, with a margin smaller than the float' => [
            '<b style="float:left;width:30px;height:30px"></b><p>a1</p><p style="clear:left;margin-top:5px">b2</p>',
            100,
            '0: a1 30 | 30: b2 0 # 0,0 30×30',
        ];
        yield 'clear, with a margin larger than the float' => [
            '<b style="float:left;width:30px;height:30px"></b><p>a1</p><p style="clear:left;margin-top:50px">b2</p>',
            100,
            '0: a1 30 | 60: b2 0 # 0,0 30×30',
        ];
        yield 'clear on one side only' => [
            '<b style="float:left;width:30px;height:30px"></b><b style="float:right;width:20px;height:15px"></b><p style="clear:right">b2 c3</p>',
            100,
            '15: b2 30, c3 60 # 0,0 30×30 & 80,0 20×15',
        ];
        yield 'a cleared first child' => [
            '<b style="float:left;width:30px;height:20px"></b><div style="margin-top:10px"><p style="clear:left;margin-top:15px">a1</p></div>',
            100,
            '30: a1 0 # 0,10 30×20',
        ];
        yield 'a line break that clears' => [
            '<p><i style="float:left;width:30px;height:25px"></i>a1<br style="clear:left">b2</p>',
            100,
            '0: a1 30 | 25: b2 0 # 0,0 30×25',
        ];
        yield 'a line break that clears at the end' => [
            '<p><i style="float:left;width:30px;height:25px"></i>a1<br clear=all></p>b2',
            100,
            '0: a1 30 | 25: b2 0 # 0,0 30×25',
        ];
        yield 'clearfix with an empty box' => [
            '<div><b style="float:left;width:30px;height:25px"></b><div style="clear:both"></div></div>a1',
            100,
            '25: a1 0 # 0,0 30×25',
        ];
        yield 'clearfix with ::after' => [
            '<style>.c::after{content:"";display:table;clear:both}</style><div class=c><b style="float:left;width:30px;height:25px"></b></div>a1',
            100,
            '25: a1 0 # 0,0 30×25',
        ];
        yield 'clearfix with overflow: hidden' => [
            '<div style="overflow:hidden"><b style="float:left;width:30px;height:25px"></b></div>a1',
            100,
            '25: a1 0 # 0,0 30×25',
        ];
        yield 'without clearfix' => [
            '<div><b style="float:left;width:30px;height:25px"></b></div>a1',
            100,
            '0: a1 30 # 0,0 30×25',
        ];
        yield 'a table beside a float' => [
            '<b style="float:left;width:30px;height:25px"></b><table><tr><td>a1<td>b2</table>c3',
            100,
            '0: a1 30, b2 50 | 10: c3 30 # 0,0 30×25',
        ];
        yield 'a table below a float' => [
            '<b style="float:left;width:70px;height:25px"></b><table style="width:40px"><tr><td>a1<td>b2</table>c3',
            100,
            '25: a1 0, b2 20 | 35: c3 0 # 0,0 70×25',
        ];
        yield 'a context beside a float' => [
            '<b style="float:left;width:30px;height:15px"></b><div style="display:flow-root">a1 b2 c3 d4</div>',
            100,
            '0: a1 30, b2 60 | 10: c3 30, d4 60 # 0,0 30×15',
        ];
        yield 'a context below a float' => [
            '<b style="float:left;width:30px;height:15px"></b><div style="display:flow-root;width:80px">a1 b2 c3 d4</div>',
            100,
            '15: a1 0, b2 30, c3 60 | 25: d4 0 # 0,0 30×15',
        ];
        yield 'a context with a margin smaller than the float' => [
            '<b style="float:left;width:30px;height:15px"></b><div style="display:flow-root;margin-left:20px">a1 b2 c3 d4</div>',
            100,
            '0: a1 30, b2 60 | 10: c3 30, d4 60 # 0,0 30×15',
        ];
        yield 'a negative bottom margin' => [
            '<b style="float:left;width:30px;height:25px;margin-bottom:-10px"></b>a1 b2 c3 d4 e5 f6',
            100,
            '0: a1 30, b2 60 | 10: c3 30, d4 60 | 20: e5 0, f6 30 # 0,0 30×25',
        ];
        yield 'negative side margins' => [
            '<div style="padding:0 20px"><b style="float:left;width:30px;height:10px;margin-left:-20px"></b><b style="float:right;width:30px;height:10px;margin-right:-20px"></b>a1 b2 c3 d4</div>',
            120,
            '0: a1 30, b2 60 | 10: c3 20, d4 50 # 0,0 30×10 & 90,0 30×10',
        ];
        yield 'in a list' => [
            '<ul style="padding-left:20px"><li><b style="float:left;width:20px;height:15px"></b>a1 b2 c3 d4<li>e5</ul>',
            100,
            '0: a1 40, b2 70 | 10: c3 40, d4 70 | 20: e5 20 # 20,0 20×15',
        ];
        yield 'a float that clears' => [
            '<b style="float:left;width:20px;height:15px"></b><b style="float:right;clear:left;width:20px;height:15px"></b>a1 b2 c3 d4 e5 f6 g7 h8',
            100,
            '0: a1 20, b2 50, c3 80 | 10: d4 20, e5 50 | 20: f6 0, g7 30, h8 60 # 0,0 20×15 & 80,15 20×15',
        ];
        yield 'nested blocks with margins' => [
            '<div style="margin:10px"><div style="margin:20px 0 0 10px"><b style="float:right;width:20px;height:15px"></b>a1 b2 c3 d4</div></div>',
            100,
            '20: a1 20, b2 50 | 30: c3 20, d4 50 # 70,20 20×15',
        ];
        yield 'a rule beside a float' => [
            '<b style="float:left;width:50px;height:30px"></b>a1<hr style="margin:5px 0;border:1px solid">b2',
            100,
            '0: a1 50 | 22: b2 50 # 0,0 50×30',
        ];
    }

    #[Test]
    #[DataProvider('onOnePage')]
    public function places(string $html, float $width, string $expected): void
    {
        self::assertSame([$expected], self::shown($this->pages(self::CSS.$html, $width, 10000)));
    }

    /** @return iterable<string, array{string, float, float, list<string>}> HTML, width and height of the page, the pages */
    public static function acrossPages(): iterable
    {
        yield 'text in a float goes on (30)' => [
            '<p><b style="float:left;width:30px">F1<br>F2<br>F3<br>F4<br>F5</b>a1 b2 c3 d4 e5 f6 g7 h8 i9 j0 k1 l2 m3 n4 o5</p>',
            100,
            30,
            [
                '0: F1 0, a1 30, b2 60 | 10: F2 0, c3 30, d4 60 | 20: F3 0, e5 30, f6 60 # 0,0 30×30',
                '0: F4 0, g7 30, h8 60 | 10: F5 0, i9 30, j0 60 | 20: k1 0, l2 30, m3 60 # 0,0 30×20',
                '0: n4 0, o5 30 # ',
            ],
        ];
        yield 'text in a float goes on (20)' => [
            '<p><b style="float:left;width:30px">F1<br>F2<br>F3<br>F4<br>F5</b>a1 b2 c3 d4 e5 f6 g7 h8 i9 j0 k1 l2 m3 n4 o5</p>',
            100,
            20,
            [
                '0: F1 0, a1 30, b2 60 | 10: F2 0, c3 30, d4 60 # 0,0 30×20',
                '0: F3 0, e5 30, f6 60 | 10: F4 0, g7 30, h8 60 # 0,0 30×20',
                '0: F5 0, i9 30, j0 60 | 10: k1 0, l2 30, m3 60 # 0,0 30×10',
                '0: n4 0, o5 30 # ',
            ],
        ];
        yield 'a float with orphans (30)' => [
            '<p>a1</p><b style="float:left;width:30px;orphans:2;widows:2">F1<br>F2<br>F3<br>F4<br>F5</b><p>b2 c3 d4 e5 f6 g7 h8 i9</p>',
            100,
            30,
            [
                '0: a1 0 | 10: F1 0, b2 30, c3 60 | 20: F2 0, d4 30, e5 60 # 0,10 30×20',
                '0: F3 0, f6 30, g7 60 | 10: F4 0, h8 30, i9 60 | 20: F5 0 # 0,0 30×30',
            ],
        ];
        yield 'a float with orphans (40)' => [
            '<p>a1</p><b style="float:left;width:30px;orphans:2;widows:2">F1<br>F2<br>F3<br>F4<br>F5</b><p>b2 c3 d4 e5 f6 g7 h8 i9</p>',
            100,
            40,
            [
                '0: a1 0 | 10: F1 0, b2 30, c3 60 | 20: F2 0, d4 30, e5 60 | 30: F3 0, f6 30, g7 60 # 0,10 30×30',
                '0: F4 0, h8 30, i9 60 | 10: F5 0 # 0,0 30×20',
            ],
        ];
        yield 'a float that moves while text goes on (40)' => [
            '<p>a1 b2 c3 d4</p><b style="float:left;break-inside:avoid;width:30px;height:25px"></b><p>e5 f6 g7 h8 i9 j0 k1 l2 m3 n4</p>',
            100,
            40,
            [
                '0: a1 0, b2 30, c3 60 | 10: d4 0 | 20: e5 0, f6 30, g7 60 | 30: h8 0, i9 30, j0 60 # ',
                '0: k1 30, l2 60 | 10: m3 30, n4 60 # 0,0 30×25',
            ],
        ];
        yield 'a float that moves while text goes on (60)' => [
            '<p>a1 b2 c3 d4</p><b style="float:left;break-inside:avoid;width:30px;height:25px"></b><p>e5 f6 g7 h8 i9 j0 k1 l2 m3 n4</p>',
            100,
            60,
            [
                '0: a1 0, b2 30, c3 60 | 10: d4 0 | 20: e5 30, f6 60 | 30: g7 30, h8 60 | 40: i9 30, j0 60 | 50: k1 0, l2 30, m3 60 # 0,20 30×25',
                '0: n4 0 # ',
            ],
        ];
        yield 'a later, smaller float waits' => [
            '<p>a1</p><b style="float:left;break-inside:avoid;width:30px;height:35px"></b><b style="float:right;width:20px;height:5px"></b><p>b2 c3 d4 e5 f6 g7 h8 i9 j0</p>',
            100,
            40,
            [
                '0: a1 0 | 10: b2 0, c3 30, d4 60 | 20: e5 0, f6 30, g7 60 | 30: h8 0, i9 30, j0 60 # ',
                ' # 0,0 30×35 & 80,0 20×5',
            ],
        ];
        yield 'two columns of different length (30)' => [
            '<b style="float:left;width:50%">A1<br>A2<br>A3<br>A4<br>A5<br>A6</b><b style="float:left;width:50%">B1<br>B2<br>B3<br>B4</b><p style="clear:both">end</p>',
            100,
            30,
            [
                '0: A1 0, B1 50 | 10: A2 0, B2 50 | 20: A3 0, B3 50 # 0,0 50×30 & 50,0 50×30',
                '0: A4 0, B4 50 | 10: A5 0 | 20: A6 0 # 0,0 50×30 & 50,0 50×10',
                '0: end 0 # ',
            ],
        ];
        yield 'two columns of different length (50)' => [
            '<b style="float:left;width:50%">A1<br>A2<br>A3<br>A4<br>A5<br>A6</b><b style="float:left;width:50%">B1<br>B2<br>B3<br>B4</b><p style="clear:both">end</p>',
            100,
            50,
            [
                '0: A1 0, B1 50 | 10: A2 0, B2 50 | 20: A3 0, B3 50 | 30: A4 0, B4 50 | 40: A5 0 # 0,0 50×50 & 50,0 50×40',
                '0: A6 0 | 10: end 0 # 0,0 50×10',
            ],
        ];
        yield 'clear after a float that moved' => [
            '<p>a1</p><b style="float:left;break-inside:avoid;width:30px;height:25px"></b><p>b2</p><p style="clear:left">c3</p>',
            100,
            30,
            [
                '0: a1 0 | 10: b2 0 # ',
                ' # 0,0 30×25',
                '0: c3 0 # ',
            ],
        ];
        yield 'a line break that clears a float that moved' => [
            '<p>a1<br>a2 <b style="float:left;break-inside:avoid;width:30px;height:25px"></b><br>b2<br clear=all>c3</p>',
            100,
            30,
            [
                '0: a1 0 | 10: a2 0 | 20: b2 0 # ',
                ' # 0,0 30×25',
                '0: c3 0 # ',
            ],
        ];
        yield 'the same at the end of the text' => [
            '<p>a1<br>a2 <b style="float:left;break-inside:avoid;width:30px;height:25px"></b><br>b2<br clear=all></p>c3',
            100,
            30,
            [
                '0: a1 0 | 10: a2 0 | 20: b2 0 # ',
                ' # 0,0 30×25',
                '0: c3 0 # ',
            ],
        ];
        yield 'taller than a page' => [
            '<p>a1</p><b style="float:left;width:30px;height:70px"></b><p>b2 c3 d4 e5 f6 g7 h8 i9 j0 k1 l2 m3 n4 o5 p6 q7 r8 s9</p>',
            100,
            30,
            [
                '0: a1 0 | 10: b2 30, c3 60 | 20: d4 30, e5 60 # 0,10 30×20',
                '0: f6 30, g7 60 | 10: h8 30, i9 60 | 20: j0 30, k1 60 # 0,0 30×30',
                '0: l2 30, m3 60 | 10: n4 30, o5 60 | 20: p6 0, q7 30, r8 60 # 0,0 30×20',
                '0: s9 0 # ',
            ],
        ];
        yield 'taller than a page, with "avoid"' => [
            '<p>a1</p><b style="float:left;width:30px;break-inside:avoid">F1<br>F2<br>F3<br>F4<br>F5</b><p>b2 c3 d4 e5 f6 g7 h8 i9</p>',
            100,
            30,
            [
                '0: a1 0 | 10: b2 0, c3 30, d4 60 | 20: e5 0, f6 30, g7 60 # ',
                '0: F1 0, h8 30, i9 60 | 10: F2 0 | 20: F3 0 # 0,0 30×30',
                '0: F4 0 | 10: F5 0 # 0,0 30×20',
            ],
        ];
        yield 'a document that ends in a float' => [
            '<p>a1</p><b style="float:left;width:30px">F1<br>F2<br>F3<br>F4<br>F5</b>',
            100,
            30,
            [
                '0: a1 0 | 10: F1 0 | 20: F2 0 # 0,10 30×20',
                '0: F3 0 | 10: F4 0 | 20: F5 0 # 0,0 30×30',
            ],
        ];
        yield 'a forced break beside a float' => [
            '<b style="float:left;width:30px;height:45px"></b><p>a1</p><p style="break-before:page">b2</p><p>c3 d4 e5 f6 g7</p>',
            100,
            30,
            [
                '0: a1 30 # 0,0 30×30',
                '0: b2 30 | 10: c3 30, d4 60 | 20: e5 0, f6 30, g7 60 # 0,0 30×15',
            ],
        ];
        yield 'a forced break in a float' => [
            '<b style="float:left;width:30px"><div>F1</div><div style="break-before:page">F2</div></b><p>a1 b2 c3 d4 e5 f6 g7 h8</p>',
            100,
            30,
            [
                '0: F1 0, a1 30, b2 60 | 10: c3 30, d4 60 | 20: e5 30, f6 60 # 0,0 30×30',
                '0: F2 0, g7 30, h8 60 # 0,0 30×10',
            ],
        ];
        yield 'a line given back for widows with its float' => [
            '<p style="widows:3">a1 b2 c3 d4 e5 f6 <b style="float:left;width:30px;height:10px"></b>g7 h8 i9 j0 k1 l2</p>',
            100,
            30,
            [
                '0: a1 0, b2 30, c3 60 | 10: d4 0, e5 30, f6 60 # 0,20 30×10',
                '0: g7 0, h8 30, i9 60 | 10: j0 0, k1 30, l2 60 # ',
            ],
        ];
        yield 'orphans that move with their float' => [
            '<p>a1</p><p style="orphans:3"><b style="float:left;width:30px;height:10px"></b>b2 c3 d4 e5 f6 g7 h8</p>',
            100,
            30,
            [
                '0: a1 0 # ',
                '0: b2 30, c3 60 | 10: d4 0, e5 30, f6 60 | 20: g7 0, h8 30 # 0,0 30×10',
            ],
        ];
        yield 'a block with "avoid" around a float' => [
            '<p>a1</p><div style="break-inside:avoid"><b style="float:left;width:30px;height:25px"></b>b2</div>',
            100,
            30,
            [
                '0: a1 0 # ',
                '0: b2 30 # 0,0 30×25',
            ],
        ];
        yield 'a heading stays with text that begins with a float' => [
            '<p>a1</p><h1>h</h1><p><b style="float:left;width:30px;height:15px"></b>b2 c3 d4 e5</p>',
            100,
            30,
            [
                '0: a1 0 | 10: h 0 | 20: b2 30, c3 60 # 0,20 30×10',
                '0: d4 30, e5 60 # 0,0 30×5',
            ],
        ];
        yield 'a heading stays with a float between blocks' => [
            '<p>a1</p><h1>h</h1><b style="float:left;width:30px;height:15px"></b><p>b2 c3 d4 e5</p>',
            100,
            20,
            [
                '0: a1 0 # ',
                '0: h 0 | 10: b2 30, c3 60 # 0,10 30×10',
                '0: d4 30, e5 60 # 0,0 30×5',
            ],
        ];
        yield 'a float at the top of each page' => [
            '<p><b style="float:left;width:30px;height:15px"></b>a1 b2 c3 d4 e5 <b style="float:left;width:30px;height:15px"></b>f6 g7 h8 i9 j0 <b style="float:left;width:30px;height:15px"></b>k1 l2 m3 n4 o5</p>',
            100,
            20,
            [
                '0: a1 30, b2 60 | 10: c3 30, d4 60 # 0,0 30×15',
                '0: e5 30, f6 60 | 10: g7 30, h8 60 # 0,0 30×15',
                '0: i9 30, j0 60 | 10: k1 30, l2 60 # 0,0 30×15',
                '0: m3 0, n4 30, o5 60 # ',
            ],
        ];
        yield 'text that goes on after a page filled by a float' => [
            '<p>a1 b2 <b style="float:left;width:100px;height:55px"></b>c3 d4 e5 f6</p>',
            100,
            20,
            [
                '0: a1 0, b2 30, c3 60 # 0,10 100×10',
                ' # 0,0 100×20',
                ' # 0,0 100×20',
                '5: d4 0, e5 30, f6 60 # 0,0 100×5',
            ],
        ];
        yield 'a nested block that goes on after it' => [
            '<div><div>a1 b2 <b style="float:left;width:100px;height:55px"></b>c3 d4</div><p>e5</p></div>',
            100,
            20,
            [
                '0: a1 0, b2 30, c3 60 # 0,10 100×10',
                ' # 0,0 100×20',
                ' # 0,0 100×20',
                '5: d4 0 # 0,0 100×5',
                '0: e5 0 # ',
            ],
        ];
        yield 'a table that goes on after it' => [
            '<b style="float:left;width:100px;height:45px"></b><table><tr><td>a1<br>b2<br>c3</table>',
            100,
            20,
            [
                ' # 0,0 100×20',
                ' # 0,0 100×20',
                '5: a1 0 # 0,0 100×5',
                '0: b2 0 | 10: c3 0 # ',
            ],
        ];
        yield 'a float in a cell that is split (20)' => [
            '<table><tr><td><b style="float:left;width:20px;height:25px"></b>a1<br>b2<br>c3<br>d4<td>e5<br>f6<br>g7<br>h8</table>',
            100,
            20,
            [
                '0: a1 20, e5 40 | 10: b2 20, f6 40 # 0,0 20×20',
                '0: c3 20, g7 40 | 10: d4 0, h8 40 # 0,0 20×5',
            ],
        ];
        yield 'a float in a cell that is split (30)' => [
            '<table><tr><td><b style="float:left;width:20px;height:25px"></b>a1<br>b2<br>c3<br>d4<td>e5<br>f6<br>g7<br>h8</table>',
            100,
            30,
            [
                '0: a1 20, e5 40 | 10: b2 20, f6 40 | 20: c3 20, g7 40 # 0,0 20×25',
                '0: d4 0, h8 40 # ',
            ],
        ];
        yield 'a float in a header that repeats' => [
            '<table><thead><tr><th><b style="float:left;width:20px;height:10px"></b>hh</thead><tr><td>a1<tr><td>b2<tr><td>c3</table>',
            100,
            20,
            [
                '0: hh 20 | 10: a1 0 # 0,0 20×10',
                '0: b2 0 | 10: c3 0 # ',
            ],
        ];
        yield 'first in a cell below a header that leaves too little room (15)' => [
            '<table><thead><tr><th>h1</thead><tr><td><b style="float:left;width:20px">F1<br>F2</b>a1<br>b2</table>',
            100,
            15,
            [
                '0: h1 0 # ',
                '0: F1 0, a1 20 # 0,0 20×15',
                '0: F2 0, b2 20 # 0,0 20×10',
            ],
        ];
        yield 'first in a cell below a header that leaves too little room (20)' => [
            '<table><thead><tr><th>h1</thead><tr><td><b style="float:left;width:20px">F1<br>F2</b>a1<br>b2</table>',
            100,
            20,
            [
                '0: h1 0 | 10: F1 0, a1 20 # 0,10 20×10',
                '0: F2 0, b2 20 # 0,0 20×10',
            ],
        ];
        yield 'first in a cell below a header that leaves too little room (25)' => [
            '<table><thead><tr><th>h1</thead><tr><td><b style="float:left;width:20px">F1<br>F2</b>a1<br>b2</table>',
            100,
            25,
            [
                '0: h1 0 | 10: F1 0, a1 20 # 0,10 20×15',
                '0: F2 0, b2 20 # 0,0 20×10',
            ],
        ];
        yield 'the same after text and with "avoid", then cleared (20)' => [
            '<p>x0</p><table><thead><tr><th>h1</thead><tr><td><div style="break-inside:avoid"><b style="float:left;width:20px">F1<br>F2</b>a1<br>b2</div><p style="clear:both">c3</p></table>',
            100,
            20,
            [
                '0: x0 0 | 10: h1 0 # ',
                '0: F1 0, a1 20 | 10: F2 0, b2 20 # 0,0 20×20',
                '0: c3 0 # ',
            ],
        ];
        yield 'the same after text and with "avoid", then cleared (30)' => [
            '<p>x0</p><table><thead><tr><th>h1</thead><tr><td><div style="break-inside:avoid"><b style="float:left;width:20px">F1<br>F2</b>a1<br>b2</div><p style="clear:both">c3</p></table>',
            100,
            30,
            [
                '0: x0 0 | 10: h1 0 # ',
                '0: F1 0, a1 20 | 10: F2 0, b2 20 | 20: c3 0 # 0,0 20×20',
            ],
        ];
        yield 'an image box higher than every page (20)' => [
            '<b style="float:left;width:20px;height:55px"></b><p>a1 b2 c3 d4 e5 f6</p>',
            50,
            20,
            [
                '0: a1 20 | 10: b2 20 # 0,0 20×20',
                '0: c3 20 | 10: d4 20 # 0,0 20×20',
                '0: e5 20 | 10: f6 20 # 0,0 20×15',
            ],
        ];
        yield 'an image box higher than every page (30)' => [
            '<b style="float:left;width:20px;height:55px"></b><p>a1 b2 c3 d4 e5 f6</p>',
            50,
            30,
            [
                '0: a1 20 | 10: b2 20 | 20: c3 20 # 0,0 20×30',
                '0: d4 20 | 10: e5 20 | 20: f6 20 # 0,0 20×25',
            ],
        ];
        yield 'the image box after text, in "avoid", then cleared (20)' => [
            '<p>x0</p><div style="break-inside:avoid"><b style="float:left;width:20px;height:55px"></b>a1 b2 c3 d4</div><p style="clear:both">e5</p>',
            50,
            20,
            [
                '0: x0 0 # ',
                '0: a1 20 | 10: b2 20 # 0,0 20×20',
                '0: c3 20 | 10: d4 20 # 0,0 20×20',
                ' # 0,0 20×15',
                '0: e5 0 # ',
            ],
        ];
        yield 'the image box after text, in "avoid", then cleared (30)' => [
            '<p>x0</p><div style="break-inside:avoid"><b style="float:left;width:20px;height:55px"></b>a1 b2 c3 d4</div><p style="clear:both">e5</p>',
            50,
            30,
            [
                '0: x0 0 # ',
                '0: a1 20 | 10: b2 20 | 20: c3 20 # 0,0 20×30',
                '0: d4 20 # 0,0 20×25',
                '0: e5 0 # ',
            ],
        ];
        yield 'a float in a float (20)' => [
            '<b style="float:left;width:50px"><b style="float:left;width:20px">G1<br>G2<br>G3</b>F1 F2 F3 F4</b><p>a1 b2 c3 d4 e5 f6</p>',
            100,
            20,
            [
                '0: G1 0, F1 20, a1 50, b2 80 | 10: G2 0, F2 20, c3 50, d4 80 # 0,0 50×20 & 0,0 20×20',
                '0: G3 0, F3 20, e5 50, f6 80 | 10: F4 0 # 0,0 50×20 & 0,0 20×10',
            ],
        ];
        yield 'a float in a float (30)' => [
            '<b style="float:left;width:50px"><b style="float:left;width:20px">G1<br>G2<br>G3</b>F1 F2 F3 F4</b><p>a1 b2 c3 d4 e5 f6</p>',
            100,
            30,
            [
                '0: G1 0, F1 20, a1 50, b2 80 | 10: G2 0, F2 20, c3 50, d4 80 | 20: G3 0, F3 20, e5 50, f6 80 # 0,0 50×30 & 0,0 20×30',
                '0: F4 0 # 0,0 50×10',
            ],
        ];
        yield 'the float in a float after text, in "avoid", then cleared (20)' => [
            '<p>x0</p><div style="break-inside:avoid"><b style="float:left;width:50px"><b style="float:left;width:20px">G1<br>G2<br>G3</b>F1 F2 F3 F4</b>a1 b2 c3 d4</div><p style="clear:both">e5</p>',
            100,
            20,
            [
                '0: x0 0 # ',
                '0: G1 0, F1 20, a1 50, b2 80 | 10: G2 0, F2 20, c3 50, d4 80 # 0,0 50×20 & 0,0 20×20',
                '0: G3 0, F3 20 | 10: F4 0 # 0,0 50×20 & 0,0 20×10',
                '0: e5 0 # ',
            ],
        ];
        yield 'the float in a float after text, in "avoid", then cleared (30)' => [
            '<p>x0</p><div style="break-inside:avoid"><b style="float:left;width:50px"><b style="float:left;width:20px">G1<br>G2<br>G3</b>F1 F2 F3 F4</b>a1 b2 c3 d4</div><p style="clear:both">e5</p>',
            100,
            30,
            [
                '0: x0 0 # ',
                '0: G1 0, F1 20, a1 50, b2 80 | 10: G2 0, F2 20, c3 50, d4 80 | 20: G3 0, F3 20 # 0,0 50×30 & 0,0 20×30',
                '0: F4 0 | 10: e5 0 # 0,0 50×10',
            ],
        ];
        yield 'a negative top margin at a page top (30)' => [
            '<p>a1 b2 c3 d4 e5 f6</p><b style="float:left;width:20px;height:20px;margin-top:-15px"></b><p>g7 h8 i9 j0</p>',
            50,
            30,
            [
                '0: a1 0, b2 30 | 10: c3 0, d4 30 | 20: e5 0, f6 30 # 0,15 20×15',
                '0: g7 20 | 10: h8 0, i9 30 | 20: j0 0 # 0,0 20×5',
            ],
        ];
        yield 'a negative top margin at a page top (40)' => [
            '<p>a1 b2 c3 d4 e5 f6</p><b style="float:left;width:20px;height:20px;margin-top:-15px"></b><p>g7 h8 i9 j0</p>',
            50,
            40,
            [
                '0: a1 0, b2 30 | 10: c3 0, d4 30 | 20: e5 0, f6 30 | 30: g7 20 # 0,15 20×20',
                '0: h8 0, i9 30 | 10: j0 0 # ',
            ],
        ];
        yield 'a negative bottom margin (30)' => [
            '<b style="float:left;width:20px;height:40px;margin-bottom:-15px"></b><p>a1 b2 c3 d4 e5 f6</p>',
            50,
            30,
            [
                '0: a1 20 | 10: b2 20 | 20: c3 20 # 0,0 20×30',
                '0: d4 0, e5 30 | 10: f6 0 # 0,0 20×10',
            ],
        ];
        yield 'a negative bottom margin (40)' => [
            '<b style="float:left;width:20px;height:40px;margin-bottom:-15px"></b><p>a1 b2 c3 d4 e5 f6</p>',
            50,
            40,
            [
                '0: a1 20 | 10: b2 20 | 20: c3 20 | 30: d4 0, e5 30 # 0,0 20×40',
                '0: f6 0 # ',
            ],
        ];
        yield 'negative side margins (20)' => [
            '<p>a1 b2</p><b style="float:left;width:30px;height:20px;margin-left:-10px;margin-right:-5px"></b><p>c3 d4 e5 f6</p>',
            50,
            20,
            [
                '0: a1 0, b2 30 | 10: c3 15 # -10,10 30×10',
                '0: d4 15 | 10: e5 0, f6 30 # -10,0 30×10',
            ],
        ];
        yield 'negative side margins (30)' => [
            '<p>a1 b2</p><b style="float:left;width:30px;height:20px;margin-left:-10px;margin-right:-5px"></b><p>c3 d4 e5 f6</p>',
            50,
            30,
            [
                '0: a1 0, b2 30 | 10: c3 15 | 20: d4 15 # -10,10 30×20',
                '0: e5 0, f6 30 # ',
            ],
        ];
        yield 'a bottom margin across the page end (30)' => [
            '<b style="float:left;width:20px;height:25px;margin-bottom:20px"></b><p>a1 b2 c3 d4 e5 f6</p><p style="clear:left">g7</p>',
            50,
            30,
            [
                '0: a1 20 | 10: b2 20 | 20: c3 20 # 0,0 20×25',
                '0: d4 0, e5 30 | 10: f6 0 | 20: g7 0 # ',
            ],
        ];
        yield 'a bottom margin across the page end (40)' => [
            '<b style="float:left;width:20px;height:25px;margin-bottom:20px"></b><p>a1 b2 c3 d4 e5 f6</p><p style="clear:left">g7</p>',
            50,
            40,
            [
                '0: a1 20 | 10: b2 20 | 20: c3 20 | 30: d4 20 # 0,0 20×25',
                '0: e5 0, f6 30 | 10: g7 0 # ',
            ],
        ];
        yield 'nested blocks with floats left open (20)' => [
            '<div style="border-top:5px solid"><div style="padding-bottom:5px">a1 <b style="float:left;width:20px;height:35px"></b>b2</div></div><p>c3 d4 e5 f6</p>',
            50,
            20,
            [
                '5: a1 20 # 0,5 20×15',
                '0: b2 20 # 0,0 20×20',
                '0: c3 0, d4 30 | 10: e5 0, f6 30 # ',
            ],
        ];
        yield 'nested blocks with floats left open (30)' => [
            '<div style="border-top:5px solid"><div style="padding-bottom:5px">a1 <b style="float:left;width:20px;height:35px"></b>b2</div></div><p>c3 d4 e5 f6</p>',
            50,
            30,
            [
                '5: a1 20 | 15: b2 20 # 0,5 20×25',
                '0: c3 20 | 10: d4 0, e5 30 | 20: f6 0 # 0,0 20×10',
            ],
        ];
        yield 'break-after: avoid before a float (20)' => [
            '<p>a1</p><p style="break-after:avoid">b2</p><p><b style="float:left;width:20px;height:20px"></b>c3 d4</p>',
            50,
            20,
            [
                '0: a1 0 # ',
                '0: b2 0 | 10: c3 20 # 0,10 20×10',
                '0: d4 20 # 0,0 20×10',
            ],
        ];
        yield 'break-after: avoid before a float (30)' => [
            '<p>a1</p><p style="break-after:avoid">b2</p><p><b style="float:left;width:20px;height:20px"></b>c3 d4</p>',
            50,
            30,
            [
                '0: a1 0 | 10: b2 0 | 20: c3 20 # 0,20 20×10',
                '0: d4 20 # 0,0 20×10',
            ],
        ];
        yield 'a height in per cent beside a float (20)' => [
            '<div style="height:40px"><b style="float:left;width:20px;height:75%"></b><p style="height:50%">a1</p><p>b2</p></div><p>c3</p>',
            50,
            20,
            [
                '0: a1 20 # 0,0 20×20',
                '0: b2 20 # 0,0 20×10',
                '0: c3 0 # ',
            ],
        ];
        yield 'a height in per cent beside a float (30)' => [
            '<div style="height:40px"><b style="float:left;width:20px;height:75%"></b><p style="height:50%">a1</p><p>b2</p></div><p>c3</p>',
            50,
            30,
            [
                '0: a1 20 | 20: b2 20 # 0,0 20×30',
                '10: c3 0 # ',
            ],
        ];
        yield 'the empty end of a set height, a float before it (20)' => [
            '<div style="height:45px"><b style="float:left;width:20px;height:15px"></b>a1</div><p>b2</p>',
            50,
            20,
            [
                '0: a1 20 # 0,0 20×15',
                ' # ',
                '5: b2 0 # ',
            ],
        ];
        yield 'the empty end of a set height, a float before it (30)' => [
            '<div style="height:45px"><b style="float:left;width:20px;height:15px"></b>a1</div><p>b2</p>',
            50,
            30,
            [
                '0: a1 20 # 0,0 20×15',
                '15: b2 0 # ',
            ],
        ];
        yield 'a float that sticks out of it (20)' => [
            '<div style="height:15px"><b style="float:left;width:20px;height:35px"></b>a1</div><p>b2 c3</p>',
            50,
            20,
            [
                '0: a1 20 # 0,0 20×20',
                '0: b2 20 | 10: c3 20 # 0,0 20×15',
            ],
        ];
        yield 'a float that sticks out of it (30)' => [
            '<div style="height:15px"><b style="float:left;width:20px;height:35px"></b>a1</div><p>b2 c3</p>',
            50,
            30,
            [
                '0: a1 20 | 15: b2 20 # 0,0 20×30',
                '0: c3 20 # 0,0 20×5',
            ],
        ];
        yield 'a tall float in "avoid" boxes in "avoid" boxes' => [
            '<div style="break-inside:avoid"><div style="break-inside:avoid"><div style="break-inside:avoid"><div style="break-inside:avoid"><p>a1</p><b style="float:left;width:20px;height:50px"></b><p>b2 c3 d4</p></div></div></div></div><p>e5</p>',
            50,
            30,
            [
                '0: a1 0 | 10: b2 20 | 20: c3 20 # 0,10 20×20',
                '0: d4 20 | 10: e5 20 # 0,0 20×30',
            ],
        ];
        yield 'a heading below the end of a float, without its text' => [
            '<b style="float:left;width:100px;height:45px"></b><h1>h1</h1><p>a1</p>',
            100,
            30,
            [
                ' # 0,0 100×30',
                ' # 0,0 100×15',
                '0: h1 0 | 10: a1 0 # ',
            ],
        ];
        yield 'a float met on a page that another fills' => [
            '<b style="float:left;width:100px;height:55px"></b><p><b style="float:left;">F1</b>a1</p>',
            100,
            20,
            [
                ' # 0,0 100×20',
                ' # 0,0 100×20',
                ' # 0,0 100×15',
                '0: F1 0, a1 20 # 0,0 20×10',
            ],
        ];
        yield 'the same in boxes with "avoid"' => [
            '<b style="float:left;width:100px;height:55px"></b><div style="break-inside:avoid"><p>x1<b style="float:left;">F1</b></p>a1</div>',
            100,
            20,
            [
                ' # 0,0 100×20',
                ' # 0,0 100×20',
                ' # 0,0 100×15',
                '0: F1 0, x1 20 | 10: a1 0 # 0,0 20×10',
            ],
        ];
        yield 'a heading in a cell below the end of a float' => [
            '<table width=100><tr><td><b style="float:left;width:100px;height:45px"></b><h1>h1</h1><p>a1</p></table>',
            100,
            30,
            [
                ' # 0,0 100×30',
                ' # 0,0 100×15',
                '0: h1 0 | 10: a1 0 # ',
            ],
        ];
        yield 'a float in a cell met on a page that another fills' => [
            '<table width=100><tr><td>a1 b2 <b style="float:left;width:100px;height:55px"></b>c3 <b style="float:left;">F1</b>d4</table>',
            100,
            20,
            [
                '0: a1 0, b2 30, c3 60 # 0,10 100×10',
                ' # 0,0 100×20',
                ' # 0,0 100×20',
                '5: F1 0, d4 20 # 0,0 100×5 & 0,5 20×10',
            ],
        ];
        yield 'a float met in a box for which another leaves no room' => [
            '<div style="float:right;width:30px">F1<br>F2<br>F3<br>F4</div><div style="overflow:hidden"><div style="float:left;width:50px">G1<br>G2<br>G3<br>G4</div><div style="break-inside:avoid"><div style="float:left;width:50px">H1<br>H2<br>H3<br>H4</div></div></div>',
            200,
            30,
            [
                '0: G1 0, F1 170 | 10: G2 0, F2 170 | 20: G3 0, F3 170 # 170,0 30×30 & 0,0 50×30',
                '0: G4 0, F4 170 # 170,0 30×10 & 0,0 50×10',
                '0: H1 0 | 10: H2 0 | 20: H3 0 # 0,0 50×30',
                '0: H4 0 # 0,0 50×10',
            ],
        ];
        yield 'higher than a page with "avoid", beside another at the page top' => [
            '<b style="float:left;width:20px;height:10px"></b><b style="float:left;width:30px;break-inside:avoid">F1<br>F2<br>F3</b><p>a1 b2 c3 d4</p>',
            100,
            20,
            [
                '0: F1 20, a1 50, b2 80 | 10: F2 20, c3 50, d4 80 # 0,0 20×10 & 20,0 30×20',
                '0: F3 0 # 0,0 30×10',
            ],
        ];
        yield 'a float that begins a paragraph fills the page, and text follows it (30)' => [
            '<p>x1<br>x2</p><p><b style="float:left;width:100px">F1<br>F2<br>F3<br>F4</b>a1<br>a2</p>',
            100,
            30,
            [
                '0: x1 0 | 10: x2 0 | 20: F1 0 # 0,20 100×10',
                '0: F2 0 | 10: F3 0 | 20: F4 0 # 0,0 100×30',
                '0: a1 0 | 10: a2 0 # ',
            ],
        ];
        yield 'a float that begins a paragraph fills the page, and text follows it (40)' => [
            '<p>x1<br>x2</p><p><b style="float:left;width:100px">F1<br>F2<br>F3<br>F4</b>a1<br>a2</p>',
            100,
            40,
            [
                '0: x1 0 | 10: x2 0 | 20: F1 0 | 30: F2 0 # 0,20 100×20',
                '0: F3 0 | 10: F4 0 | 20: a1 0 | 30: a2 0 # 0,0 100×20',
            ],
        ];
        yield 'the same in the middle of a paragraph (30)' => [
            '<p>x1<br>x2<br><b style="float:left;width:100px">F1<br>F2<br>F3<br>F4</b>a1<br>a2</p>',
            100,
            30,
            [
                '0: x1 0 | 10: x2 0 | 20: F1 0 # 0,20 100×10',
                '0: F2 0 | 10: F3 0 | 20: F4 0 # 0,0 100×30',
                '0: a1 0 | 10: a2 0 # ',
            ],
        ];
        yield 'the same in the middle of a paragraph (40)' => [
            '<p>x1<br>x2<br><b style="float:left;width:100px">F1<br>F2<br>F3<br>F4</b>a1<br>a2</p>',
            100,
            40,
            [
                '0: x1 0 | 10: x2 0 | 20: F1 0 | 30: F2 0 # 0,20 100×20',
                '0: F3 0 | 10: F4 0 | 20: a1 0 | 30: a2 0 # 0,0 100×20',
            ],
        ];
        yield 'the same after a heading' => [
            '<p>x1<br>x2</p><h1>h1</h1><p><b style="float:left;width:100px">F1<br>F2</b>a1<br>a2</p>',
            100,
            40,
            [
                '0: x1 0 | 10: x2 0 | 20: h1 0 | 30: F1 0 # 0,30 100×10',
                '0: F2 0 | 10: a1 0 | 20: a2 0 # 0,0 100×10',
            ],
        ];
        yield 'the same with "avoid"' => [
            '<p>x1<br>x2</p><p style="break-inside:avoid"><b style="float:left;width:100px">F1<br>F2</b>a1</p>',
            100,
            30,
            [
                '0: x1 0 | 10: x2 0 # ',
                '0: F1 0 | 10: F2 0 | 20: a1 0 # 0,0 100×20',
            ],
        ];
        yield 'a box with "avoid" beside a float at the page top' => [
            '<b style="float:right;width:50px">F1</b><div><div style="break-inside:avoid"><p>l1<br>l2<br>l3<br>l4<br>l5<br>l6<br></p></div></div>',
            100,
            40,
            [
                '0: l1 0, F1 50 | 10: l2 0 | 20: l3 0 | 30: l4 0 # 50,0 50×10',
                '0: l5 0 | 10: l6 0 # ',
            ],
        ];
        yield 'a paragraph with "avoid" beside a float at the page top' => [
            '<b style="float:right;width:50px">F1</b><p style="break-inside:avoid">l1<br>l2<br>l3<br>l4<br>l5<br>l6<br></p>',
            100,
            40,
            [
                '0: l1 0, F1 50 | 10: l2 0 | 20: l3 0 | 30: l4 0 # 50,0 50×10',
                '0: l5 0 | 10: l6 0 # ',
            ],
        ];
        yield 'more orphans than the page has lines, beside a float at its top' => [
            '<b style="float:right;width:50px">F1</b><p style="orphans:9">l1<br>l2<br>l3<br>l4<br>l5<br>l6<br></p>',
            100,
            40,
            [
                '0: l1 0, F1 50 | 10: l2 0 | 20: l3 0 | 30: l4 0 # 50,0 50×10',
                '0: l5 0 | 10: l6 0 # ',
            ],
        ];
        yield 'clear while floats of both sides wait' => [
            '<p>x1</p><b style="float:left;break-inside:avoid;width:30px;height:15px"></b><b style="float:left;break-inside:avoid;width:100px;height:15px"></b><b style="float:right;width:30px;height:10px"></b><p>a1</p><p style="clear:right">b2</p>',
            100,
            20,
            [
                '0: x1 0 | 10: a1 0 # ',
                ' # 0,0 30×15',
                ' # 0,0 100×15 & 70,15 30×5',
                '5: b2 0 # 70,0 30×5',
            ],
        ];
        yield 'effects go with a float' => [
            '<div style="opacity:0.5"><p>a1</p><b style="float:left;width:20px;height:15px">F1</b></div><p>b2 c3</p>',
            50,
            20,
            [
                '0: a1 0 | 10: F1 0, b2 20 # 0,10 20×10',
                '0: c3 20 # 0,0 20×5',
            ],
        ];
    }

    /** @param list<string> $expected */
    #[Test]
    #[DataProvider('acrossPages')]
    public function goesOn(string $html, float $width, float $height, array $expected): void
    {
        self::assertSame($expected, self::shown($this->pages(self::CSS.$html, $width, $height)));
    }

    /**
     * Blocks that have begun hand the token of what is inside them back as it is when a float from
     * the page before leaves them no room, and so do cells.
     */
    #[Test]
    #[DataProvider('unchangedTokens')]
    public function tokensPassUnchangedOverAPageThatAFloatFills(string $html): void
    {
        $root = $this->build(self::STYLE.self::CSS.$html);
        $cache = new LineCache(new LineBuilder(new FakeFonts));
        $models = new TableModels($cache, new Limits, $this->warnings);
        $token = null;
        $lines = [];
        $words = [];
        for ($page = 0; $page < 4; $page++) {
            $cache->nextPage();
            $fragment = (new BlockLayout($cache, models: $models))->layoutRoot($root, new Constraints(100, 20, true), $token);
            $words[] = array_keys(self::words([$fragment])[0]);
            $token = $fragment->breakToken;
            $lines[] = self::paragraph($token);
        }

        self::assertSame([['a1', 'b2', 'c3'], [], [], ['d4', 'e5', 'f6']], $words);
        self::assertNotNull($lines[0]);
        self::assertSame($lines[0], $lines[1]);
        self::assertSame($lines[0], $lines[2]);
    }

    /** @return iterable<string, array{string}> */
    public static function unchangedTokens(): iterable
    {
        $text = 'a1 b2 <b style="float:left;width:100px;height:55px"></b>c3 d4 e5 f6 g7';
        yield 'a paragraph' => ["<p>$text</p>"];
        yield 'nested blocks' => ["<div><div style=\"margin:0\"><p>$text</p></div><p>x</p></div>"];
        yield 'with "avoid"' => ["<div style=\"break-inside:avoid\"><div style=\"break-inside:avoid\"><p>$text</p></div></div>"];
        yield 'a cell' => ["<table width=100><tr><td><div><p>$text</p></div></table>"];
        yield 'a list' => ["<ul style=\"padding:0;list-style:none\"><li><div>$text</div></ul>"];
    }

    /** The token of the paragraph that is under way. */
    private static function paragraph(?BreakToken $token): ?BreakToken
    {
        for (; $token !== null; $token = $token->inner) {
            if ($token->resume?->position !== null) {
                return $token;
            }
            if ($token instanceof TableBreakToken) {
                return self::paragraph($token->open[0]->token);
            }
        }

        return null;
    }

    /**
     * @param  list<Fragment>  $pages
     * @return list<string>
     */
    private static function shown(array $pages): array
    {
        $floats = self::floats($pages);

        return array_map(static function (array $words, int $page) use ($floats): string {
            $rows = [];
            foreach ($words as $word => [$x, $y]) {
                $rows[(string) round($y, 1)][(int) round($x)] = $word.' '.round($x);
            }
            ksort($rows);
            foreach ($rows as $y => $row) {
                ksort($row);
                $rows[$y] = "$y: ".implode(', ', $row);
            }

            return implode(' | ', $rows).' # '.implode(' & ', $floats[$page]);
        }, self::words($pages), array_keys($pages));
    }
}
