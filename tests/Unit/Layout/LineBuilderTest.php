<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\InlineBoxArea;
use Papyrus\Layout\Line;
use Papyrus\Layout\LineBuilder;
use Papyrus\Layout\LineItem;
use Papyrus\Paint\Image;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LineBuilderTest extends TestCase
{
    private const array BASE = ['fontSize' => 10.0, 'lineHeight' => 10.0];

    /** @param array<string, mixed> $style */
    private static function box(BoxKind $kind, array $style = [], Box ...$children): Box
    {
        foreach ($style as $name => $value) {
            if (is_int($value) && preg_match('/^(margin|padding|width|height|min|max|textIndent)/', $name) === 1) {
                $style[$name] = new Length($value);
            } elseif (is_int($value) && $name !== 'fontWeight') {
                $style[$name] = (float) $value;
            }
        }
        $box = new Box($kind, new ComputedStyle(...[...self::BASE, ...$style]));
        $box->children = array_values($children);

        return $box;
    }

    /** @param array<string, mixed> $style */
    private static function text(string $text, array $style = []): Box
    {
        $box = self::box(BoxKind::Text, $style);
        $box->text = $text;

        return $box;
    }

    /** @param array<string, mixed> $style */
    private static function span(array $style, Box ...$children): Box
    {
        return self::box(BoxKind::Inline, $style, ...$children);
    }

    /** @param array<string, mixed> $style */
    private static function image(array $style = [], int $width = 20, int $height = 10): Box
    {
        $box = self::box(BoxKind::Image, $style);
        $box->image = new Image('', $width, $height);

        return $box;
    }

    private static function br(): Box
    {
        return self::box(BoxKind::LineBreak);
    }

    /**
     * @param  list<Box>|string  $content
     * @param  array<string, mixed>  $style
     * @return list<Line>
     */
    private static function lines(array|string $content, float $width = 100, array $style = []): array
    {
        $children = is_string($content) ? [self::text($content, $style)] : $content;

        return new LineBuilder(new FakeFonts)->lines(self::box(BoxKind::Block, $style, ...$children), $width);
    }

    /**
     * @param  list<Line>  $lines
     * @return list<string> Each line's item texts, separated by "|"
     */
    private static function texts(array $lines): array
    {
        return array_map(
            static fn (Line $line): string => implode('|', array_map(static fn (LineItem $item): string => $item->text, $line->items)),
            $lines,
        );
    }

    /** @return list<float> */
    private static function xs(Line $line): array
    {
        return array_map(static fn (LineItem $item): float => $item->x, $line->items);
    }

    /** @return list<array{float, float, bool, bool}> */
    private static function areas(Line $line): array
    {
        return array_map(
            static fn (InlineBoxArea $area): array => [$area->x, $area->width, $area->isFirst, $area->isLast],
            $line->boxes,
        );
    }

    #[Test]
    public function it_wraps_at_spaces_and_drops_them_at_line_ends(): void
    {
        $lines = self::lines('  aaa   bbb ccc  ', 70);

        self::assertSame(['aaa bbb', 'ccc'], self::texts($lines));
        self::assertSame(70.0, $lines[0]->items[0]->width);
        self::assertSame(30.0, $lines[1]->items[0]->width);
    }

    #[Test]
    public function it_collapses_white_space_across_elements(): void
    {
        $lines = self::lines([self::text('a '), self::span([], self::text(' ')), self::span([], self::text(' b ')), self::text(' ')]);

        self::assertSame(['a |b'], self::texts($lines));
        self::assertSame([0.0, 20.0], self::xs($lines[0]));
    }

    #[Test]
    public function it_gives_no_lines_for_white_space_or_empty_elements(): void
    {
        self::assertSame([], self::lines(" \n\t "));
        self::assertSame([], self::lines([self::text(' '), self::span(['paddingTop' => 5], self::text(' '))]));
        self::assertSame([], self::lines([]));
        self::assertCount(1, self::lines([self::span(['paddingLeft' => 5])]));
    }

    #[Test]
    public function it_keeps_no_break_spaces(): void
    {
        $lines = self::lines("\u{00A0}\u{00A0}a\u{00A0}b c", 30);

        self::assertSame(["\u{00A0}\u{00A0}a\u{00A0}b", 'c'], self::texts($lines));
    }

    /** @param list<string> $expected */
    #[Test]
    #[DataProvider('whiteSpaceModes')]
    public function it_honours_white_space(string $mode, array $expected): void
    {
        self::assertSame($expected, self::texts(self::lines("aa  bb\ncc", 40, ['whiteSpace' => $mode])));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function whiteSpaceModes(): iterable
    {
        yield 'normal' => ['normal', ['aa', 'bb', 'cc']];
        yield 'nowrap' => ['nowrap', ['aa bb cc']];
        yield 'pre' => ['pre', ['aa  bb', 'cc']];
        yield 'pre-wrap' => ['pre-wrap', ['aa', 'bb', 'cc']];
        yield 'pre-line' => ['pre-line', ['aa', 'bb', 'cc']];
    }

    #[Test]
    public function it_preserves_spaces_and_tabs(): void
    {
        self::assertSame(['  a     b', 'c       d'], self::texts(self::lines("  a  \tb\nc\td\n", 500, ['whiteSpace' => 'pre'])));
        self::assertSame(['  a'], self::texts(self::lines('  a', 100, ['whiteSpace' => 'pre-wrap'])));
        self::assertSame(['a', 'b'], self::texts(self::lines("a \n b", 100, ['whiteSpace' => 'pre-line'])));
    }

    #[Test]
    public function it_transforms_text(): void
    {
        self::assertSame(['STRASSE'], self::texts(self::lines('straße', 500, ['textTransform' => 'uppercase'])));
        self::assertSame(['abc'], self::texts(self::lines('ABC', 500, ['textTransform' => 'lowercase'])));
        $style = ['textTransform' => 'capitalize'];
        $lines = self::lines([self::text("don't st", $style), self::span([], self::text('op (me) éa', $style))], 500);
        self::assertSame(["Don't St|op (Me) Éa"], self::texts($lines));
    }

    #[Test]
    public function it_adds_letter_spacing_to_each_character(): void
    {
        $lines = self::lines('ab cd', 45, ['letterSpacing' => 2]);

        self::assertSame(['ab', 'cd'], self::texts($lines));
        self::assertSame(24.0, $lines[0]->items[0]->width);
    }

    #[Test]
    public function it_breaks_after_hyphens_but_not_before_numbers(): void
    {
        self::assertSame(['well-', 'known'], self::texts(self::lines('well-known', 60)));
        self::assertSame(['x-5000'], self::texts(self::lines('x-5000', 30)));
    }

    #[Test]
    public function it_shows_a_soft_hyphen_only_at_a_break(): void
    {
        self::assertSame(['abcdef'], self::texts(self::lines("abc\u{00AD}def", 60)));
        $lines = self::lines("abc\u{00AD}def", 50);
        self::assertSame(['abc-', 'def'], self::texts($lines));
        self::assertSame(40.0, $lines[0]->items[0]->width);
        // The hyphen must fit as well.
        self::assertSame(['a-', 'bcd-', 'ef'], self::texts(self::lines("a\u{00AD}bcd\u{00AD}ef", 40)));
    }

    #[Test]
    public function it_breaks_at_zero_width_spaces_and_between_cjk_characters(): void
    {
        self::assertSame(['abc', 'def'], self::texts(self::lines("abc\u{200B}def", 50)));
        self::assertSame(['中文', '字。'], self::texts(self::lines('中文字。', 30)));
        self::assertSame(['中', '「文', '字'], self::texts(self::lines('中「文字', 20)));
    }

    #[Test]
    public function it_does_not_break_where_an_element_starts_inside_a_word(): void
    {
        $lines = self::lines([self::text('x foo'), self::span([], self::text('bar'))], 50);

        self::assertSame(['x', 'foo|bar'], self::texts($lines));
    }

    #[Test]
    public function it_moves_an_opening_edge_with_its_word_and_keeps_a_closing_one(): void
    {
        $span = self::span(['paddingLeft' => 5, 'paddingRight' => 5], self::text('bb '));
        $lines = self::lines([self::text('aaa '), $span, self::text('c')], 40);

        self::assertSame(['aaa', 'bb', 'c'], array_map(trim(...), self::texts($lines)));
        self::assertSame([], $lines[0]->boxes);
        self::assertSame([[0.0, 30.0, true, true]], self::areas($lines[1]));
    }

    #[Test]
    public function it_splits_overlong_words_only_when_asked(): void
    {
        self::assertSame(['a', 'bcdefgh'], self::texts(self::lines('a bcdefgh', 30)));

        $lines = self::lines('a bcdefgh ij', 30, ['breakWords' => true]);
        self::assertSame(['a', 'bcd', 'efg', 'h', 'ij'], self::texts($lines));

        self::assertSame(['abc', 'd e'], self::texts(self::lines('abcd e', 30, ['breakWords' => true])));
        self::assertSame(["e\u{301}e\u{301}", "e\u{301}"], self::texts(self::lines(str_repeat("e\u{301}", 3), 45, ['breakWords' => true])));
        self::assertSame(['a', 'b'], self::texts(self::lines('ab', 5, ['breakWords' => true])));
    }

    #[Test]
    public function it_splits_a_word_longer_than_a_chunk_on_cluster_boundaries(): void
    {
        $lines = self::lines('x'.str_repeat("e\u{301}", 1000), 200, ['breakWords' => true]);

        self::assertSame('x'.str_repeat("e\u{301}", 1000), str_replace('|', '', implode('', self::texts($lines))));
        foreach (array_slice($lines, 0, -1) as $line) {
            self::assertStringEndsWith("\u{301}", $line->items[0]->text);
        }
    }

    #[Test]
    public function it_does_not_break_a_word_in_two_fonts(): void
    {
        $lines = self::lines('x abαβcd', 40);

        self::assertSame(['x', 'ab|αβ|cd'], self::texts($lines));
        self::assertNotSame($lines[1]->items[0]->font, $lines[1]->items[1]->font);
    }

    #[Test]
    public function it_measures_whole_words_so_kerning_applies(): void
    {
        self::assertSame(18.0, self::lines('AV')[0]->items[0]->width);
        self::assertSame(['AV AV'], self::texts(self::lines('AV AV', 46)));
    }

    #[Test]
    public function it_aligns_lines(): void
    {
        self::assertSame([70.0], self::xs(self::lines('abc', 100, ['textAlign' => 'right'])[0]));
        self::assertSame([35.0], self::xs(self::lines('abc', 100, ['textAlign' => 'center'])[0]));
        self::assertSame([0.0], self::xs(self::lines('abcdef', 30, ['textAlign' => 'right'])[0]));
    }

    #[Test]
    public function it_justifies_all_but_the_last_and_forced_lines(): void
    {
        $lines = self::lines([self::text('a b cc dddddd e f'), self::br(), self::text('g')], 70, ['textAlign' => 'justify']);

        self::assertSame(['a |b |cc', 'dddddd', 'e f', 'g'], self::texts($lines));
        self::assertSame([0.0, 25.0, 50.0], self::xs($lines[0]));
        self::assertSame(70.0, $lines[0]->items[2]->x + $lines[0]->items[2]->width);
        self::assertSame(30.0, $lines[2]->items[0]->width);
    }

    #[Test]
    public function it_justifies_between_chinese_characters(): void
    {
        $lines = self::lines('中中中中中中中', 55, ['textAlign' => 'justify']);

        self::assertSame(['中|中|中|中|中', '中中'], self::texts($lines));
        self::assertSame([0.0, 11.25, 22.5, 33.75, 45.0], self::xs($lines[0]));
        self::assertSame([0.0], self::xs($lines[1]));
    }

    #[Test]
    public function it_indents_the_first_line(): void
    {
        $lines = self::lines('aaa bbb', 60, ['textIndent' => 40]);

        self::assertSame([40.0], self::xs($lines[0]));
        self::assertSame([0.0], self::xs($lines[1]));
        self::assertCount(2, self::lines('aa bbbb', 70, ['textIndent' => 20]));
    }

    #[Test]
    public function it_applies_inline_edges_and_reports_areas_on_every_line(): void
    {
        $style = ['marginLeft' => 1, 'borderLeftWidth' => 2, 'paddingLeft' => 3, 'paddingRight' => 4, 'marginRight' => 5,
            'paddingTop' => 6, 'borderBottomWidth' => 1];
        $span = self::span($style, self::text('aa bb cc'));
        $lines = self::lines([$span], 40);

        self::assertSame([6.0], self::xs($lines[0]));
        self::assertSame([[1.0, 25.0, true, false]], self::areas($lines[0]));
        self::assertSame([[0.0, 20.0, false, false]], self::areas($lines[1]));
        self::assertSame([[0.0, 24.0, false, true]], self::areas($lines[2]));
        self::assertSame([-6.0, 17.0], [$lines[0]->boxes[0]->y, $lines[0]->boxes[0]->height]);
        self::assertSame($span->children[0], $lines[0]->items[0]->box);
    }

    #[Test]
    public function it_lists_outer_boxes_first(): void
    {
        $inner = self::span([], self::text('a'));
        $outer = self::span([], $inner);

        self::assertSame([$outer, $inner], array_column(self::lines([$outer])[0]->boxes, 'box'));
    }

    #[Test]
    public function it_uses_half_leading_and_the_strut(): void
    {
        $line = self::lines('a', 100, ['lineHeight' => 20])[0];
        self::assertSame([20.0, 13.0], [$line->height, $line->baseline]);

        // A small child does not shrink the line below the block's strut.
        $line = self::lines([self::span(['fontSize' => 5, 'lineHeight' => 5], self::text('a', ['fontSize' => 5, 'lineHeight' => 5]))])[0];
        self::assertSame([10.0, 8.0], [$line->height, $line->baseline]);

        $large = ['fontSize' => 20, 'lineHeight' => 30];
        $line = self::lines([self::span($large, self::text('a', $large))])[0];
        self::assertSame([30.0, 21.0], [$line->height, $line->baseline]);
    }

    #[Test]
    public function it_accumulates_baseline_shifts(): void
    {
        $inner = self::span(['baselineShift' => 3], self::text('b'));
        $line = self::lines([self::text('a'), self::span(['baselineShift' => 4], $inner)])[0];

        self::assertSame([0.0, 7.0], [$line->items[0]->baselineShift, $line->items[1]->baselineShift]);
        self::assertSame([17.0, 15.0], [$line->height, $line->baseline]);
        self::assertSame([3.0, 0.0], [$line->boxes[0]->y, $line->boxes[1]->y]);
    }

    #[Test]
    public function it_sits_images_on_the_baseline(): void
    {
        $style = ['marginTop' => 1, 'marginBottom' => 2, 'marginLeft' => 3, 'paddingLeft' => 4, 'borderTopWidth' => 5];
        $line = self::lines([self::text('a'), self::image($style, 20, 30)])[0];
        $image = $line->items[1];

        self::assertSame([13.0, 24.0, 35.0, 2.0], [$image->x, $image->width, $image->height, $image->baselineShift]);
        self::assertSame([40.0, 38.0], [$line->height, $line->baseline]);
    }

    /** @param array<string, mixed> $style */
    #[Test]
    #[DataProvider('imageSizes')]
    public function it_sizes_images(array $style, float $width, float $height): void
    {
        $item = self::lines([self::image($style, 40, 20)], 100)[0]->items[0];

        self::assertSame([$width, $height], [$item->width, $item->height]);
    }

    /** @return iterable<string, array{array<string, mixed>, float, float}> */
    public static function imageSizes(): iterable
    {
        yield 'intrinsic' => [[], 40.0, 20.0];
        yield 'width only' => [['width' => 60], 60.0, 30.0];
        yield 'height only' => [['height' => 30], 60.0, 30.0];
        yield 'both' => [['width' => 10, 'height' => 30], 10.0, 30.0];
        yield 'max width' => [['maxWidth' => 30], 30.0, 15.0];
        yield 'percentage max width' => [['width' => 200, 'maxWidth' => new Length(0, 50)], 50.0, 25.0];
        yield 'max width, fixed height' => [['height' => 20, 'maxWidth' => 30], 30.0, 20.0];
        yield 'max height' => [['maxHeight' => 10], 20.0, 10.0];
        yield 'min width' => [['minWidth' => 80], 80.0, 40.0];
        yield 'min height' => [['minHeight' => 40], 80.0, 40.0];
        yield 'border box' => [['width' => 50, 'paddingLeft' => 10, 'borderBox' => true], 50.0, 20.0];
    }

    #[Test]
    public function it_wraps_around_images(): void
    {
        $lines = self::lines([self::text('ab'), self::image(), self::text('cd')], 30);

        self::assertSame(['ab', '', 'cd'], self::texts($lines));
    }

    #[Test]
    public function it_breaks_at_line_breaks(): void
    {
        self::assertSame(['a'], self::texts(self::lines([self::text('a '), self::br()])));
        self::assertSame(['a', '', 'b'], self::texts(self::lines([self::text('a'), self::br(), self::br(), self::text(' b')])));
        self::assertSame(['a', ''], self::texts(self::lines([self::text('a'), self::br(), self::br()])));
        self::assertSame([''], self::texts(self::lines([self::br()])));
        self::assertSame(10.0, self::lines([self::br()])[0]->height);
        self::assertCount(1, self::lines([self::span([], self::text('a'), self::br())]));
    }

    #[Test]
    public function it_resolves_conflicting_image_constraints(): void
    {
        $size = static function (int $width, int $height, array $style): array {
            $item = self::lines([self::image($style, $width, $height)], 1000)[0]->items[0];

            return [$item->width, $item->height];
        };

        self::assertSame([200.0, 500.0], $size(100, 1000, ['minWidth' => 200, 'maxHeight' => 500]));
        self::assertSame([50.0, 50.0], $size(100, 10, ['minHeight' => 50, 'maxWidth' => 50]));
        self::assertSame([50.0, 25.0], $size(100, 50, ['maxWidth' => 50, 'maxHeight' => 40]));
        self::assertSame([80.0, 40.0], $size(100, 50, ['maxWidth' => 90, 'maxHeight' => 40]));
        self::assertSame([40.0, 20.0], $size(20, 10, ['minWidth' => 30, 'minHeight' => 20]));
        self::assertSame([40.0, 20.0], $size(20, 10, ['minWidth' => 40, 'minHeight' => 15]));
    }

    #[Test]
    public function it_does_not_wrap_for_a_trailing_soft_hyphen(): void
    {
        self::assertSame(['aaaa bbbb'], self::texts(self::lines("aaaa bbbb\u{AD}", 90)));
        self::assertSame(['aaaa bbbb'], self::texts(self::lines([self::text("aaaa bbbb\u{AD}"), self::br()], 90)));
        self::assertSame(['aaaa bbbb'], self::texts(self::lines("aaaa bbbb\u{AD}\n", 90, ['whiteSpace' => 'pre-line'])));
    }

    #[Test]
    public function it_takes_white_space_between_elements_from_their_common_ancestor(): void
    {
        $nowrap = ['whiteSpace' => 'nowrap'];
        $span = static fn (): Box => self::span($nowrap, self::text('aaaaaaaa', $nowrap));

        self::assertCount(2, self::lines([$span(), self::text('漢')], 85));
        self::assertCount(2, self::lines([$span(), self::image([], 40)], 100));
        self::assertCount(2, self::lines([self::span([], $span()), self::span([], self::text('漢'))], 85));
        self::assertCount(1, self::lines([self::span($nowrap, $span(), self::text('漢', $nowrap))], 85));
        // A space decides for itself.
        self::assertCount(1, self::lines([self::span($nowrap, self::text('aaaaaaaa ', $nowrap)), self::text('b')], 85));
    }

    #[Test]
    public function it_keeps_indic_conjuncts_whole(): void
    {
        $style = ['breakWords' => true];

        self::assertSame(['ক্ষ', 'ক্ষ'], self::texts(self::lines('ক্ষক্ষ', 10, $style)));
        self::assertSame(["क्\u{200D}ष", 'क'], self::texts(self::lines("क्\u{200D}षक", 10, $style)));
        $lines = self::lines([self::text('ক্', $style), self::span([], self::text('ষক', $style))], 10, $style);
        self::assertSame(['ক্ষ', 'ক'], self::texts($lines));
    }

    #[Test]
    public function it_keeps_a_combining_mark_with_its_base_across_elements(): void
    {
        $style = ['breakWords' => true];
        foreach ([$style, []] as $markStyle) {
            $lines = self::lines([self::text('aaaae', $style), self::span([], self::text("\u{301}", $markStyle))], 40, $style);

            self::assertSame(['aaaa', "e\u{301}"], self::texts($lines));
        }
    }

    #[Test]
    public function it_does_not_space_characters_that_are_not_drawn(): void
    {
        $item = self::lines("a\u{FE0F}b\u{AD}c", 100, ['letterSpacing' => 2])[0]->items[0];

        self::assertSame(['abc', 36.0], [$item->text, $item->width]);
        // Without spacing the font decides about the selector.
        self::assertSame("a\u{FE0F}", self::lines("a\u{FE0F}")[0]->items[0]->text);
    }

    #[Test]
    public function it_handles_very_many_styles_in_little_memory(): void
    {
        $spans = [];
        for ($i = 0; $i < 6000; $i++) {
            $spans[] = self::span([], self::text('word '));
        }
        memory_reset_peak_usage();
        $before = memory_get_usage();

        $lines = self::lines($spans, 600);

        self::assertCount(500, $lines);
        self::assertLessThan(12 << 20, memory_get_peak_usage() - $before);
        self::assertTrue(gc_enabled());
    }

    /** @param array<string, mixed> $style */
    #[Test]
    #[DataProvider('paragraphs')]
    public function it_handles_a_megabyte_quickly(string $unit, array $style): void
    {
        $text = str_repeat($unit, intdiv(1 << 20, strlen($unit)));
        // Processor time, which other programs on the machine do not lengthen
        $seconds = static function (): float {
            $usage = getrusage() ?: [];

            return $usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec'] + ($usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec']) / 1e6;
        };
        $start = $seconds();

        $lines = self::lines($text, 600, $style);

        self::assertNotEmpty($lines);
        self::assertLessThan(8.0, $seconds() - $start);
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function paragraphs(): iterable
    {
        yield 'words' => ['lorem ipsum dolor sit amet ', ['textAlign' => 'justify']];
        yield 'CJK' => ['中文字。', []];
        yield 'one word' => ['abcdefgh', ['breakWords' => true]];
    }
}
