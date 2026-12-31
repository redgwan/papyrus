<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Paged;

use Papyrus\Css\Parser;
use Papyrus\Css\StyleSheet;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Paged\PageSetup;
use Papyrus\Paged\PageStyles;
use Papyrus\Style\Side;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PageStylesTest extends TestCase
{
    private Warnings $warnings;

    protected function setUp(): void
    {
        $this->warnings = new Warnings;
    }

    private function styles(string $css): PageStyles
    {
        $sheet = new StyleSheet;
        (new Parser($this->warnings))->parse($css, $sheet);

        return new PageStyles(new PageSetup(400, 600, 40, 40, 40, 40, pageRules: $sheet->pages), $this->warnings);
    }

    /** @return iterable<string, array{string, float, float}> */
    public static function sizes(): iterable
    {
        yield 'name' => ['A5', 559.37, 793.7];
        yield 'name and orientation' => ['landscape letter', 1056, 816];
        yield 'orientation alone' => ['landscape', 600, 400];
        yield 'two lengths' => ['2in 3in', 192, 288];
        yield 'one length' => ['300px', 300, 300];
        yield 'auto' => ['auto', 400, 600];
        yield 'invalid' => ['A4 10px', 400, 600];
    }

    #[Test]
    #[DataProvider('sizes')]
    public function reads_the_size(string $size, float $width, float $height): void
    {
        $page = $this->styles("@page { size: $size }")->page(1);

        self::assertEqualsWithDelta($width, $page->width, 0.01);
        self::assertEqualsWithDelta($height, $page->height, 0.01);
    }

    #[Test]
    public function margins_resolve_against_the_page_size(): void
    {
        $page = $this->styles('@page { margin: 10% 30pt; margin-bottom: 1in }')->page(1);

        self::assertEquals([60, 40, 96, 40], [$page->marginTop, $page->marginRight, $page->marginBottom, $page->marginLeft]);
    }

    #[Test]
    public function more_specific_and_important_rules_win(): void
    {
        $styles = $this->styles('@page :first { margin-top: 1px } @page :right { margin-top: 2px; margin-bottom: 5px }
            @page { margin-top: 3px } @page { margin-top: 4px; margin-bottom: 6px !important }');

        self::assertEquals([1, 4, 2], [$styles->page(1)->marginTop, $styles->page(2)->marginTop, $styles->page(3)->marginTop]);
        self::assertEquals(6, $styles->page(1)->marginBottom);
    }

    #[Test]
    public function mirrored_margins_keep_the_content_width(): void
    {
        foreach (['@page :left { margin-left: 60px; margin-right: 20px } @page :right { margin-left: 20px; margin-right: 60px }',
            '@page { margin: 30px } @page :left { margin-left: 40px; margin-right: 20px } @page :right { margin-left: 20px; margin-right: 40px }'] as $css) {
            $styles = $this->styles($css);
            self::assertSame($styles->page(1)->contentWidth(), $styles->page(2)->contentWidth());
            self::assertGreaterThan($styles->page(1)->marginLeft, $styles->page(2)->marginLeft);
        }
        self::assertSame([], $this->warnings->all());
    }

    #[Test]
    public function a_page_may_be_wider_or_narrower_than_the_others(): void
    {
        $styles = $this->styles('@page :first { margin-left: 100px; margin-top: 90px }');

        self::assertEquals([100, 40, 90], [$styles->page(1)->marginLeft, $styles->page(1)->marginRight, $styles->page(1)->marginTop]);
        self::assertEqualsWithDelta($styles->page(2)->contentWidth() - 60, $styles->page(1)->contentWidth(), 0.01);
        self::assertSame([], $this->warnings->all());
    }

    #[Test]
    public function named_and_blank_pages_cascade_by_specificity(): void
    {
        $styles = $this->styles('@page a:left { margin: 1px } @page a { margin: 2px; margin-top: 3px !important } @page :first { margin: 4px }
            @page :blank { margin: 5px } @page :blank:left { margin-bottom: 6px } @page { margin: 7px } @page A { margin: 8px } @page a:first { size: 300px 200px }');
        $margins = static fn (int $number): array => [$styles->page($number)->marginTop, $styles->page($number)->marginBottom];

        $styles->begin(null);
        foreach ([1 => ['a', false], ['a', false], ['a', false], ['b', true], ['b', true], ['b', false], ['', false]] as $number => [$name, $blank]) {
            $styles->assign($number, $name, $blank);
        }
        self::assertEquals([[3, 2], [3, 1], [3, 2], [5, 6], [5, 5], [7, 7], [7, 7]], array_map($margins, range(1, 7)));
        self::assertEquals([300, 200], [$styles->page(1)->width, $styles->page(1)->height]);
        self::assertNotEquals(300, $styles->page(3)->width);

        // A new run forgets the names, and may begin on a left page.
        $styles->begin(Side::Left);
        $styles->assign(2, 'a', false);
        self::assertEquals([[4, 4], [3, 2], [7, 7]], array_map($margins, range(1, 3)));
        self::assertSame([], $this->warnings->all());
    }

    #[Test]
    public function every_kind_of_page_has_its_own_size_and_turn(): void
    {
        $styles = $this->styles('@page { size: A5 } @page wide { size: A5 landscape; page-orientation: rotate-left } @page :nth(3n) { size: 5in 6in }
            @page odd { size: nonsense; page-orientation: sideways }');
        $styles->begin(null);
        $styles->assign(2, 'wide', false);
        $styles->assign(4, 'odd', false);

        self::assertEqualsWithDelta([559.37, 793.7], [$styles->page(1)->width, $styles->page(1)->height], 0.01);
        self::assertEqualsWithDelta([793.7, 559.37], [$styles->page(2)->width, $styles->page(2)->height], 0.01);
        self::assertSame([0, 270, 0], [$styles->page(1)->rotation, $styles->page(2)->rotation, $styles->page(3)->rotation]);
        self::assertEquals([480, 576], [$styles->page(3)->width, $styles->page(3)->height]);
        self::assertEqualsWithDelta(559.37, $styles->page(4)->width, 0.01);
        self::assertCount(2, $this->warnings->all());
    }

    #[Test]
    public function warns_about_what_is_ignored(): void
    {
        $styles = $this->styles('@page { marks: crop; bleed: 3mm; border: 1px solid } @page :left { size: A5 }
            @page { margin: 500px }');

        self::assertEqualsWithDelta(559.37, $styles->page(2)->width, 0.01);
        self::assertEquals(40, $styles->page(2)->marginLeft);
        self::assertCount(4, $this->warnings->all());
    }

    #[Test]
    public function em_and_variables_come_from_the_page_context(): void
    {
        $page = $this->styles('@page{size:10em 10em;margin:1em;font-size:40px}')->page(1);
        self::assertEquals([400, 400, 40], [$page->width, $page->height, $page->marginLeft]);

        $page = $this->styles('@page{--m:100px;margin:var(--m);size:var(--s);--s:500px}')->page(1);
        self::assertEquals([500, 100], [$page->width, $page->marginTop]);
        self::assertSame([], $this->warnings->all());
    }
}
