<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Css;

use Papyrus\Css\Content;
use Papyrus\Css\Properties;
use Papyrus\Css\StyleBuilder;
use Papyrus\Css\Variables;
use Papyrus\Style\BorderStyle;
use Papyrus\Style\Color;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(StyleBuilder::class)]
#[CoversClass(Properties::class)]
#[CoversClass(Content::class)]
#[CoversClass(Variables::class)]
final class StyleBuilderTest extends CascadeTestCase
{
    #[Test]
    public function displayFallsBackWithAWarningAndTheRootIsABlock(): void
    {
        $this->load(
            '<div id="a"></div><div id="b"></div><div id="c"></div>',
            '#a { display: flex } #b { display: inline-block } #c { display: flow-root } html { display: inline }',
        );

        self::assertSame('block', $this->style('html')->display);
        self::assertSame('block', $this->style('#a')->display);
        self::assertSame('inline', $this->style('#b')->display);
        self::assertSame('block', $this->style('#c')->display);
        self::assertCount(3, $this->warnings->all());
    }

    #[Test]
    public function borderWidthsDependOnTheStyle(): void
    {
        $this->load('<p>x</p>', 'p { color: red; border-width: thin medium thick 9px; border-style: solid solid solid none }');
        $style = $this->style('p');

        self::assertSame([1.0, 3.0, 5.0, 0.0], [$style->borderTopWidth, $style->borderRightWidth, $style->borderBottomWidth, $style->borderLeftWidth]);
        self::assertSame(BorderStyle::Solid, $style->borderTopStyle);
        self::assertEquals(new Color(1, 0, 0), $style->borderTopColor);
    }

    #[Test]
    public function aStyleAloneGivesAMediumBorderInTheTextColor(): void
    {
        $this->load('<p>x</p>', 'p { border-top: solid; color: blue }');
        $style = $this->style('p');

        self::assertSame(3.0, $style->borderTopWidth);
        self::assertSame(0.0, $style->borderLeftWidth);
        self::assertEquals(new Color(0, 0, 1), $style->borderTopColor);
    }

    #[Test]
    public function fontSizesAreRelativeToTheParentAndTheRoot(): void
    {
        $this->load(
            '<div><p id="a">x</p><p id="b">x</p><p id="c">x</p><p id="d">x</p></div>',
            'html { font-size: 10px } div { font-size: 2rem; width: 2em } #a { font-size: 150% } #b { font-size: smaller }
             #c { font-size: x-large; margin-left: 1em; margin-right: 1rem } #d { font-size: larger }',
        );

        self::assertSame(20.0, $this->style('div')->fontSize);
        self::assertSame(40.0, $this->style('div')->width?->px);
        self::assertSame(30.0, $this->style('#a')->fontSize);
        self::assertEqualsWithDelta(20 / 1.2, $this->style('#b')->fontSize, 1e-9);
        self::assertSame(24.0, $this->style('#c')->marginLeft?->px);
        self::assertSame(10.0, $this->style('#c')->marginRight?->px);
        self::assertSame(24.0, $this->style('#d')->fontSize);
    }

    #[Test]
    public function lineHeightFactorsAreRecomputedForChildren(): void
    {
        $this->load(
            '<div id="n"><p>x</p></div><div id="l"><p>x</p></div><div id="d"><p>x</p></div>',
            '#n { line-height: 2 } #l { line-height: 150% } p { font-size: 32px }',
        );

        self::assertSame(32.0, $this->style('#n')->lineHeight);
        self::assertSame(64.0, $this->style('#n p')->lineHeight);
        self::assertSame(24.0, $this->style('#l p')->lineHeight);
        self::assertNull($this->style('#d p')->lineHeight);
    }

    #[Test]
    public function normalLineHeightStaysNormalUntilLayout(): void
    {
        $this->load(
            '<div id="a"><p>x</p></div><div id="b"><p>x</p></div><div id="c"><p>x</p></div>',
            'div { line-height: 30px } #a p { line-height: normal } #b { line-height: normal } #c p { font: 12px serif }',
        );

        self::assertNull($this->style('#a p')->lineHeight);
        self::assertNull($this->style('#b p')->lineHeight);
        self::assertNull($this->style('#c p')->lineHeight);
    }

    #[Test]
    public function initialAndUnsetLineHeightDiffer(): void
    {
        $this->load(
            '<div><p id="i">x</p><p id="u">x</p></div>',
            'div { line-height: 30px } #i { line-height: initial } #u { line-height: unset }',
        );

        self::assertNull($this->style('#i')->lineHeight);
        self::assertSame(30.0, $this->style('#u')->lineHeight);
    }

