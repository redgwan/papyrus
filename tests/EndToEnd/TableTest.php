<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Papyrus;
use PHPUnit\Framework\TestCase;

/** Tables, and boxes with very high edges, as they come out in the PDF. */
final class TableTest extends TestCase
{
    public function testARepeatedHeaderHasOneBookmarkAndOneDestination(): void
    {
        $header = '<thead><tr><th><h2 id="top">Head</h2></th></tr></thead>';
        $rows = str_repeat('<tr><td>x</td></tr>', 200);
        foreach (["<table>$header$rows</table>", "<table><tr><td><table>$header$rows</table></td></tr></table>"] as $html) {
            $result = Papyrus::html("$html<p><a href=\"#top\">up</a></p>")->render();

            self::assertGreaterThan(3, $result->pageCount());
            self::assertSame(['Head'], PdfInspector::outline($result->bytes()));
            self::assertCount(1, array_keys(PdfInspector::destinations($result->bytes()), 'top', true));
        }
    }

    public function testAListNumberStaysWithItsFirstLine(): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
        $css = '<style>@page { size: 300px 100px; margin: 0 } body, ol { margin: 0 }</style>';
        $items = ['<li style="padding-top: 95px">x</li>', '<li><div style="padding-top: 95px">x</div></li>', '<li style="padding-top: 500px">x</li>'];
        foreach ($items as $item) {
            $pages = PdfInspector::pages(Papyrus::html("$css<ol>$item<li>y</li></ol>")->render()->bytes());

            self::assertSame([[], ['x', '1.', 'y', '2.']], array_map(static fn (array $page): array => array_column($page['words'], 'text'), $pages), $item);
        }
    }
}
