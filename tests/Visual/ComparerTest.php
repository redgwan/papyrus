<?php

declare(strict_types=1);

namespace Papyrus\Tests\Visual;

use Papyrus\Papyrus;
use Papyrus\Tests\EndToEnd\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Shows on a small page what the comparison catches and what it lets through. */
final class ComparerTest extends TestCase
{
    use RequiresRenderer;

    private const string HTML = <<<'HTML'
        <!DOCTYPE html>
        <html lang="en"><head><meta charset="utf-8"><title>Sample</title><style>
          @page { size: A6; margin: 8mm; background: url(chart.png) center bottom / 40mm 20mm no-repeat }
          body { margin: 0; font-size: 10pt; line-height: 1.4; color: #222222 }
          h1 { margin: 0; font-size: 20pt; color: #0b5d4e }
          p { margin: 4pt 0 }
          .rule { border-bottom: 1px solid #dddddd }
          .tint { background-color: #eef2ff }
        </style></head><body>
        <h1>Sample page</h1>
        <p class="rule">Harbour Lane Bindery, 7 Quay Street</p>
        <p>Case binding with a cloth spine, 40 copies, 34.00</p>
        <p class="tint">গ্রন্থাগারের অভ্যর্থনা কক্ষ থেকে প্রশিক্ষণ</p>
        </body></html>
        HTML;

    /** @var array<string, Page> */
    private static array $pages = [];

    /** @return iterable<string, array{string, string}> a text of the sample and what replaces it */
    public static function changes(): iterable
    {
        yield 'one line moved right by 1px' => ['<p>Case', '<p style="padding-left: 1px">Case'];
        yield 'everything moved down by 1px' => ['<h1>', '<div style="height: 1px"></div><h1>'];
        yield 'one wrong glyph' => ['40 copies', '40 copies.'];
        yield 'one missing glyph' => ['cloth spine', 'cloth spne'];
        yield 'a Bangla conjunct that does not join' => ['কক্ষ', "কক্\u{200C}ষ"];
        yield 'text a little lighter' => ['color: #222222', 'color: #2a2a2a'];
        yield 'heading a slightly different colour' => ['#0b5d4e', '#0b555e'];
        yield 'a faint 1px border gone' => ['#dddddd', 'transparent'];
        yield 'a faint background gone' => ['#eef2ff', 'transparent'];
        yield 'a background image gone' => ['url(chart.png) center bottom / 40mm 20mm no-repeat', 'none'];
    }

    #[DataProvider('changes')]
    public function testCatches(string $search, string $replace): void
    {
        self::assertStringContainsString($search, self::HTML);

        self::assertNotNull(Comparer::compare(self::page(self::HTML), self::page(str_replace($search, $replace, self::HTML))));
    }

    /** @return iterable<string, array{string}> ways to draw as another renderer might */
    public static function renderers(): iterable
    {
        yield 'text without anti-aliasing' => ['-aa no'];
        yield 'shapes without anti-aliasing' => ['-aaVector no'];
        yield 'neither' => ['-aa no -aaVector no'];
        yield 'thin lines widened' => ['-thinlinemode shape'];
    }

    #[DataProvider('renderers')]
    public function testAccepts(string $options): void
    {
        self::assertNull(Comparer::compare(self::page(self::HTML), self::page(self::HTML, $options)));
    }

    public function testAllowsAFewStrayPixelsButNoMore(): void
    {
        $page = static fn (int $black): Page => new Page(10, 10, str_repeat("\0", $black * 3).str_repeat("\xFF", (100 - $black) * 3));

        self::assertNull(Comparer::compare($page(0), $page(Comparer::PIXEL_ALLOWANCE)));
        self::assertNotNull(Comparer::compare($page(0), $page(Comparer::PIXEL_ALLOWANCE + 1)));
    }

    public function testAcceptsFaintPixelNoiseButNotAnotherPageSize(): void
    {
        $page = static fn (int $grey): Page => new Page(10, 10, str_repeat(chr($grey), 300));

        self::assertNull(Comparer::compare($page(200), $page(200 - Comparer::PIXEL_TOLERANCE)));
        self::assertNotNull(Comparer::compare($page(200), new Page(10, 9, str_repeat(chr(200), 270))));
    }

    private static function page(string $html, string $options = ''): Page
    {
        return self::$pages[$options.$html] ??= Raster::pages(
            Papyrus::html($html, Fixtures::DIRECTORY)->created(new \DateTimeImmutable('2025-01-01T00:00:00Z'))->render()->bytes(),
            $options,
        )[0];
    }
}
