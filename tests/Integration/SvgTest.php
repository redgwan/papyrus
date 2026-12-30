<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Papyrus;
use Papyrus\PdfResult;
use Papyrus\Tests\EndToEnd\PdfInspector;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** SVG from HTML to PDF. */
final class SvgTest extends TestCase
{
    private const string ICON = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20"><circle cx="10" cy="10" r="8"/></svg>';

    #[Test]
    public function text_in_an_svg_is_real_text(): void
    {
        $result = self::render('<svg width="300" height="60"><text x="10" y="20">Hello <tspan font-weight="bold">vector</tspan> world</text>'
            .'<text x="10" y="50">שלום עולם</text></svg>');

        self::assertSame([], $result->warnings());
        if (! PdfInspector::has('pdftotext') || ! PdfInspector::has('qpdf')) {
            self::markTestSkipped('Needs pdftotext and qpdf');
        }
        $file = (string) tempnam(sys_get_temp_dir(), 'svg');
        file_put_contents($file, $result->bytes());
        $words = (string) shell_exec('pdftotext '.escapeshellarg($file).' -');
        unlink($file);
        foreach (['Hello', 'vector', 'world', 'שלום', 'עולם'] as $word) {
            self::assertStringContainsString($word, $words);
        }
        self::assertSame('', PdfInspector::check($result->bytes()));
    }

    #[Test]
    public function img_takes_data_urls_in_base64_and_percent_encoding_and_files(): void
    {
        $folder = sys_get_temp_dir().'/papyrus-svg-'.bin2hex(random_bytes(6));
        mkdir($folder);
        file_put_contents("$folder/icon.svg", self::ICON);
        try {
            foreach (['data:image/svg+xml;base64,'.base64_encode(self::ICON), 'data:image/svg+xml,'.rawurlencode(self::ICON), 'icon.svg'] as $source) {
                file_put_contents("$folder/page.html", "<p><img src=\"$source\" alt=\"Dot\"></p>");
                $result = Papyrus::file("$folder/page.html")->render();
                self::assertSame([], $result->warnings(), $source);
                self::assertSame(1, self::forms($result), $source);
            }
        } finally {
            array_map(unlink(...), glob("$folder/*") ?: []);
            rmdir($folder);
        }
    }

    #[Test]
    public function equal_pictures_are_stored_once(): void
    {
        $image = '<img src="data:image/svg+xml,'.rawurlencode(self::ICON).'">';
        $result = self::render('<style>@page { @top-center { content: element(h) } } .h { position: running(h) }</style>'
            .'<div class="h">'.$image.'</div><svg style="display:none"><symbol id="i"><rect width="5" height="5"/></symbol></svg>'
            .'<table>'.str_repeat('<tr><td><svg width="10" height="10"><use href="#i"/></svg></td><td>'.$image.'</td></tr>', 200).'</table>');

        // The icon, the sprite's use and the empty drawing of the sprite itself are all there is.
        self::assertLessThanOrEqual(3, self::forms($result));
        self::assertGreaterThan(1, $result->pageCount());
    }

    #[Test]
    public function alternative_text_and_links_work_as_for_images(): void
    {
        $result = self::render('<a href="https://example.org/"><svg width="10" height="10"><rect width="9" height="9"/></svg></a>'
            .'<img src="data:image/svg+xml,%3Csvg%3E" alt="Nothing here">');

        self::assertStringContainsString('https://example.org/', $result->bytes());
        self::assertStringContainsString('corrupt SVG', implode("\n", $result->warnings()));
    }

    #[Test]
    public function inline_svg_takes_color_and_page_styles(): void
    {
        $result = self::render('<style>p { color: #ff0000 } .dot { stroke: #0000ff }</style>'
            .'<p><svg width="20" height="20"><circle class="dot" cx="10" cy="10" r="8" fill="currentColor"/></svg></p>');
        $content = self::content($result);

        self::assertStringContainsString('1 0 0 rg', $content);
        self::assertStringContainsString('0 0 1 RG', $content);
    }

    #[Test]
    public function a_view_box_alone_fills_the_width_and_a_background_is_made_to_fit(): void
    {
        $svg = 'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 5"><rect width="10" height="5"/></svg>');
        $result = self::render("<div style=\"width: 200px\"><img src=\"$svg\"></div>"
            ."<div style=\"width: 300px; height: 20px; background: url('$svg') no-repeat\"></div>");

