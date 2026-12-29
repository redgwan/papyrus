<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Papyrus;
use PHPUnit\Framework\TestCase;

/** Tables as they come out in the PDF. */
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
}