    #[Test]
    public function weightsAndVerticalAlign(): void
    {
        $this->load(
            '<div><b>x</b><i>y</i><sub>s</sub><sup>S</sup><u>l</u><s>p</s><em>m</em></div>',
            'div { font-weight: 700; font-size: 20px } b { font-weight: bolder } i { font-weight: lighter }
             sub { vertical-align: sub } sup { vertical-align: super } u { vertical-align: 50%; line-height: 30px }
             s { vertical-align: -2px } em { vertical-align: middle }',
        );

        self::assertSame(900, $this->style('b')->fontWeight);
        self::assertSame(400, $this->style('i')->fontWeight);
        self::assertEqualsWithDelta(-4.0, $this->style('sub')->baselineShift, 1e-9);
        self::assertEqualsWithDelta(6.6, $this->style('sup')->baselineShift, 1e-9);
        self::assertSame(15.0, $this->style('u')->baselineShift);
        self::assertSame(-2.0, $this->style('s')->baselineShift);
        self::assertSame(0.0, $this->style('em')->baselineShift);
        self::assertCount(1, $this->warnings->all());
    }

    #[Test]
    public function decorationAccumulates(): void
    {
        $this->load(
            '<div><span><b>x</b></span></div>',
            'div { text-decoration: underline } span { text-decoration: none } b { text-decoration: line-through overline }',
        );

        $div = $this->style('div');
        $span = $this->cascade->style($this->element('span'), $div);
        $outer = $div->textDecoration;
        $inner = $this->cascade->style($this->element('b'), $span)->textDecoration;

        self::assertSame($outer, $span->textDecoration);
        self::assertSame(['underline', 'line-through', 'overline'], array_column($inner, 'line'));
        self::assertSame($outer[0], $inner[0]);
    }

    #[Test]
    public function decorationKeepsTheDeclaringElementsColorAndSize(): void
    {
        $this->load('<u>a <b>b</b></u>', 'u { text-decoration: underline; color: red; font-size: 20px } b { color: blue; font-size: 30px }');
        $line = $this->style('b')->textDecoration[0];

        self::assertEquals([new Color(1, 0, 0), 20.0], [$line->color, $line->fontSize]);
    }

    #[Test]
    public function textAndBreakProperties(): void
    {
        $this->load(
            '<div><p>x</p></div>',
            'div { text-align: end; text-transform: uppercase; white-space: pre-line; word-break: break-all; letter-spacing: 2px;
                   visibility: hidden; orphans: 3; widows: 4; font-family: "Noto Serif", Times New Roman, serif; font-style: italic }
             p { page-break-before: always; break-after: recto; break-inside: avoid-page }',
        );
        $style = $this->style('p');

        self::assertSame(
            ['right', 'uppercase', 'pre-line', true, 2.0, false, 3, 4, true, 'page', 'page', 'avoid'],
            [$style->textAlign, $style->textTransform, $style->whiteSpace, $style->breakWords, $style->letterSpacing,
                $style->visible, $style->orphans, $style->widows, $style->italic, $style->breakBefore, $style->breakAfter, $style->breakInside],
        );
        self::assertSame(['noto serif', 'times new roman', 'serif'], $style->fontFamily);
    }

    #[Test]
    public function viewportUnitsAndSizes(): void
    {
        $this->load('<p>x</p>', 'p { width: 50vw; height: 10vh; max-width: none; min-width: auto; margin: 0 auto; box-sizing: border-box }');
        $style = $this->style('p');

        self::assertSame(300.0, $style->width?->px);
        self::assertSame(80.0, $style->height?->px);
        self::assertNull($style->marginLeft);
        self::assertTrue($style->borderBox);
    }

    #[Test]
    public function pseudoElementContentAndStyle(): void
    {
        $this->load(
            '<div><p data-n="7">x</p></div>',
            'p::before { content: "No. " attr(data-n) open-quote; color: red }
             p:after { content: counter(x) "!" }
             div::before { content: normal }
             *::after { box-sizing: border-box }',
        );
        $style = $this->style('p');
        $before = $this->cascade->pseudo($this->element('p'), 'before', $style);

        self::assertNotNull($before);
        self::assertSame("No. 7\u{201C}", $before['content']);
        self::assertEquals(new Color(1, 0, 0), $before['style']->color);
        self::assertSame('!', $this->cascade->pseudo($this->element('p'), 'after', $style)['content'] ?? null);
        self::assertNull($this->cascade->pseudo($this->element('div'), 'before', $style));
        self::assertNull($this->cascade->pseudo($this->element('body'), 'after', $style));
    }
}
