<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Limits;
use Papyrus\Papyrus;
use Papyrus\PapyrusException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Page rules and names made to use up time or memory, or to leave no room on a page. */
final class NamedPagesHostileTest extends TestCase
{
    /** @return iterable<string, array{string, int|null, string}> HTML, pages (null for an exception), and part of a warning or message */
    public static function documents(): iterable
    {
        $each = static fn (int $count, string $text): string => implode('', array_map(static fn (int $i): string => str_replace('#', (string) $i, $text), range(1, $count)));
        yield 'a rule and a name for every page' => ['<style>'.$each(2000, '@page n# { margin: #px; @top-center { content: "n#" } }').'</style>'.$each(1000, '<p style="page:n#">x'), 1000, 'leave no room'];
        yield 'very many :nth()' => ['<style>'.$each(5000, '@page :nth(#n) { margin-top: 1px }').'</style>'.$each(30, '<p style="break-before:page">x'), 30, ''];
        yield 'a new name on every row' => ['<table>'.$each(800, '<tr style="page:n#"><td>x').'</table>', 800, ''];
        yield 'names inside names' => [$each(140, '<div style="page:n#">').'x', 1, ''];
        yield 'blank pages count as pages' => [$each(100, '<p style="break-before:right">x'), null, 'Limits::$maxPages'];
        yield 'a page of one pixel after a large one' => ['<style>@page { size: 1px 1px; margin: 0 } @page :right { size: 600px 700px }</style><p>'.str_repeat('word ', 2000), 9, ''];
        yield 'sizes that are none' => ['<style>@page a { size: 0 0 } @page b { size: -1px } @page c { size: 99999999999px 1px }</style><p style="page:a">x<p style="page:b">x<p style="page:c">x', 3, 'invalid value for @page "size"'];
        yield 'margins larger than the page' => ['<style>@page a { margin: 9999px } @page b { margin: 0 9999px }</style><p style="page:a">x<p style="page:b">x', 2, 'leave no room for content'];
        yield 'a paragraph over many widths' => ['<style>@page { size: 300px 200px }'.$each(150, '@page :nth(#) { margin-left: #px }').'</style><p>'.str_repeat('some word ', 5000), 1670, ''];
        yield 'a table over many widths' => ['<style>@page { size: 400px 300px } @page :left { margin-left: 150px }</style><table>'.$each(600, '<tr><td>c#<td>t t t t t').'</table>', 120, ''];
        yield 'long lists and pseudo-classes' => ['<style>@page '.str_repeat(':first', 5000).' { margin: 0 } @page '.str_repeat('a ', 3000).'{} @page :nth('.str_repeat('9', 3000).'n) { margin: 0 } @page :nth(0n) { margin: 0 }</style>x', 1, ''];
    }

    #[Test]
    #[DataProvider('documents')]
    public function page_rules_stay_within_bounds(string $html, ?int $pages, string $message): void
    {
        $start = hrtime(true);
        memory_reset_peak_usage();
        $before = memory_get_usage();
        try {
            $result = Papyrus::html($html)->limits(new Limits(maxPages: $pages ?? 100))->render();
            self::assertSame($pages, $result->pageCount());
            self::assertStringContainsString($message, implode("\n", $result->warnings()));
        } catch (PapyrusException $e) {
            self::assertNull($pages, $e->getMessage());
            self::assertStringContainsString($message, $e->getMessage());
        }
        self::assertLessThan(60, (hrtime(true) - $start) / 1e9);
        self::assertLessThan(80 << 20, memory_get_peak_usage() - $before);
    }
}
