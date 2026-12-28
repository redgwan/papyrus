<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Paged;

use Papyrus\Css\Parser;
use Papyrus\Css\StyleSheet;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Paged\PageSetup;
use Papyrus\Paged\PageStyles;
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
    public function a_page_that_would_change_the_width_keeps_the_margins(): void
    {
        $styles = $this->styles('@page :first { margin-left: 100px; margin-top: 90px }');

        self::assertEquals([40, 40, 90], [$styles->page(1)->marginLeft, $styles->page(1)->marginRight, $styles->page(1)->marginTop]);
        self::assertCount(1, $this->warnings->all());
    }

    #[Test]
    public function warns_about_what_is_ignored(): void
    {
        $styles = $this->styles('@page { marks: crop; bleed: 3mm; border: 1px solid } @page :left { size: A5 }
            @page { margin: 500px }');

        self::assertEquals(400, $styles->page(2)->width);
        self::assertEquals(40, $styles->page(2)->marginLeft);
        self::assertCount(5, $this->warnings->all());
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
