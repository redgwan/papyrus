<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Html;

use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class FloatBoxTest extends HtmlTestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function trees(): iterable
    {
        $float = '<i style="float:left">f</i>';
        yield 'in text' => ["<p>a $float b</p>", "block[block['a ' float[block['f']] ' b']]"];
        yield 'between blocks' => ["<p>a</p>$float $float<p>b</p>", "block[block['a'] block[float[block['f']] ' ' float[block['f']]] block['b']]"];
        yield 'alone in a block' => ["<div>$float</div>", "block[block[float[block['f']]]]"];
        yield 'in an inline element, which is not split' => ["<b>a<i style='float:left'><p>f</p></i>b</b>", "block[inline['a' float[block[block['f']]] 'b']]"];
        yield 'beside a block in an inline element' => ["<b>$float<p>p</p></b>", "block[block[inline[float[block['f']]]] block['p']]"];
        yield 'a table' => ['<table style="float:left"><tr><td>f</table>', "block[float[block[block[block[block['f']]]]]]"];
        yield 'a cell with float is a block in a cell' => ['<table><tr><td>a<td style="float:left">f</table>', "block[block[block[block[block['a'] block[float[block['f']]]]]]]"];
        yield 'a line break does not float' => ['<p>a<br style="float:left">b</p>', "block[block['a' br 'b']]"];
        yield 'an element that is not supported' => ['<p>a<iframe id="x" style="float:left"></iframe>b</p>', "block[block['a' inline 'b']]"];
    }

    #[Test]
    #[DataProvider('trees')]
    public function a_float_stands_in_the_text(string $html, string $expected): void
    {
        self::assertSame($expected, self::tree($this->body($html)));
    }

    #[Test]
    public function an_image_is_a_float_with_its_margins_outside(): void
    {
        $body = $this->body('<p>'.self::image('align="right" style="margin: 5px; width: 50%"').'text</p>');
        $float = self::all($body)[3];

        self::assertSame("block[block[float[block[image]] 'text']]", self::tree($body));
        self::assertTrue($float->notes?->isReplaced);
        self::assertSame(5.0, $float->style->marginLeft?->px);
        self::assertSame(50.0, $float->children[0]->style->width?->percent);
        self::assertNull($float->children[0]->style->placement);
    }

    #[Test]
    public function old_attributes_float_tables_and_keep_text_away_from_images(): void
    {
        $body = $this->body('<style>#d { margin-left: 1px }</style><table id="a" align="left"><tr><td>f</table><table id="b" align="center"><tr><td>c</table>'
            .self::image('id="c" align="right" hspace="7" vspace="0"').self::image('id="d" hspace="7" vspace="x"'));
        $margins = [];
        foreach (self::all($body) as $box) {
            if ($box->style->display === 'table') {
                $margins[] = [$box->style->marginLeft?->px, $box->style->marginRight?->px];
            } elseif ($box->notes?->isReplaced || $box->kind === BoxKind::Image) {
                $margins[] = array_map(static fn (string $side): ?float => $box->style->{"margin$side"}?->px, ['Top', 'Right', 'Bottom', 'Left']);
            }
        }

        self::assertSame("block[block[float[block[block[block[block['f']]]]]] block[block[block[block['c']]]] block[float[block[image]] image]]", self::tree($body));
        self::assertSame([
            [0.0, 0.0], [null, null], // the tables
            [0.0, 7.0, 0.0, 7.0], [0.0, 0.0, 0.0, 0.0], // the float and the image in it
            [0.0, 7.0, 0.0, 1.0],
        ], $margins);
    }

    #[Test]
    public function generated_content_floats_too(): void
    {
        $body = $this->body('<style>p::before { content: "1"; float: left }</style><p>a</p>');

        self::assertSame("block[block[float[block['1']] 'a']]", self::tree($body));
    }

    #[Test]
    public function a_float_in_a_link_leads_where_the_link_does(): void
    {
        $body = $this->body('<a href="https://example.com"><b><i style="float:left">f</i>a</b></a>');
        $float = array_find(self::all($body), static fn (Box $box): bool => $box->kind === BoxKind::Float);

        self::assertSame('https://example.com', $float?->children[0]->link);
    }

    #[Test]
    public function boxes_are_marked_up_to_their_formatting_context(): void
    {
        $body = $this->body('<div id=a><div id=b><p id=c>x<i style="float:left"><b id=d>f</b></i></p></div><p id=e>y</p><p id=f style="clear:both">z</div>
            <div id=g style="overflow:hidden"><p id=h><i style="float:left">f</i></p><p id=i style="clear:left">z</div>');
        $marked = [];
        foreach (self::all($body) as $box) {
            if ($box->id !== null && $box->notes !== null) {
                $marked[$box->id] = ($box->notes->floats ? 'floats ' : '').($box->notes->clears ? 'clears' : '');
            }
        }

        self::assertSame(['a' => 'floats clears', 'b' => 'floats ', 'c' => 'floats ', 'f' => 'clears', 'g' => 'floats ', 'h' => 'floats ', 'i' => 'clears'], $marked);
        self::assertTrue($body->notes?->floats);
        self::assertFalse($this->body('<div style="overflow:hidden"><i style="float:left">f</i></div>')->notes->floats ?? false);
    }

    #[Test]
    public function a_percentage_height_is_of_the_block_around_the_float(): void
    {
        $body = $this->body('<div style="height:200px"><p>x</p><div style="float:left;height:100%">f</div><p>y</p></div>');
        $float = array_find(self::all($body), static fn (Box $box): bool => $box->kind === BoxKind::Float);

        self::assertSame(200.0, $float?->children[0]->style->height?->px);
    }
}
