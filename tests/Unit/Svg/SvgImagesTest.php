<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Svg;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Paint\BeginGroup;
use Papyrus\Paint\BeginPathClip;
use Papyrus\Paint\Drawing;
use Papyrus\Paint\DrawPath;
use Papyrus\Paint\DrawText;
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
    #[TestWith(['<defs><g><script>x</script></g></defs>', 'script'])]
    #[TestWith(['<linearGradient><stop><animate/></stop></linearGradient>', 'animation'])]
    #[TestWith(['<text baseline-shift="super">x</text>', 'baseline-shift'])]
    #[TestWith(['<text alignment-baseline="middle">x</text>', 'alignment-baseline'])]
    #[TestWith(['<text writing-mode="tb">x</text>', 'writing-mode'])]
    #[TestWith(['<text style="font-variant: small-caps">x</text>', 'font-variant'])]
    #[TestWith(['<text font-stretch="condensed">x</text>', 'font-stretch'])]
    #[TestWith(['<text text-transform="uppercase">x</text>', 'text-transform'])]
    #[TestWith(['<text style="text-decoration-line: underline">x</text>', 'text-decoration-line'])]
    #[TestWith(['<rect width="1" height="1" style="mix-blend-mode: multiply"/>', 'mix-blend-mode'])]
    #[TestWith(['<g style="isolation: isolate"/>', 'isolation'])]
    #[TestWith(['<style>rect { width: 5px }</style><rect height="1"/>', '"width" set in CSS'])]
    #[TestWith(['<rect style="height: 5px" width="1"/>', '"height" set in CSS'])]
    #[TestWith(['<rect style="rx: 5px" width="1" height="1"/>', '"rx" set in CSS'])]
    #[TestWith(['<rect width="calc(1px + 1px)" height="1"/>', 'invalid value for "width"'])]
    #[TestWith(['<circle r="10vw"/>', 'invalid value for "r"'])]
    #[TestWith(['<text x="abc">x</text>', 'invalid value for "x"'])]
    #[TestWith(['<switch><g systemLanguage="de"/><g/></switch>', 'systemLanguage'])]
    #[TestWith(['<clipPath id="c"><rect width="2" height="2" clip-rule="evenodd"/><rect width="1" height="1"/></clipPath><rect width="1" height="1" clip-path="url(#c)"/>', 'clip-rule'])]
    #[TestWith(['<svg><svg><svg><svg><svg><svg><svg><rect width="1" height="1"/></svg></svg></svg></svg></svg></svg></svg>', 'not clipped'])]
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

    #[Test]
    public function a_picture_with_a_size_and_no_view_box_is_scaled_with_its_box(): void
    {
        $drawing = $this->drawing('<rect width="100" height="50"/>', 'width="100" height="50"');

        self::assertSame([0.0, 0.0, 100.0, 50.0], $drawing->viewBox);
        self::assertNull($drawing->align);
    }

    #[Test]
    #[TestWith(['<style>text { font: italic bold 20px serif }</style><text>x</text>'])]
    #[TestWith(['<text style="font: 20px serif">x</text>'])]
    #[TestWith(['<g style="font: 20px serif"><text>x</text></g>'])]
    public function the_font_shorthand_is_read(string $body): void
    {
        self::assertSame(20.0, $this->texts($body)[0]->size);
    }

    #[Test]
    public function gradient_stops_take_current_color_and_inherit_from_the_gradient_and_what_holds_it(): void
    {
        [$path] = $this->paths('<g color="#f00"><linearGradient id="a" style="stop-color: #0f0"><stop stop-color="currentColor"/>'
            .'<stop offset="1" stop-color="inherit"/></linearGradient></g><rect width="1" height="1" fill="url(#a)" color="#00f"/>');

        self::assertInstanceOf(PathGradient::class, $path->fill);
        self::assertEquals([self::color('#f00'), self::color('#0f0')], [$path->fill->gradient->segments[0][2], $path->fill->gradient->segments[0][3]]);
    }

    #[Test]
    public function opacity_can_be_inherited(): void
    {
        [$path] = $this->paths('<g opacity="0.5"><rect width="1" height="1" opacity="inherit"/></g>');

        self::assertEqualsWithDelta(0.5, $path->fill instanceof Color ? $path->fill->alpha : 0.0, 0.001);
    }

    #[Test]
    public function a_view_box_far_from_the_origin_is_drawn_at_the_start_of_the_form(): void
    {
        $drawing = $this->drawing('<rect x="500000" y="300000" width="200" height="200"/>', 'viewBox="500000 300000 200 200"');
        [$path] = array_values(array_filter($drawing->commands, static fn (object $c): bool => $c instanceof DrawPath));

        self::assertSame([0.0, 0.0, 200.0, 200.0], $drawing->viewBox);
        self::assertEqualsWithDelta([0.0, 0.0], $path->matrix->apply(500000.0, 300000.0), 1e-6);
    }

    #[Test]
    public function a_style_element_for_the_screen_is_not_applied(): void
    {
        [$path] = $this->paths('<style media="screen">rect { fill: #f00 }</style><style media="print">rect { stroke: #0f0 }</style><rect width="1" height="1"/>');

        self::assertEquals([self::color('#000'), self::color('#0f0')], [$path->fill, $path->stroke]);
    }

    #[Test]
    public function a_nested_svg_may_let_its_content_overflow(): void
    {
        foreach (['overflow="visible"' => 0, 'style="overflow: visible"' => 0, '' => 1] as $attribute => $clips) {
            $commands = $this->drawing("<svg width=\"5\" height=\"5\" $attribute><rect width=\"9\" height=\"9\"/></svg>")->commands;
            self::assertCount($clips, array_filter($commands, static fn (object $c): bool => $c instanceof BeginPathClip), $attribute);
        }
    }

    #[Test]
    public function use_keeps_the_position_of_the_svg_it_shows(): void
    {
        [$path] = $this->paths('<defs><svg id="v" x="10" y="20" width="50" height="50"><rect width="5" height="5"/></svg></defs><use href="#v" x="100"/>');

        self::assertSame([110.0, 20.0], [$path->matrix->e, $path->matrix->f]);
    }

    #[Test]
    #[TestWith(['<symbol id="s"><rect x="10" y="10" width="20" height="20"/></symbol><use href="#s" clip-path="url(#c)"/>'])]
    #[TestWith(['<svg clip-path="url(#c)"><rect x="10" y="10" width="20" height="20"/></svg>'])]
    #[TestWith(['<g clip-path="url(#c)"><rect x="10" y="10" width="5" height="5"/><rect x="25" y="25" width="5" height="5"/></g>'])]
    public function a_box_is_that_of_the_content(string $body): void
    {
        $commands = $this->drawing('<clipPath id="c" clipPathUnits="objectBoundingBox"><rect width="1" height="1"/></clipPath>'.$body)->commands;
        $clips = array_values(array_filter($commands, static fn (object $c): bool => $c instanceof BeginPathClip && str_starts_with($c->path, '10 10 m')));

        self::assertCount(1, $clips);
        self::assertStringContainsString('30 30 l', $clips[0]->path);
    }

    #[Test]
    public function hard_stops_at_the_ends_pad_with_the_outer_colours(): void
    {
        [$path] = $this->paths('<linearGradient id="a" x1=".3" x2=".7"><stop offset="0" stop-color="#f00"/><stop offset="0" stop-color="#00f"/>'
            .'<stop offset="1" stop-color="#0f0"/><stop offset="1" stop-color="#000"/></linearGradient><rect width="9" height="9" fill="url(#a)"/>');

        self::assertInstanceOf(PathGradient::class, $path->fill);
        $segments = $path->fill->gradient->segments;
        self::assertEquals([self::color('#f00'), self::color('#000')], [$segments[0][2], $segments[count($segments) - 1][3]]);
    }

    #[Test]
    public function initial_and_values_that_change_nothing_warn_of_nothing(): void
    {
        [$path] = $this->paths('<g fill="#f00" letter-spacing="0em" style="writing-mode: lr-tb"><rect width="1" height="1" style="fill: initial"/></g>');

        self::assertEquals(self::color('#000'), $path->fill);
        self::assertSame([], $this->warnings->all());
    }

    #[Test]
    public function clip_rule_is_that_of_the_shape_in_the_clip_path(): void
    {
        $commands = $this->drawing('<clipPath id="c"><path d="M0 0H9V9z" clip-rule="evenodd"/></clipPath><rect width="1" height="1" clip-path="url(#c)"/>')->commands;
        [$clip] = array_values(array_filter($commands, static fn (object $c): bool => $c instanceof BeginPathClip));

        self::assertTrue($clip->evenOdd);
    }

    #[Test]
    public function millimetres_are_96_to_25_point_4(): void
    {
        self::assertSame(96, $this->image('', 'width="25.4mm" height="25.4mm"')->width);
    }

    #[Test]
    public function the_more_specific_rule_and_an_important_one_win(): void
    {
        [$first, $second] = $this->paths('<style>#a { fill: #f00 } .b { fill: #00f } .c { fill: #0f0 !important } #d { fill: #f00 }</style>'
            .'<rect id="a" class="b" width="1" height="1"/><rect id="d" class="c" width="1" height="1" style="fill: #00f"/>');

        self::assertEquals([self::color('#f00'), self::color('#0f0')], [$first->fill, $second->fill]);
    }

    #[Test]
    public function the_middle_baseline_moves_text_down(): void
    {
        [$plain, $middle] = $this->texts('<text y="50" font-size="100">x</text><text y="50" font-size="100" dominant-baseline="middle">x</text>');

        self::assertSame([50.0, 76.0], [$plain->y, $middle->y]);
    }

    #[Test]
    public function a_small_view_box_far_from_the_origin_is_drawn(): void
    {
        $paths = $this->paths('<rect x="500010" y="4000010" width="30" height="20"/>', 'viewBox="500000 4000000 50 37.5"');

        self::assertCount(1, $paths);
        self::assertSame([], $this->warnings->all());
    }

    #[Test]
    #[TestWith(['<path d="M20 50H380" stroke="#000" stroke-dasharray="4"/>'])]
    #[TestWith(['<polyline points="5,1 5,9 5,3" stroke="#000"/>'])]
    public function an_outline_without_area_is_not_filled(string $body): void
    {
        [$path] = $this->paths($body);

        self::assertNull($path->fill);
    }

    #[Test]
    public function a_character_reference_without_a_number_stays_as_it_is(): void
    {
        $texts = $this->texts('<text y="9">a&#;b&#xg;c&#65;</text>');

        self::assertSame('a&#;b&#xg;cA', implode('', array_map(static fn (DrawText $t): string => $t->text, $texts)));
    }

    #[Test]
    public function values_too_long_to_mean_anything_are_ignored(): void
    {
        $long = str_repeat(' ', 1000);
        $paths = $this->paths("<rect width=\"9$long\" height=\"9\"/><rect width=\"9\" height=\"9\" transform=\"{$long}scale(2)\"/>");

        self::assertCount(1, $paths);
        $warnings = implode("\n", $this->warnings->all());
        self::assertStringContainsString('"width" over 1000 bytes', $warnings);
        self::assertStringContainsString('"transform" over 1000 bytes', $warnings);
    }

    #[Test]
    public function a_rule_for_a_late_class_of_an_element_applies(): void
    {
        $classes = implode(' ', array_map(static fn (int $i): string => "c$i", range(1, 40)));
        [$path] = $this->paths("<style>.c40{fill:#ff0000}</style><rect class=\"$classes\" width=\"9\" height=\"9\"/>");

        self::assertInstanceOf(Color::class, $path->fill);
        self::assertSame(1.0, (float) $path->fill->red);
    }

    #[Test]
    public function a_foreign_object_that_a_switch_replaces_is_not_missed(): void
    {
        $this->drawing('<switch><foreignObject/><rect width="1" height="1"/></switch>');
        self::assertSame([], $this->warnings->all());

        $this->drawing('<switch><foreignObject/></switch>');
        self::assertStringContainsString('foreignObject', implode("\n", $this->warnings->all()));
    }

    #[Test]
    public function the_transform_of_a_file_turns_about_the_centre(): void
    {
        [$path] = $this->paths('<rect width="1" height="1"/>', 'width="200" height="100" viewBox="0 0 400 200" transform="rotate(180)"');

        self::assertEqualsWithDelta([400.0, 200.0], $path->matrix->apply(0.0, 0.0), 1e-6);
    }

    #[Test]
    public function a_file_of_no_visible_size_with_a_transform_still_loads(): void
    {
        $paths = $this->paths('<rect width="1" height="1"/>', 'width="1e-8" height="1e-8" viewBox="0 0 400 200" transform="rotate(9)"');

        self::assertCount(1, $paths);
    }

    #[Test]
    public function a_radial_gradient_has_no_short_stretch_at_its_focus(): void
    {
        $stops = '<stop offset="0" stop-color="#f00"/><stop offset="0" stop-color="#00f"/><stop offset="1" stop-color="#0f0"/>';
        [$point, $circle] = $this->paths("<radialGradient id=\"a\">$stops</radialGradient><radialGradient id=\"b\" fr=\"0.2\">$stops</radialGradient>"
            .'<rect width="9" height="9" fill="url(#a)"/><rect width="9" height="9" fill="url(#b)"/>');

        self::assertInstanceOf(PathGradient::class, $point->fill);
        self::assertInstanceOf(PathGradient::class, $circle->fill);
        self::assertCount(1, $point->fill->gradient->segments);
        self::assertCount(2, $circle->fill->gradient->segments);
    }

    /** @return list<DrawText> */
    private function texts(string $body): array
    {
        return array_values(array_filter($this->drawing($body)->commands, static fn (object $c): bool => $c instanceof DrawText));
    }

    /** @return list<DrawPath> */
    private function paths(string $body, string $attributes = 'width="100" height="100"'): array
    {
        return array_values(array_filter($this->drawing($body, $attributes)->commands, static fn (object $c): bool => $c instanceof DrawPath));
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
