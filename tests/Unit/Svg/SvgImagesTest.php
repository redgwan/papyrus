<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Svg;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Paint\BeginGroup;
use Papyrus\Paint\BeginPathClip;
use Papyrus\Paint\Drawing;
use Papyrus\Paint\DrawPath;
use Papyrus\Paint\Image;
use Papyrus\Paint\Matrix;
use Papyrus\Paint\PathGradient;
use Papyrus\Style\Color;
use Papyrus\Svg\SvgImages;
use Papyrus\Svg\Values;
use Papyrus\Tests\Unit\Layout\FakeFonts;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** What an SVG file becomes: the commands of a drawing and the warnings. */
final class SvgImagesTest extends TestCase
{
    private Warnings $warnings;

    /** @var list<string> */
    private array $refused = [];

    /** @param list<float> $expected */
    #[Test]
    #[TestWith(['translate(10 20) scale(2)', [2.0, 0.0, 0.0, 2.0, 10.0, 20.0]])]
    #[TestWith(['matrix(1,2,3,4,5,6)', [1.0, 2.0, 3.0, 4.0, 5.0, 6.0]])]
    #[TestWith(['rotate(90 10 0)', [0.0, 1.0, -1.0, 0.0, 10.0, -10.0]])]
    #[TestWith(['skewX(45)', [1.0, 0.0, 1.0, 1.0, 0.0, 0.0]])]
    public function transforms_are_applied_left_to_right(string $list, array $expected): void
    {
        $m = Values::transform($list) ?? new Matrix();
        self::assertEqualsWithDelta($expected, [$m->a, $m->b, $m->c, $m->d, $m->e, $m->f], 1e-9);
    }

    #[Test]
    public function size_and_proportions_come_from_width_height_and_view_box(): void
    {
        $sizes = [];
        foreach (['width="40" height="1in"', 'viewBox="0 0 20 10"', 'width="60" viewBox="0 0 20 10"', ''] as $attributes) {
            $image = $this->image('<rect width="1" height="1"/>', $attributes);
            $sizes[] = [$image->width, $image->height];
        }
        self::assertSame([[40, 96], [300, 150], [60, 30], [300, 150]], $sizes);
    }

    #[Test]
    public function preserve_aspect_ratio_places_the_view_box(): void
    {
        $drawing = $this->drawing('', 'viewBox="0 0 10 10" preserveAspectRatio="xMaxYMin slice"');
        self::assertSame([[1.0, 0.0], true], [$drawing->align, $drawing->slice]);
        self::assertNull($this->drawing('', 'viewBox="0 0 10 10" preserveAspectRatio="none"')->align);

        $m = Drawing::fit([0.0, 0.0, 10.0, 10.0], 0.0, 0.0, 40.0, 20.0, [0.5, 0.5], false);
        self::assertSame([2.0, 2.0, 10.0, 0.0], [$m->a, $m->d, $m->e, $m->f]);
    }

    #[Test]
    public function shapes_take_attributes_style_sheets_and_style_in_that_order(): void
    {
        $paths = $this->paths('<style>rect { fill: #00f; stroke: #000 } .g { fill: #0f0 } #c { fill: #ff0 }</style>'
            .'<rect width="1" height="1" fill="#f00"/><rect class="g" width="1" height="1"/>'
            .'<rect id="c" class="g" width="1" height="1"/><rect class="g" width="1" height="1" style="fill: #f0f"/>'
            .'<g fill="#123456" color="#654321"><circle r="1"/><circle r="1" fill="currentColor"/></g>');

        self::assertEquals(
            array_map(self::color(...), ['#00f', '#0f0', '#ff0', '#f0f', '#123456', '#654321']),
            array_column($paths, 'fill'),
        );
    }

    #[Test]
    public function strokes_keep_their_properties_and_a_width_of_zero_draws_none(): void
    {
        [$first, $second] = $this->paths('<path d="M0 0H9" stroke="#000" stroke-width="3" stroke-linecap="round" stroke-linejoin="bevel"'
            .' stroke-dasharray="4 2 1" stroke-dashoffset="1" fill="none"/><rect width="2" height="2" stroke="#000" stroke-width="0"/>');

        self::assertSame([3.0, 1, 2, [4.0, 2.0, 1.0, 4.0, 2.0, 1.0], 1.0], [$first->width, $first->cap, $first->join, $first->dash, $first->dashOffset]);
        self::assertNull($second->stroke);
    }

    #[Test]
    public function use_and_symbol_draw_a_part_of_the_document_again(): void
    {
        $paths = $this->paths('<defs><rect id="r" width="2" height="2"/></defs><use href="#r" x="5"/><use xlink:href="#r" y="7" fill="#f00"/>'
            .'<symbol id="s" viewBox="0 0 4 4"><circle r="1"/></symbol><use href="#s" width="8" height="8"/>');

        self::assertCount(3, $paths);
        self::assertSame([5.0, 0.0], [$paths[0]->matrix->e, $paths[0]->matrix->f]);
        self::assertSame([0.0, 7.0], [$paths[1]->matrix->e, $paths[1]->matrix->f]);
        self::assertEquals(self::color('#f00'), $paths[1]->fill);
        self::assertSame(2.0, $paths[2]->matrix->a);
        self::assertSame([], $this->warnings->all());
    }

