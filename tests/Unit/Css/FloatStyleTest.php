<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Css;

use Papyrus\Style\Side;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class FloatStyleTest extends CascadeTestCase
{
    /** @return iterable<string, array{string, Side|null, Side|null, bool, string}> CSS, float, clear, own context, display */
    public static function values(): iterable
    {
        yield 'nothing' => ['', null, null, false, 'block'];
        yield 'left' => ['float: left', Side::Left, null, false, 'block'];
        yield 'right' => ['float: RIGHT; clear: both', Side::Right, Side::Both, false, 'block'];
        yield 'none again' => ['float: left; float: none; clear: left; clear: none', null, null, false, 'block'];
        yield 'the side a line starts on' => ['float: inline-start; clear: inline-end', Side::Left, Side::Right, false, 'block'];
        yield 'the element\'s own direction says nothing' => ['direction: rtl; float: inline-start', Side::Left, null, false, 'block'];
        yield 'an inline float is a block' => ['display: inline; float: left', Side::Left, null, false, 'block'];
        yield 'so is a table cell' => ['display: table-cell; float: left', Side::Left, null, false, 'block'];
        yield 'a table stays one' => ['display: table; float: left', Side::Left, null, false, 'table'];
        yield 'a list item too' => ['display: list-item; float: left', Side::Left, null, false, 'list-item'];
        yield 'flow-root' => ['display: flow-root', null, null, true, 'block'];
        yield 'overflow' => ['overflow: hidden', null, null, true, 'block'];
        yield 'overflow of one axis' => ['overflow-x: auto', null, null, true, 'block'];
        yield 'clip alone' => ['overflow: clip', null, null, false, 'block'];
        yield 'clip and another' => ['overflow: clip hidden', null, null, true, 'block'];
        yield 'overflow of inline text' => ['display: inline; overflow: hidden', null, null, false, 'inline'];
    }

    #[Test]
    #[DataProvider('values')]
    public function the_values_are_read(string $css, ?Side $float, ?Side $clear, bool $isContext, string $display): void
    {
        $this->load('<div id="a"></div>', "#a { $css }", 'div { display: block }');
        $style = $this->style('#a');

        self::assertSame([$float, $clear, $isContext, $display], [$style->placement?->float, $style->placement?->clear, $style->placement->isContext ?? false, $style->display]);
    }

    #[Test]
    public function in_a_right_to_left_block_a_line_starts_on_the_right(): void
    {
        $this->load('<section><div id="a"></div></section>', 'section { direction: rtl } #a { float: inline-start; clear: inline-end; direction: ltr }');

        self::assertSame(Side::Right, $this->style('#a')->placement?->float);
        self::assertSame(Side::Left, $this->style('#a')->placement->clear);
    }

    #[Test]
    public function the_root_does_not_float_and_neither_does_a_running_element(): void
    {
        $this->load('<div id="a"></div>', 'html { float: left } #a { position: running(top); float: left }');

        self::assertNull($this->style('html')->placement?->float);
        self::assertNull($this->style('#a')->placement?->float);
        self::assertSame('top', $this->style('#a')->placement?->running);
    }

    #[Test]
    public function inherit_takes_the_values_of_the_parent(): void
    {
        $this->load('<section><div id="a"></div><div id="b"></div></section>', 'section { float: right; clear: left; overflow: auto } #a { float: inherit; clear: inherit; overflow: inherit }');

        self::assertEquals($this->style('section')->placement, $this->style('#a')->placement);
        self::assertNull($this->style('#b')->placement);
    }

    #[Test]
    public function other_values_are_ignored_with_a_warning(): void
    {
        $this->load('<div id="a"></div>', '#a { float: footnote; clear: page; overflow: x }');
        $this->style('#a');

        self::assertSame([
            'Ignored invalid value for "float": footnote',
            'Ignored invalid value for "clear": page',
            'Ignored invalid value for "overflow": x',
        ], $this->warnings->all());
    }

    #[Test]
    public function overflow_warns_only_where_something_can_stick_out(): void
    {
        $warning = ['"overflow" cuts nothing off: content that does not fit stays visible'];
        foreach ([
            'overflow: hidden' => [], 'overflow: auto; min-height: 9px' => [], 'overflow: visible; height: 9px' => [],
            'overflow: hidden; height: 9px' => $warning, 'overflow: auto; max-height: 9px' => $warning, 'overflow-x: clip; width: 50%' => $warning,
        ] as $css => $expected) {
            $this->load('<div id="a"></div>', "#a { $css }");
            $this->style('#a');
            self::assertSame($expected, $this->warnings->all(), $css);
        }
        $this->load('<hr id="a">', '#a { width: 50px }', 'hr { overflow: hidden }');
        $this->style('#a');
        self::assertSame([], $this->warnings->all(), 'the default style of hr');
    }

    #[Test]
    public function a_rule_starts_a_context_whatever_block_it_is(): void
    {
        $this->load('<hr id="a"><hr id="b">', '#a { display: block } #b { overflow: visible }', (string) file_get_contents(__DIR__.'/../../../resources/ua.css'));

        self::assertTrue($this->style('#a')->placement?->isContext);
        self::assertNull($this->style('#b')->placement);
    }

    #[Test]
    public function overflow_on_the_body_is_that_of_the_page(): void
    {
        $this->load('<body><div id="a"></div></body>', 'body { overflow-x: hidden }');

        self::assertNull($this->style('body')->placement);
        self::assertSame([], $this->warnings->all());
    }

    #[Test]
    public function a_float_is_not_underlined_with_the_text_around_it(): void
    {
        $this->load('<u><span id="a"></span><del id="b"></del></u>', 'u { text-decoration: underline } span { float: left } del { float: left; text-decoration: line-through }');

        self::assertCount(1, $this->style('u')->textDecoration);
        self::assertCount(0, $this->style('#a')->textDecoration);
        self::assertSame(['line-through'], array_map(static fn (object $line): string => $line->line, $this->style('#b')->textDecoration));
    }
}
