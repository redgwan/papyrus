<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Limits;
use Papyrus\Papyrus;
use Papyrus\PdfResult;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Counters, references and running headers made to use up time or memory. */
final class CounterHostileTest extends TestCase
{
    #[Test]
    public function huge_and_broken_values_are_bounded_or_reported(): void
    {
        $result = self::render('<style>p { counter-increment: a 99999999999999999999 } p::before { content: counter(a, upper-roman) counter(a, lower-alpha) }'
            .' i { counter-reset: b 1.5 } b { counter-reset: '.str_repeat('c ', 200).'} u { string-set: x }</style><p>x<p>y<i>i</i>');

        self::assertSame(1, $result->pageCount());
        self::assertCount(3, $result->warnings());
    }

    #[Test]
    public function deep_counters_with_long_separators_are_cut(): void
    {
        $result = self::render(
            '<style>div { counter-reset: s } div::before { content: counters(s, "'.str_repeat('.', 5000).'") }</style>'
            .str_repeat(str_repeat('<div>', 150).str_repeat('</div>', 150), 3),
            new Limits(maxGeneratedContent: 20_000),
        );

        self::assertStringContainsString('Limits::$maxGeneratedContent', implode("\n", $result->warnings()));
    }

    #[Test]
    public function counters_stop_at_the_limit_of_updates(): void
    {
        $result = self::render('<style>i { counter-increment: a b c d }</style>'.str_repeat('<i>x</i>', 100), new Limits(maxCounterUpdates: 50));

        self::assertStringContainsString('Limits::$maxCounterUpdates', implode("\n", $result->warnings()));
    }

    #[Test]
    public function thousands_of_references_are_filled_in(): void
    {
        $result = self::render('<style>a::after { content: target-counter(attr(href), page) target-text(attr(href)) }</style>'
            .'<h1 id="t">'.str_repeat('long title ', 500).'</h1>'.str_repeat('<a href="#t">x</a> ', 3000));

        self::assertStringContainsString('Limits::$maxGeneratedContent', implode("\n", $result->warnings()));
    }

    #[Test]
    public function strings_and_running_elements_have_limits(): void
    {
        $html = '<style>p { string-set: s content() content() } .r { position: running(r) } @page { @top-center { content: string(s) element(r) } }</style>'
            .'<div class="r">'.str_repeat('<p>x</p>', 20).'</div>'.str_repeat('<p>'.str_repeat('word ', 2000).'</p>', 3);
        $result = self::render($html, new Limits(maxStringSets: 2, maxRunningBoxes: 10));
        $warnings = implode("\n", $result->warnings());

        self::assertStringContainsString('Limits::$maxRunningBoxes', $warnings);
        self::assertStringContainsString('Limits::$maxStringSets', $warnings);
        self::assertStringContainsString('Limits::$maxMarginContent', $warnings);
    }

    #[Test]
    public function a_string_with_very_many_parts_is_refused(): void
    {
        $result = self::render('<style>p { string-set: s '.str_repeat('content(before) ', 200).'}</style><p>x');

        self::assertStringContainsString('Ignored invalid value for "string-set"', implode("\n", $result->warnings()));
    }

    /** Each row once computed the styles of all elements around its heading again. */
    #[Test]
    public function a_table_of_contents_costs_no_more_for_deeply_nested_headings(): void
    {
        // Computing time: other programs on the machine do not count.
        $cpu = static function (): float {
            $usage = getrusage();
            self::assertIsArray($usage);

            return $usage['ru_utime.tv_sec'] + $usage['ru_utime.tv_usec'] / 1e6;
        };
        $seconds = static function (int $depth) use ($cpu): float {
            $body = str_repeat('<div>', $depth).str_repeat('<h1>a</h1>', 300).str_repeat('</div>', $depth);
            $start = $cpu();
            Papyrus::html($body)->tableOfContents()->render();

            return $cpu() - $start;
        };
        $seconds(0);
        $flat = $deep = INF;
        // Alternating, so that a machine that slows down does not favour one.
        for ($i = 0; $i < 3; $i++) {
            $flat = min($flat, $seconds(0));
            $deep = min($deep, $seconds(190));
        }

        self::assertLessThan(2.2 * $flat, $deep);
    }

    #[Test]
    public function a_table_of_contents_has_a_limit(): void
    {
        $result = Papyrus::html(str_repeat('<h1>x</h1>', 20))->limits(new Limits(maxTocEntries: 5))->tableOfContents()->render();

        self::assertStringContainsString('Limits::$maxTocEntries', implode("\n", $result->warnings()));
    }

    private static function render(string $html, Limits $limits = new Limits): PdfResult
    {
        return Papyrus::html($html)->limits($limits)->render();
    }
}