    #[Test]
    public function gradients_follow_href_and_take_units_and_transform(): void
    {
        [$path] = $this->paths('<linearGradient id="base"><stop offset="0" stop-color="#f00"/><stop offset="1" stop-color="#00f"/></linearGradient>'
            .'<linearGradient id="turned" href="#base" gradientUnits="userSpaceOnUse" x2="10" gradientTransform="translate(3)"/>'
            .'<rect width="10" height="10" fill="url(#turned)"/>');

        self::assertInstanceOf(PathGradient::class, $path->fill);
        self::assertSame(3.0, $path->fill->matrix->e);
    }

    #[Test]
    public function a_gradient_without_stops_paints_nothing_and_one_stop_is_a_colour(): void
    {
        [$one] = $this->paths('<linearGradient id="a"><stop stop-color="#0f0"/></linearGradient><linearGradient id="b"/>'
            .'<rect width="1" height="1" fill="url(#a)"/><rect width="1" height="1" fill="url(#b)"/>') + [null];

        self::assertEquals(self::color('#0f0'), $one?->fill);
    }

    #[Test]
    public function clip_paths_and_group_opacity_wrap_what_they_apply_to(): void
    {
        $commands = $this->drawing('<clipPath id="c"><circle r="5"/></clipPath><g clip-path="url(#c)" opacity="0.5">'
            .'<rect width="1" height="1"/><rect width="2" height="2"/></g>')->commands;
        $kinds = array_map(static fn (object $c): string => $c::class, $commands);

        self::assertContains(BeginPathClip::class, $kinds);
        self::assertContains(BeginGroup::class, $kinds);
    }

    #[Test]
    #[TestWith(['<g id="a"><use href="#a"/></g>', 'refers to itself'])]
    #[TestWith(['<linearGradient id="a" href="#b"/><linearGradient id="b" href="#a"/><rect width="1" height="1" fill="url(#a)"/>', 'circle'])]
    #[TestWith(['<clipPath id="a" clip-path="url(#a)"><rect width="1" height="1"/></clipPath><rect width="1" height="1" clip-path="url(#a)"/>', 'circle'])]
    #[TestWith(['<filter id="f"/><rect width="1" height="1" filter="url(#f)"/>', 'filter'])]
    #[TestWith(['<mask id="m"/><rect width="1" height="1" mask="url(#m)"/>', 'mask'])]
    #[TestWith(['<path d="M0 0H1" vector-effect="non-scaling-stroke"/>', 'vector-effect'])]
    #[TestWith(['<text letter-spacing="3">x</text>', 'letter-spacing'])]
    #[TestWith(['<script>x</script>', 'script'])]
    #[TestWith(['<foreignObject/>', 'foreignObject'])]
    #[TestWith(['<rect width="1" height="1"><animate/></rect>', 'animat'])]
    #[TestWith(['<text><textPath href="#a">x</textPath></text>', 'textPath'])]
    #[TestWith(['<use href="other.svg#a"/>', 'external'])]
    #[TestWith(['<image href="/etc/passwd" width="1" height="1"/>', 'data:'])]
    public function what_is_not_drawn_says_so(string $body, string $word): void
    {
        $this->drawing($body);

        self::assertStringContainsStringIgnoringCase($word, implode("\n", $this->warnings->all()));
    }

    #[Test]
    public function a_doctype_declares_nothing(): void
    {
        $image = $this->load('<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]>'
            .'<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><text y="9">a&x;b</text></svg>');

        self::assertNotNull($image);
        self::assertStringContainsString('entities', implode("\n", $this->warnings->all()));
    }

    #[Test]
    #[TestWith(['<svg><rect</svg>'])]
    #[TestWith(['<svg>'])]
    #[TestWith(['<svg a="1></svg>'])]
    #[TestWith(['<svg><!-- </svg>'])]
    #[TestWith(['<html/>'])]
    public function a_broken_file_is_refused(string $xml): void
    {
        self::assertNull($this->load($xml));
        self::assertCount(1, $this->refused);
    }

    #[Test]
    public function uses_count_as_elements(): void
    {
        $body = '<g id="l0"><rect width="1" height="1"/></g>';
        for ($i = 1; $i <= 8; $i++) {
            $body .= "<g id=\"l$i\">".str_repeat('<use href="#l'.($i - 1).'"/>', 10).'</g>';
        }

        self::assertNull($this->load('<svg xmlns="http://www.w3.org/2000/svg"><use href="#l8"/><defs>'.$body.'</defs></svg>', new Limits(maxSvgElements: 1000)));
        self::assertStringContainsString('maxSvgElements', $this->refused[0]);
    }

    private static function color(string $text): Color
    {
        return Values::color($text, new Color(0.0, 0.0, 0.0)) ?? throw new \LogicException($text);
    }

    /** @return list<DrawPath> */
    private function paths(string $body): array
    {
        return array_values(array_filter($this->drawing($body)->commands, static fn (object $c): bool => $c instanceof DrawPath));
    }

    private function drawing(string $body, string $attributes = 'width="100" height="100"'): Drawing
    {
        return $this->image($body, $attributes)->drawing ?? throw new \LogicException('No drawing');
    }

    private function image(string $body, string $attributes): Image
    {
        return $this->load("<svg xmlns=\"http://www.w3.org/2000/svg\" xmlns:xlink=\"http://www.w3.org/1999/xlink\" $attributes>$body</svg>")
            ?? throw new \LogicException(implode("\n", $this->refused));
    }

    private function load(string $xml, Limits $limits = new Limits()): ?Image
    {
        $this->warnings = new Warnings();
        $this->refused = [];
        $images = new SvgImages(new FakeFonts(), static fn (): ?Image => null, $this->warnings, $limits);

        return $images->file($xml, function (string $reason): void {
            $this->refused[] = $reason;
        });
    }
}
