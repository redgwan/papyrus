<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Html;

use Papyrus\Asset\AssetLoader;
use Papyrus\Html\BoxBuilder;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Limits;
use Papyrus\PapyrusException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class BoxBuilderTest extends HtmlTestCase
{
    #[Test]
    public function the_root_holds_only_the_body(): void
    {
        $root = $this->build('<title>t</title><style>p{}</style><!-- c --><p>a<!-- c --><script>x()</script><template><p>no</p></template></p>');

        self::assertSame("block[block[block['a']]]", self::tree($root));
    }

    #[Test]
    public function display_none_drops_the_subtree(): void
    {
        $body = $this->body('<style>.x{display:none}</style><div class="x"><p>no</p></div><p hidden>no</p><p>yes</p><dialog>no</dialog>');

        self::assertSame("block[block['yes']]", self::tree($body));
    }

    #[Test]
    public function noscript_is_shown_unless_css_hides_it(): void
    {
        self::assertSame("block[inline['ns']]", self::tree($this->body('<body><noscript>ns</noscript>')));
        self::assertSame('block', self::tree($this->body('<style>noscript{display:none}</style><body><noscript>ns</noscript>')));
        self::assertSame('block', self::tree($this->body('<body><noscript hidden>ns</noscript>')));
    }

    #[Test]
    public function inline_runs_beside_blocks_get_anonymous_blocks(): void
    {
        $body = $this->body("<div style='color:red; border:1px solid'>a <b>b</b><p>c</p> \n <p>d</p>e</div>");
        $div = $body->children[0];

        self::assertSame("block[block['a ' inline['b']] block['c'] block['d'] block['e']]", self::tree($div));
        $anonymous = $div->children[0]->style;
        self::assertSame('block', $anonymous->display);
        self::assertSame(1.0, $anonymous->color->red);
        self::assertSame(0.0, $anonymous->borderTopWidth);
    }

    /** @return iterable<string, array{string, list<float|null>}> html and the height of every i element, percentages as -1 */
    public static function percentageHeights(): iterable
    {
        yield 'down the tree' => ['<div style="height:200px"><i style="height:50%"><i style="min-height:50%"></i></i></div>', [100, null, 50]];
        yield 'of a box with limits' => ['<div style="height:200px;max-height:100px"><i style="height:50%;max-height:20%"></i></div>', [50]];
        yield 'of the content box' => [
            '<div style="height:200px;box-sizing:border-box;padding:10px 0;border-top:20px solid"><i style="height:50%"></i></div>', [80],
        ];
        yield 'an inline element is no container' => ['<div style="height:200px"><b style="height:9px"><i style="height:50%"></i></b></div>', [100]];
        yield 'a percentage is inherited as such' => ['<div style="height:200px"><i style="height:50%"><i style="height:inherit"></i></i></div>', [100, 50]];
        yield 'siblings in other containers' => [
            '<div style="height:200px"><i style="height:50%"></i></div><div style="height:100px"><i style="height:50%"></i></div>', [100, 50],
        ];
        yield 'a container as high as its content' => ['<div style="height:200px"><div><i style="height:50%"></i></div></div>', [-1]];
        $div = '<div style="height:200px">';
        $full = '<i style="height:100%">a</i>';
        yield 'all of it' => ["$div$full</div>", [200]];
        yield 'all of it below content' => ["$div<p>h</p>$full <!-- c --> <b style='display:none'>n</b><a id=x></a><p></p></div>", [200]];
        yield 'all of it above an empty box' => ["$div<p>h</p>$full<div style='clear:both'></div></div>", [200]];
        yield 'all of it above content' => ["$div$full<p>f</p></div>", [null]];
        yield 'all of it above text' => ["$div$full f</div>", [null]];
        yield 'all of it above an empty box with a height' => ["$div$full<p style='height:1px'></p></div>", [null]];
        yield 'more than all of it above content' => ["$div<i style='height:150%'></i><p>f</p></div>", [null]];
        yield 'nearly all of it above content' => ["$div<i style='height:calc(100% - 50px)'></i><p>f</p></div>", [150]];
        yield 'all of it as the least' => ["$div<i style='height:10%;min-height:100%'></i><p>f</p></div>", [20]];
        yield 'all of it with a limit' => ["$div<i style='height:100%;max-height:50%'></i><p>f</p></div>", [200]];
        yield 'all of it in a box that is auto' => ["$div<i style='height:100%'>$full</i><p>f</p></div>", [null, -1]];
        yield 'all of it before a forced break' => ["$div<i style='height:100%;break-after:page'></i>$full</div>", [200, 200]];
        yield 'all of it under a negative margin' => ["$div$full<p style='margin-top:-20px'>f</p></div>", [200]];
        yield 'all of it with a negative margin' => ["$div<i style='height:100%;margin-bottom:-20px'></i><p>f</p></div>", [200]];
        yield 'all of it kept whole below content' => ["$div<p>h</p><i style='height:100%;break-inside:avoid'></i></div>", [null]];
        yield 'all of it kept whole' => ["$div<i style='height:100%;break-inside:avoid'></i></div>", [200]];
        yield 'the page' => ['<style>html,body{height:100%}</style><i style="height:50%"></i>', [-1]];
        yield 'a cell' => ['<table style="height:200px"><tr style="height:50%"><td style="height:50px"><i style="height:50%"></i></table>', [-1]];
    }

    /** @param  list<float|null>  $expected */
    #[Test]
    #[DataProvider('percentageHeights')]
    public function percentage_heights_refer_to_a_set_height(string $html, array $expected): void
    {
        $heights = [];
        foreach (self::all($this->build("<style>i{display:block;color:red}</style>$html")) as $box) {
            if ($box->kind === BoxKind::Block && $box->style->color->red === 1.0) {
                foreach ([$box->style->height, $box->style->minHeight->px > 0 || $box->style->minHeight->percent > 0 ? $box->style->minHeight : null] as $i => $length) {
                    if ($i === 0 || $length !== null) {
                        $heights[] = $length === null ? null : ($length->percent > 0 ? -1.0 : $length->px);
                    }
                }
            }
        }
        self::assertEquals($expected, $heights);
    }

    #[Test]
    public function a_block_image_and_a_pseudo_element_take_percentage_heights(): void
    {
        $body = $this->body('<style>p::before{content:"";display:block;height:25%}</style><p style="height:80px">'.self::image('style="display:block;height:50%"').'</p>');
        [$before, $image] = $body->children[0]->children;

        self::assertSame([20.0, 40.0], [$before->style->height?->px, $image->children[0]->style->height?->px]);
    }

    /** @return iterable<string, array{string, float|null}> what stands in a block 200px high, with the image as * */
    public static function fullImages(): iterable
    {
        yield 'alone' => ['*', 200];
        yield 'alone, as a block' => ['<b>*</b>', 200];
        yield 'below a block' => ['<p>h</p>*', null];
        yield 'below a block, as a block' => ['<p>h</p><b>*</b>', null];
        yield 'above a block, in an inline element' => ['<u>*</u><p>f</p>', null];
        yield 'on a line with text' => ['a * b', 200];
        yield 'below a line' => ['a<br>*', null];
        yield 'above a line' => ['*<br>a', null];
        yield 'before a last line break' => [' *<br> ', 200];
        yield 'in a box below a block' => ['<p>h</p><div style="height:100%">*</div>', null];
        yield 'in a lower box below a block' => ['<p>h</p><div style="height:50%">*</div>', 100];
    }

    #[Test]
    #[DataProvider('fullImages')]
    public function an_image_as_high_as_its_block_must_be_alone_in_it(string $html, ?float $expected): void
    {
        foreach ([self::image('style="height:100%"'), '<barcode type="qr" value="x" style="height:100%"></barcode>'] as $image) {
            $body = $this->body('<style>b *{display:block}</style><div style="height:200px">'.str_replace('*', $image, $html).'</div>');
            $found = array_values(array_filter(self::all($body), static fn (Box $box): bool => $box->kind === BoxKind::Image));

            self::assertSame($expected, $found[0]->style->height?->px);
        }
    }

    #[Test]
    public function text_after_a_child_block_is_not_indented(): void
    {
        $body = $this->body('<div style="text-indent:30px"> a<p>b</p>c<p>d</p>e</div><div style="text-indent:10%"> <p>f</p>g</div>'
            .'<div style="text-indent:30px">h<b>i<p>j</p>k</b></div>');
        $indents = [];
        foreach ($body->children as $div) {
            foreach ($div->children as $block) {
                $indents[] = [$block->style->textIndent->px, $block->style->textIndent->percent];
            }
        }

        $none = [0.0, 0.0];
        self::assertSame([[30.0, 0.0], [30.0, 0.0], $none, [30.0, 0.0], $none, [0.0, 10.0], $none, [30.0, 0.0], [30.0, 0.0], $none], $indents);
    }

    #[Test]
    public function preserved_white_space_between_blocks_stays(): void
    {
        $body = $this->body('<div style="white-space:pre"><p>a</p>  <p>b</p></div>');

        self::assertSame("block[block['a'] block['  '] block['b']]", self::tree($body->children[0]));
    }

    #[Test]
    public function an_inline_with_a_block_is_split_and_keeps_its_link_and_sides(): void
    {
        $body = $this->body('<a href="https://x.test/" id="l" style="border:2px solid; padding:0 3px">before<div>inside</div>after</a>');

        self::assertSame("block[block[inline['before']] block['inside'] block[inline['after']]]", self::tree($body));
        [$first, $block, $last] = $body->children;
        foreach ([$first->children[0], $block, $last->children[0]] as $box) {
            self::assertSame('https://x.test/', $box->link);
        }
        self::assertSame('l', $first->children[0]->id);
        self::assertSame(2.0, $first->children[0]->style->borderLeftWidth);
        self::assertSame(0.0, $first->children[0]->style->borderRightWidth);
        self::assertSame(0.0, $last->children[0]->style->borderLeftWidth);
        self::assertSame(3.0, $last->children[0]->style->paddingRight->px);
        self::assertSame(2.0, $last->children[0]->style->borderTopWidth);
    }

    #[Test]
    public function breaks_and_word_breaks(): void
    {
        $body = $this->body('<p>a<br>b<wbr>c</p>');

        self::assertSame("block[block['a' br 'b' '\u{200B}' 'c']]", self::tree($body));
    }

    #[Test]
    public function pseudo_elements_are_inline_or_block_boxes(): void
    {
        $body = $this->body('<style>p::before{content:"> "} p::after{content:attr(title);display:block}</style><p title="T">x</p>');

        self::assertSame("block[block[block[inline['> '] 'x'] block['T']]]", self::tree($body));
    }

    /** @param list<?string> $expected */
    #[Test]
    #[DataProvider('lists')]
    public function list_markers(string $html, array $expected): void
    {
        self::assertSame($expected, self::markers($this->build($html)));
    }

    /** @return iterable<string, array{string, list<?string>}> */
    public static function lists(): iterable
    {
        $three = '<li>a<li>b<li>c';
        yield 'bullets by depth' => ['<ul><li>a<ul><li>b<ul><li>c</ul></ul></ul>', ["\u{2022}", "\u{25E6}", "\u{25AA}"]];
        yield 'decimal' => ["<ol>$three</ol>", ['1.', '2.', '3.']];
        yield 'start' => ["<ol start=5>$three</ol>", ['5.', '6.', '7.']];
        yield 'reversed' => ["<ol reversed>$three<li hidden>d</ol>", ['3.', '2.', '1.']];
        yield 'reversed start' => ["<ol reversed start=10>$three</ol>", ['10.', '9.', '8.']];
        yield 'value' => ['<ol><li>a<li value=7>b<li>c</ol>', ['1.', '7.', '8.']];
        yield 'nested' => ['<ol><li>a<ol><li>b<li>c</ol><li>d</ol>', ['1.', '1.', '2.', '2.']];
        yield 'leading zero' => ["<ol style='list-style-type:decimal-leading-zero' start=9>$three</ol>", ['09.', '10.', '11.']];
        yield 'alpha' => ["<ol style='list-style-type:lower-alpha' start=26>$three</ol>", ['z.', 'aa.', 'ab.']];
        yield 'upper latin' => ["<ol style='list-style-type:upper-latin' start=0>$three</ol>", ['0.', 'A.', 'B.']];
        yield 'roman' => ["<ol style='list-style-type:lower-roman' start=1949>$three</ol>", ['mcmxlix.', 'mcml.', 'mcmli.']];
        yield 'upper roman' => ["<ol style='list-style-type:upper-roman' start=3999>$three</ol>", ['MMMCMXCIX.', '4000.', '4001.']];
        yield 'greek' => ["<ol style='list-style-type:lower-greek' start=24>$three</ol>", ['ω.', 'αα.', 'αβ.']];
        yield 'type attribute' => ['<ol type=A><li>a<li type=i>b</ol>', ['A.', 'ii.']];
        yield 'none' => ["<ul style='list-style-type:none'>$three</ul>", [null, null, null]];
    }

    #[Test]
    public function css_beats_size_attributes_property_by_property(): void
    {
        $body = $this->body(self::image('width=30 height="50%"').self::image('width=30 style="height:9px"'));
        [$hinted, $styled] = $body->children;

        self::assertSame(BoxKind::Image, $hinted->kind);
        self::assertNotNull($hinted->image);
        self::assertSame(30.0, $hinted->style->width?->px);
        self::assertSame(50.0, $hinted->style->height?->percent);
        self::assertSame(30.0, $styled->style->width?->px);
        self::assertSame(9.0, $styled->style->height?->px);
    }

    #[Test]
    public function a_block_image_is_wrapped_so_that_edges_are_not_doubled(): void
    {
        $body = $this->body(self::image('id="i" style="display:block; margin:5px auto; border:1px solid; padding:2px"'));
        $wrapper = $body->children[0];
        $image = $wrapper->children[0];

        self::assertSame(BoxKind::Block, $wrapper->kind);
        self::assertSame('i', $wrapper->id);
        self::assertSame(5.0, $wrapper->style->marginTop?->px);
        self::assertSame('center', $wrapper->style->textAlign);
        self::assertSame(0.0, $wrapper->style->borderTopWidth);
        self::assertSame(0.0, $wrapper->style->paddingTop->px);
        self::assertSame(0.0, $image->style->marginTop?->px);
        self::assertSame(1.0, $image->style->borderTopWidth);
    }

    #[Test]
    public function a_missing_image_shows_its_alternative_text(): void
    {
        $body = $this->body('<p><img src="none.png" alt="Logo"><img src="none.png"></p><picture><source srcset="x.webp">'.self::image().'</picture>', __DIR__);

        self::assertSame("block[block[inline['Logo']] block[inline[image]]]", self::tree($body));
        self::assertNotEmpty($this->warnings->all());
    }

    #[Test]
    #[DataProvider('hrefs')]
    public function links(string $href, ?string $expected, ?string $base = null): void
    {
        $body = $this->body('<p><a href="'.$href.'">x</a></p>', baseUrl: $base);

        self::assertSame($expected, self::parentOf($body, 'x')->link);
    }

    /** @return iterable<array{0: string, 1: ?string, 2?: string}> */
    public static function hrefs(): iterable
    {
        yield ['https://x.test/a b', 'https://x.test/a%20b'];
        yield [" \n HT&#9;TPS://x.test/ ", 'HTTPS://x.test/'];
        yield ['mailto:a@x.test', 'mailto:a@x.test'];
        yield ['tel:+123', 'tel:+123'];
        yield ['#a%C3%A9', '#aé'];
        yield ['#', '#'];
        yield ['#TOP', '#'];
        yield ['java&#10;script:alert(1)', null];
        yield ['file:///etc/passwd', null];
        yield ['page.html', null];
        yield ['', null];
        $base = 'https://x.test/dir/sub/page?q=1';
        yield ['other?a=1#f', 'https://x.test/dir/sub/other?a=1#f', $base];
        yield ['../up', 'https://x.test/dir/up', $base];
        yield ['/root/./x', 'https://x.test/root/x', $base];
        yield ['..', 'https://x.test/dir/', $base];
        yield ['//y.test/z', 'https://y.test/z', $base];
        yield ['?p=2', 'https://x.test/dir/sub/page?p=2', $base];
        yield ['a', 'http://x.test/a', 'http://x.test'];
    }

    #[Test]
    public function the_base_url_must_be_http(): void
    {
        $this->expectException(PapyrusException::class);
        new BoxBuilder(new AssetLoader(null, new Limits(), $this->warnings), $this->warnings, baseUrl: 'file:///tmp/');
    }

    #[Test]
    public function the_first_id_or_anchor_name_wins(): void
    {
        $body = $this->body('<p id="a">1</p><p id="a">2</p><p><a name="n">3</a></p>');

        self::assertSame(['a', null], [$body->children[0]->id, $body->children[1]->id]);
        self::assertSame('n', $body->children[2]->children[0]->id);
    }

    #[Test]
    public function empty_anchors_are_kept_in_their_own_block(): void
    {
        $body = $this->body("<a id='x'></a>\n<h2>h</h2> <a name='y'> </a> <p>p</p><div><a id='z'></a></div>");

        self::assertSame("block[block[inline '\n'] block['h'] block[' ' inline[' '] ' '] block['p'] block[inline]]", self::tree($body));
        self::assertSame('x', $body->children[0]->children[0]->id);
        self::assertNull($body->children[1]->id);
        self::assertSame('y', $body->children[2]->children[1]->id);
        self::assertSame('z', $body->children[4]->children[0]->id);
    }

    #[Test]
    public function headings_become_bookmarks(): void
    {
        $body = $this->body("<h1> A <span style='display:none'>no</span>\n <b>B</b><br>C </h1><h6>x</h6><h2></h2>");
        [$h1, $h6, $h2] = $body->children;

        self::assertSame([1, 'A B C'], [$h1->bookmarkLevel, $h1->bookmarkTitle]);
        self::assertSame(6, $h6->bookmarkLevel);
        self::assertNull($h2->bookmarkLevel);
    }

    #[Test]
    public function presentational_attributes_yield_to_css(): void
    {
        $body = $this->body('<style>.r{text-align:right}</style><p align="CENTER">a</p><p align=center class=r>b</p>'
            .'<div bgcolor="ff0000"><font color="#00ff00" size="+2" face="Times New Roman, serif">c</font></div><center>d</center>');
        [$a, $b, $div, $center] = $body->children;
        $font = $div->children[0]->style;

        self::assertSame('-webkit-center', $a->style->textAlign);
        self::assertSame('right', $b->style->textAlign);
        self::assertSame('-webkit-center', $center->style->textAlign);
        self::assertSame(1.0, $div->style->backgroundColor->red);
        self::assertSame(1.0, $font->color->green);
        self::assertSame(24.0, $font->fontSize);
        self::assertSame(['times new roman', 'serif'], $font->fontFamily);
    }

    #[Test]
    public function unsupported_elements_warn_once_and_show_their_fallback(): void
    {
        $body = $this->body('<p><input><input><input type=hidden><svg><text>no</text></svg><iframe>no</iframe><video><source>video</video><button>ok</button></p>');

        self::assertSame("block[block[inline['video'] inline['ok']]]", self::tree($body));
        self::assertSame(
            ['Unsupported element <input>', 'Unsupported element <svg>', 'Unsupported element <iframe>', 'Unsupported element <video>', 'Unsupported element <button>'],
            $this->warnings->all(),
        );
    }

    #[Test]
    public function tables_keep_their_structure(): void
    {
        $body = $this->body('<table><tr><td>a</td><td>b</td></tr></table>');

        self::assertSame("block[block[block[block[block['a'] block['b']]]]]", self::tree($body));
    }

    #[Test]
    public function too_many_elements_are_refused(): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('more than 10 elements');
        $this->build(str_repeat('<p>x</p>', 20), limits: new Limits(maxElements: 10));
    }

    #[Test]
    #[DataProvider('hostile')]
    public function hostile_markup_is_refused_quickly(string $html, string $message): void
    {
        $started = microtime(true);
        try {
            $this->build($html);
            self::fail('accepted');
        } catch (PapyrusException $e) {
            self::assertStringContainsString($message, $e->getMessage());
        }
        self::assertLessThan(5.0, microtime(true) - $started);
    }

    /** @return iterable<string, array{string, string}> */
    public static function hostile(): iterable
    {
        yield 'just too deep' => [str_repeat('<div>', 200), 'deep'];
        yield 'very deep' => [str_repeat('<div>', 200_000), 'deep'];
        yield 'deep lists' => [str_repeat('<ul><li>', 100_000), 'deep'];
        yield 'spans closed by the wrong tag' => [str_repeat('<span><div></span>', 100_000), 'deep'];
        $reopened = '';
        for ($i = 0; $i < 5000; $i++) {
            $reopened .= "<div><b id=$i>x</div>";
        }
        yield 'reopened formatting' => [$reopened, 'unclosed'];
        $bomb = '<p>';
        for ($i = 0; $i < 150; $i++) {
            $bomb .= "<b a=$i>";
        }
        $bomb .= str_repeat('</p><p>x', 30000);
        $prefixes = [
            'an svg title' => '<svg><title/></svg>', 'a comment ended with a bang' => '<!-- x --!>',
            'an svg plaintext' => '<svg><plaintext/></svg>', 'an empty comment' => '<!-->',
            'a dash comment' => '<!--->', 'a bogus comment' => '<! <script>>', 'a quote after a stray sign' => '<a =">', 'a script in a script' => '<script><!--<script></script></script>',
        ];
        foreach ($prefixes as $key => $prefix) {
            yield "bomb after $key" => [$prefix.$bomb, 'unclosed'];
        }
        yield 'self-closing tags after leaving svg' => ['<svg><p></p>'.str_repeat('<div/>', 100_000), 'deep'];
        yield 'bare signs' => [str_repeat('<', 1_000_000), 'malformed'];
        yield 'empty end tags' => [str_repeat('</>', 300_000), 'malformed'];
        yield 'stray end tags' => [str_repeat('</div>', 200_000), 'malformed'];
        yield 'references' => [str_repeat('&x;', 600_000), 'references'];
        yield 'attributes' => ['<p '.implode(' ', array_map(static fn (int $i): string => "a$i", range(1, 100_000))).'>', 'attributes'];
    }

    #[Test]
    public function size_attributes_are_hints_that_keep_the_ratio(): void
    {
        $body = $this->body(self::image('width=400 height=200 style="max-width:30%;height:auto;display:block"'));
        $image = $body->children[0]->children[0];

        self::assertSame(400.0, $image->style->width?->px);
        self::assertNull($image->style->height);
    }

    #[Test]
    public function equal_elements_with_different_hints_do_not_share_a_style(): void
    {
        $body = $this->body('<p align=right>a</p><p align=center>b</p><p>c</p><p align=justify>d</p>');

        self::assertSame(['-webkit-right', '-webkit-center', 'start', 'justify'], array_map(static fn (Box $p): string => $p->style->textAlign, $body->children));
    }

    #[Test]
    public function author_css_beats_a_list_type_attribute(): void
    {
        $root = $this->build('<ol type=a><li style="list-style-type:decimal">x<li>y</ol><style>ul li{list-style-type:square}</style><ul type=circle><li>z</ul>');

        self::assertSame(['1.', 'b.', "\u{25AA}"], self::markers($root));
    }

    #[Test]
    public function no_id_is_lost(): void
    {
        $body = $this->body('<a id=x><div id=y>1</div></a><span id=w><div id=v>2</div></span><p>a<br id=b>c<input id=i></p>');
        $ids = array_filter(array_map(static fn (Box $box): ?string => $box->id, self::all($body)));

        self::assertSame(['x', 'y', 'w', 'v', 'b', 'i'], array_values($ids));
    }

    #[Test]
    public function a_fragment_matches_an_id_as_written_before_decoding_it(): void
    {
        $body = $this->body('<p><a href="#a%20b">1</a><a href="#c%20d">2</a><a href="#e f">3</a></p><p id="a%20b"></p><p id="c d"></p><p id="e f"></p>');

        foreach (['1' => '#a%20b', '2' => '#c d', '3' => '#e f'] as $text => $link) {
            self::assertSame($link, self::parentOf($body, (string) $text)->link);
        }
    }

    #[Test]
    public function closed_details_show_the_summary_only(): void
    {
        $body = $this->body('<details>no<summary>S</summary><p>no</p><summary>no</summary></details><details open><summary>T</summary>yes</details>');

        self::assertSame("block[block[block['S']] block[block['T'] block['yes']]]", 'block['.self::tree($body->children[0]).' '.self::tree($body->children[1]).']');
    }

    #[Test]
    public function textarea_keeps_line_breaks(): void
    {
        $body = $this->body("<textarea>a\nb</textarea>");

        self::assertSame('pre-wrap', self::parentOf($body, "a\nb")->style->whiteSpace);
    }

    #[Test]
    public function ordinary_sloppy_markup_is_accepted(): void
    {
        $html = str_repeat('<p>a<br/><img/><li>b<font color=red>c</font><!-- <div> -->', 3000)
            .str_repeat('<table><tr><td><b>x<td><i>y</table>', 500).str_repeat('<p><b>z</p>', 500)
            .'<script>'.str_repeat('"<div>"', 3000).'</script><svg>'.str_repeat('<path/>', 3000).'</svg>';

        self::assertSame(BoxKind::Block, $this->build($html)->kind);
    }

    #[Test]
    public function twenty_thousand_elements_build_quickly(): void
    {
        $html = '<style>p{margin:2px} .a b{color:red}</style>'.str_repeat('<div class="a"><p>Some <b>bold</b> <i>text</i> <a href="#x">link</a></p></div>', 4000);
        // Computing time: other programs on the machine do not count.
        $cpu = static function (): float {
            $usage = getrusage();
            self::assertIsArray($usage);

            return $usage['ru_utime.tv_sec'] + $usage['ru_utime.tv_usec'] / 1e6;
        };
        $started = $cpu();
        $this->build($html);

        self::assertLessThan(3.0, $cpu() - $started);
    }
}