        // 200 px are 150 points; a background 20 px high is 40 px wide, 30 points.
        preg_match_all('~([\d.]+) 0 0 -?[\d.]+ [\d.]+ [\d.]+ cm\n/Svg~', self::content($result), $matches);
        self::assertSame([], $result->warnings());
        self::assertCount(2, $matches[1]);
    }

    #[Test]
    public function a_background_without_size_or_proportions_covers_its_area(): void
    {
        $svg = 'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>');
        $result = self::render("<div style=\"width: 400px; height: 40px; background: url('$svg') no-repeat\"></div>");

        // 400 x 40 px are 300 x 30 points.
        self::assertStringContainsString(" 300 30 re W n", self::content($result));
    }

    #[Test]
    public function the_attributes_of_an_inline_root_count_once(): void
    {
        $result = self::render('<svg width="40" height="40" color="#ff0000" opacity="0.5" font-size="30">'
            .'<rect width="5" height="5" fill="currentColor"/><text y="30">a</text></svg>');
        $content = self::content($result);

        self::assertStringContainsString('1 0 0 rg', $content);
        self::assertStringContainsString(' 22.5 Tf', $content);
        self::assertStringContainsString('/ca 0.5', $result->bytes());
        self::assertStringNotContainsString('/ca 0.25', $result->bytes());
    }

    #[Test]
    #[TestWith(['display="none"'])]
    #[TestWith(['visibility="hidden"'])]
    public function an_inline_root_can_be_hidden_by_an_attribute(string $attribute): void
    {
        $result = self::render("<svg width=\"40\" height=\"40\" $attribute><rect width=\"5\" height=\"5\" fill=\"#ff0000\"/></svg>");

        self::assertStringNotContainsString('1 0 0 rg', self::content($result));
    }

    #[Test]
    public function transform_and_clip_path_of_an_inline_root_apply(): void
    {
        $plain = '<svg width="40" height="40"><clipPath id="c"><circle r="9"/></clipPath><rect width="5" height="5"/></svg>';
        $changed = str_replace('<svg ', '<svg transform="translate(20 0)" clip-path="url(#c)" ', $plain);

        $content = self::content(self::render($changed));

        self::assertStringContainsString('1 0 0 1 15 0 cm', $content);
        self::assertMatchesRegularExpression('~ c\nh\nW n\n~', $content);
        self::assertStringNotContainsString('1 0 0 1 15 0 cm', self::content(self::render($plain)));
    }

    #[Test]
    public function equal_inline_svg_is_drawn_again_for_another_color_or_font(): void
    {
        $icon = '<svg width="20" height="20"><rect width="5" height="5" fill="currentColor"/><text y="9">a</text></svg>';

        foreach (['color: #ff0000' => 2, 'font-size: 30px' => 2, 'margin: 0' => 1] as $style => $forms) {
            self::assertSame($forms, self::forms(self::render("<div>$icon</div><div style=\"$style\">$icon</div>")), $style);
        }
    }

    #[Test]
    public function a_stroke_that_lets_the_fill_through_is_painted_after_it(): void
    {
        $content = self::content(self::render('<svg width="20" height="20"><rect width="9" height="9" fill="#f00" stroke="#00f" stroke-opacity="0.5"/></svg>'));

        self::assertMatchesRegularExpression('~\nf\n(?:[^\n]+\n)+S\n~', $content);
        self::assertStringNotContainsString("\nB\n", $content);
    }

    #[Test]
    #[TestWith(['font-size="10 px"', 'font-size'])]
    #[TestWith(['opacity="x"', 'opacity'])]
    #[TestWith(['transform="foo"', 'transform'])]
    public function an_attribute_of_an_inline_root_that_cannot_be_read_is_reported(string $attribute, string $name): void
    {
        $result = self::render("<svg width=\"40\" height=\"40\" $attribute><rect width=\"5\" height=\"5\"/></svg>");

        self::assertStringContainsString("invalid value for \"$name\"", implode("\n", $result->warnings()));
    }

    #[Test]
    public function children_of_a_hidden_inline_root_may_show_themselves(): void
    {
        $result = self::render('<svg width="40" height="40" visibility="hidden"><rect width="5" height="5" fill="#ff0000" visibility="visible"/></svg>');

        self::assertStringContainsString('1 0 0 rg', self::content($result));
    }

    #[Test]
    public function percentages_of_inline_svg_are_of_its_css_content_width(): void
    {
        $result = self::render('<svg width="100" height="50" style="width: 200px; padding: 0 10px; box-sizing: border-box">'
            .'<rect width="100%" height="10"/></svg>');

        self::assertStringContainsString("0 0 m\n180 0 l\n", self::content($result));
    }

    #[Test]
    public function documents_without_svg_have_no_forms(): void
    {
        self::assertSame(0, self::forms(self::render('<p>text</p>')));
    }

    private static function forms(PdfResult $result): int
    {
        return (int) preg_match_all('~/Subtype /Form\b~', $result->bytes());
    }

    /** Everything the streams of a PDF hold, unpacked. */
    private static function content(PdfResult $result): string
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $result->bytes(), $matches);

        return implode("\n", array_map(static function (string $data): string {
            $plain = @gzuncompress($data);

            return $plain === false ? $data : $plain;
        }, $matches[1]));
    }

    private static function render(string $html): PdfResult
    {
        return Papyrus::html($html)->render();
    }
}
