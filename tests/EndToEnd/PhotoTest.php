<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Document;
use Papyrus\Tests\Visual\Raster;
use Papyrus\Tests\Visual\RequiresRenderer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** What a viewer shows of turned and CMYK pictures. */
final class PhotoTest extends TestCase
{
    use RequiresRenderer;

    private const string STYLE = '<style>@page { size: 96px 96px; margin: 0 } body { margin: 0 } img { display: block }</style>';

    /** The colours at the given CSS pixels of the first page, as the letters of the fixture's quarters. */
    private static function colours(string $html, int ...$at): string
    {
        $page = Raster::pages((new Document(self::STYLE.$html))->render()->bytes())[0];
        $found = '';
        foreach (array_chunk($at, 2) as [$x, $y]) {
            // The raster's resolution differs from 96 dpi.
            $offset = 3 * ((int) ($y * $page->height / 96) * $page->width + (int) ($x * $page->width / 96));
            [$r, $g, $b] = [ord($page->rgb[$offset]), ord($page->rgb[$offset + 1]), ord($page->rgb[$offset + 2])];
            $found .= match (true) {
                $r > 150 && $g > 150 && $b > 150 => 'W',
                $r > 150 && $g > 130 => 'Y',
                $r > 150 => 'R',
                $b > 150 && $g > 100 => 'C',
                $b > 150 => 'B',
                $g > 100 => 'G',
                default => 'K',
            };
        }

        return $found;
    }

    #[Test]
    public function allEightOrientationsStandAsInABrowser(): void
    {
        // Stored: red and green above blue and yellow. What Chromium shows, row by row.
        $shown = [1 => 'RGBY', 'GRYB', 'YBGR', 'BYRG', 'RBGY', 'BRYG', 'YGBR', 'GYRB'];
        foreach ($shown as $orientation => $quarters) {
            [$w, $h] = $orientation >= 5 ? [32, 48] : [48, 32];
            $img = '<img src="'.Photos::uri(Photos::jpeg($orientation)).'">';
            $this->assertSame($quarters, self::colours($img, $w >> 2, $h >> 2, $w * 3 >> 2, $h >> 2, $w >> 2, $h * 3 >> 2, $w * 3 >> 2, $h * 3 >> 2), "Orientation $orientation");
            // Nothing is drawn outside the upright picture.
            $this->assertSame('WW', self::colours($img, $w + 4, 4, 4, $h + 4), "Orientation $orientation");
        }
    }

    #[Test]
    public function cmykPicturesShowTheirColoursHoweverTheyWereWritten(): void
    {
        foreach (['Adobe' => Photos::CMYK_ADOBE, 'no marker' => Photos::CMYK_BARE, 'YCCK' => Photos::YCCK] as $name => $base64) {
            // Cyan and red above a dark grey and white, which is nearly black when read the other way.
            $this->assertSame('CRKW', self::colours('<img src="data:image/jpeg;base64,'.$base64.'">', 12, 8, 36, 8, 12, 24, 36, 24), $name);
        }
    }
}
