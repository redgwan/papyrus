<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Document;
use Papyrus\Limits;
use Papyrus\NumberedPart;
use Papyrus\PageNumbering;
use Papyrus\Papyrus;
use Papyrus\PapyrusException;
use Papyrus\Style\CounterFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The numbering that Document::pageNumbering() chooses, read back from the PDF. */
final class PageNumberingTest extends TestCase
{
    /** Number in brackets at the foot of each page, with other text that stays */
    private const string CSS = '@page { size: 300px 320px; margin: 40px; @bottom-center { content: "[" counter(page) "]" } }'
        .' body { margin: 0; font-size: 12px; line-height: 20px } div { margin: 0; break-before: page }'
        .' a::after { content: " " target-counter(attr(href), page) }';

    /** Cover, title page, contents and three pages of chapters */
    private const string BOOK = '<div>Cover</div><div class="title-page">Title</div>'
        .'<div class="contents">Contents <a href="#one">one</a></div>'
        .'<div class="chapter" id="one">One</div><div class="chapter">Two</div><div>end</div>';

    protected function setUp(): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
    }

    /** @return iterable<string, array{PageNumbering, list<int>, list<array{int, string, int}>}> */
    public static function patterns(): iterable
    {
        yield 'straight through' => [PageNumbering::continuous(), [1, 2, 3, 4, 5, 6], []];
        yield 'from chapter one' => [
            PageNumbering::fromChapterOne('.chapter'), [1, 2, 3, 1, 2, 3],
            [[0, 'D', 1], [3, 'D', 1]],
        ];
        yield 'cover, front pages and chapters' => [
            PageNumbering::frontAndChapters('.title-page', '.chapter'), [1, 1, 2, 1, 2, 3],
            [[0, 'D', 1], [1, 'D', 1], [3, 'D', 1]],
        ];
    }

    /**
     * @param  list<int>  $numbers
     * @param  list<array{int, string, int}>  $labels
     */
    #[Test]
    #[DataProvider('patterns')]
    public function the_three_patterns(PageNumbering $numbering, array $numbers, array $labels): void
    {
        $result = self::document(self::BOOK)->pageNumbering($numbering)->render();

        [$cover, $title, $contents, $one, $two, $three] = $numbers;
        self::assertSame([
            "Cover [$cover]", "Title [$title]", "Contents one $one [$contents]",
            "One [$one]", "Two [$two]", "end [$three]",
        ], self::pages($result->bytes()));
        self::assertSame($labels, self::labels($result->bytes()));
        self::assertSame([], $result->warnings());
    }

    #[Test]
    public function chapters_alone_show_numbers(): void
    {
        $result = self::document(self::BOOK)
            ->footer('<p style="margin:0">My book {page}</p>')
            ->pageNumbering(PageNumbering::chaptersOnly('.chapter'))
            ->render();

        self::assertSame([
            'Cover [] My book', 'Title [] My book', 'Contents one 1 [] My book',
            'One [1] My book 1', 'Two [2] My book 2', 'end [3] My book 3',
        ], self::pages($result->bytes()));
        self::assertSame([], $result->warnings());
    }

    #[Test]
    public function one_page_may_hide_its_number_while_counting_goes_on(): void
    {
        $result = self::document(self::BOOK)
            ->pageNumbering(PageNumbering::parts(
                new NumberedPart('.contents', 'none', null),
                new NumberedPart('.chapter', start: null),
            ))
            ->render();

        self::assertSame([
            'Cover [1]', 'Title [2]', 'Contents one 4 []', 'One [4]', 'Two [5]', 'end [6]',
        ], self::pages($result->bytes()));
    }

    #[Test]
    public function roman_front_pages_and_bangla_chapters(): void
    {
        $document = Papyrus::html('<style>'.self::CSS.'</style>'.self::BOOK)
            ->created(new \DateTimeImmutable('2026-12-15T00:00:00Z'))
            ->header('<p style="margin:0">p. {page}</p>')
            ->pageNumbering(PageNumbering::parts(
                new NumberedPart('div', 'none'),
                new NumberedPart('.title-page', 'lower-roman'),
                new NumberedPart('.chapter', 'bengali'),
            ));
        $result = $document->render();

        // The contents, in roman, show the chapter in the chapter's digits.
        self::assertSame([
            'Cover [] p.', 'Title [i] p. i', 'Contents one ১ [ii] p. ii',
            'One [১] p. ১', 'Two [২] p. ২', 'end [৩] p. ৩',
        ], self::pages($result->bytes()));
        // PDF has no Bangla digits for labels.
        self::assertSame([[0, 'D', 1], [1, 'r', 1], [3, 'D', 1]], self::labels($result->bytes()));
        self::assertSame([], $result->warnings());
        self::assertSame($result->bytes(), $document->render()->bytes());
    }

    #[Test]
    public function a_style_written_in_the_css_wins_and_labels_follow_the_part(): void
    {
        $css = '@page { @top-center { content: counter(page, upper-roman) } }'
            .' a::before { content: target-counter(attr(href), page, upper-alpha) }';
        $result = self::document('<style>'.$css.'</style>'.self::BOOK)
            ->pageNumbering(PageNumbering::fromChapterOne('.chapter', format: 'bengali', before: 'lower-roman'))
            ->render();

        $pages = self::pages($result->bytes());
        self::assertSame('Contents Aone ১ III [iii]', $pages[2]);
        self::assertSame('Two II [২]', $pages[4]);
        self::assertSame([[0, 'r', 1], [3, 'D', 1]], self::labels($result->bytes()));
    }

    #[Test]
    public function one_format_for_the_whole_document(): void
    {
        $result = self::document('<div>a</div><div>b</div>')->pageNumbering(PageNumbering::continuous('lower-roman'))->render();

        self::assertSame(['a [i]', 'b [ii]'], self::pages($result->bytes()));
        self::assertSame([[0, 'r', 1]], self::labels($result->bytes()));
    }

    #[Test]
    public function a_part_may_count_on_and_start_elsewhere(): void
    {
        $result = self::document('<div>a</div><div class="x">b</div><div class="y">c</div>')
            ->pageNumbering(PageNumbering::parts(new NumberedPart('.x', 'upper-alpha', start: null), new NumberedPart('.y', start: 7)))
            ->render();

        self::assertSame(['a [1]', 'b [B]', 'c [7]'], self::pages($result->bytes()));
    }

    #[Test]
    public function of_two_parts_on_one_page_the_later_one_wins(): void
    {
        $html = '<div><p class="a">x</p><p class="b">y</p></div>';
        $result = self::document($html)
            ->pageNumbering(PageNumbering::parts(new NumberedPart('.b', 'lower-roman', 4), new NumberedPart('.a', 'upper-alpha', 9)))
            ->render();

        // Later in the document, whatever the order of the parts.
        self::assertSame(['x y [iv]'], self::pages($result->bytes()));
    }

    #[Test]
    public function the_setting_wins_over_the_css_of_the_element(): void
    {
        $result = self::document('<style>.chapter { counter-reset: page 40 }</style>'.self::BOOK)
            ->pageNumbering(PageNumbering::fromChapterOne('.chapter'))
            ->render();

        // The first chapter is the setting's; the second is the stylesheet's again.
        self::assertSame(['One [1]', 'Two [40]', 'end [41]'], array_slice(self::pages($result->bytes()), 3));
    }

    #[Test]
    public function the_root_and_the_body_can_start_a_part(): void
    {
        foreach (['html', 'body'] as $selector) {
            $result = self::document('<div>a</div>')->pageNumbering(PageNumbering::parts(new NumberedPart($selector, start: 5)))->render();

            self::assertSame(['a [5]'], self::pages($result->bytes()), $selector);
            self::assertSame([], $result->warnings());
        }
    }

    #[Test]
    public function a_part_that_does_not_start_is_warned_about(): void
    {
        $result = self::document('<div>a</div><div class="hidden" style="display: none">b</div>')
            ->pageNumbering(PageNumbering::parts(new NumberedPart('.nothing'), new NumberedPart('.hidden')))
            ->render();

        self::assertSame(['a [1]'], self::pages($result->bytes()));
        self::assertSame([
            'Page numbering: nothing matches ".nothing", so that part does not start',
            'Page numbering: an element that starts a part is not shown, so that part does not start',
        ], $result->warnings());
    }

    #[Test]
    public function a_footer_has_room_for_the_widest_format(): void
    {
        // So narrow that "lxxxviii" takes several lines where "88" takes one; the body must make room.
        $footer = '<p style="margin:0; width: 8px; overflow-wrap: anywhere; font-size: 12px; line-height: 20px">{page}</p>';
        $body = '<div>'.str_repeat('<p style="margin:0">text</p>', 30).'</div>';
        $result = self::document($body)->footer($footer)
            ->pageNumbering(PageNumbering::parts(new NumberedPart('div', 'lower-roman', 88)))
            ->render();

        foreach (PdfInspector::pages($result->bytes()) as $i => $page) {
            $text = array_filter($page['words'], static fn (array $word): bool => $word['text'] === 'text');
            $rest = array_filter($page['words'], static fn (array $word): bool => $word['text'] !== 'text' && ! str_contains($word['text'], '['));
            self::assertNotEmpty($text);
            self::assertNotEmpty($rest);
            // The whole number is on the page: what would fall off it is not read.
            self::assertSame(CounterFormat::format(88 + $i, 'lower-roman'), implode('', array_column($rest, 'text')));
            self::assertLessThanOrEqual(min(array_column($rest, 'y0')), max(array_column($text, 'y1')));
        }
    }

    /** @return iterable<string, array{0: string, 1: string, 2?: int}> the format, the header around the number, the pages */
    public static function letters(): iterable
    {
        // "D" and "W" are one letter each, but only the wider one wraps.
        yield 'few texts' => ['upper-alpha', 'Page {page}'];
        yield 'roman' => ['lower-roman', 'Page {page}', 40];
    }

    #[Test]
    #[DataProvider('letters')]
    public function a_header_has_room_for_the_widest_letters(string $format, string $header, int $pages = 26): void
    {
        $result = self::document(str_repeat('<div>text</div>', $pages))
            ->header('<div style="break-before: auto; width: 66px; font-size: 20px; line-height: 40px">'.$header.'</div>')
            ->pageNumbering(PageNumbering::continuous($format))
            ->render();

        foreach (PdfInspector::pages($result->bytes()) as $page) {
            $text = array_filter($page['words'], static fn (array $word): bool => $word['text'] === 'text');
            $rest = array_filter($page['words'], static fn (array $word): bool => $word['text'] !== 'text' && ! str_contains($word['text'], '['));
            self::assertNotEmpty($text);
            self::assertNotEmpty($rest);
            self::assertLessThanOrEqual(min(array_column($text, 'y0')), max(array_column($rest, 'y1')));
        }
    }

    /** 1888 is the widest number here, and comes after the texts that are measured one by one. */
    #[Test]
    public function a_header_has_room_for_a_wide_number_after_a_thousand_others(): void
    {
        $result = self::document('<div class="x">text</div>'.str_repeat('<div>text</div>', 1009))
            ->header('<div style="break-before: auto; width: 172px; font-size: 20px; line-height: 40px">Page {page}</div>')
            ->pageNumbering(PageNumbering::parts(new NumberedPart('.x', 'lower-roman', 880)))
            ->render();

        $words = PdfInspector::pages($result->bytes())[1008]['words'];
        $text = array_filter($words, static fn (array $word): bool => $word['text'] === 'text');
        $rest = array_filter($words, static fn (array $word): bool => $word['text'] !== 'text' && ! str_contains($word['text'], '['));
        self::assertContains('mdccclxxxviii', array_column($rest, 'text'));
        self::assertNotEmpty($text);
        self::assertNotEmpty($rest);
        self::assertLessThanOrEqual(min(array_column($text, 'y0')), max(array_column($rest, 'y1')));
    }

    #[Test]
    public function parts_hold_when_the_tree_is_built_a_second_time(): void
    {
        // Margins in em of the root change the width, so the boxes are built again.
        $result = self::document('<style>@page { margin: 2em 3em } html { font-size: 20px }</style><div>a</div><div class="x">b</div>')
            ->pageNumbering(PageNumbering::parts(new NumberedPart('.x', start: 9)))
            ->render();

        self::assertSame(['a [1]', 'b [9]'], self::pages($result->bytes()));
    }

    #[Test]
    public function a_reference_follows_the_page_rule_of_the_first_page(): void
    {
        $result = self::document('<style>@page :first { counter-set: page 20 }</style><div><a href="#y">see</a></div><div id="y">b</div>')
            ->pageNumbering(PageNumbering::continuous('lower-roman'))
            ->render();

        self::assertSame(['see xxi [xx]', 'b [xxi]'], self::pages($result->bytes()));
    }

    #[Test]
    public function a_reference_takes_the_format_of_the_page_it_points_to(): void
    {
        $result = self::document('<div class="f">front</div><div class="c"><a href="#">top</a> <a href="#f">front</a></div><style>.f {}</style>'
            .'<span id="f"></span>')
            ->pageNumbering(PageNumbering::fromChapterOne('.c', 'bengali', 'lower-roman'))
            ->render();

        self::assertSame(['front [i]', 'top i front ১ [১]'], self::pages($result->bytes()));
        $result = self::document('<div id="front">front</div><div class="c"><a href="#front">see</a></div>')
            ->pageNumbering(PageNumbering::fromChapterOne('.c', before: 'upper-alpha'))
            ->render();

        self::assertSame(['front [A]', 'see A [1]'], self::pages($result->bytes()));
    }

    #[Test]
    public function a_part_that_counts_on_leaves_the_reset_of_the_element(): void
    {
        $result = self::document('<div>a</div><div class="x" style="counter-reset: page 30">b</div>')
            ->pageNumbering(PageNumbering::parts(new NumberedPart('.x', 'lower-roman', null)))
            ->render();

        self::assertSame(['a [1]', 'b [xxx]'], self::pages($result->bytes()));
    }

    #[Test]
    public function a_running_element_can_start_a_part(): void
    {
        $result = self::document('<div>a</div><div><p class="x" style="position: running(head)">head</p>b</div>')
            ->pageNumbering(PageNumbering::parts(new NumberedPart('.x', start: 7)))
            ->render();

        self::assertSame(['a [1]', 'b [7]'], self::pages($result->bytes()));
        self::assertSame([], $result->warnings());
    }

    #[Test]
    public function of_two_selectors_for_one_element_the_later_part_wins(): void
    {
        $result = self::document('<div class="x y">a</div>')
            ->pageNumbering(PageNumbering::parts(new NumberedPart('.x', start: 3), new NumberedPart('.y', 'upper-roman', 4)))
            ->render();

        self::assertSame(['a [IV]'], self::pages($result->bytes()));
        self::assertSame([], $result->warnings());
    }

    #[Test]
    public function the_ready_choices_pass_their_formats_on(): void
    {
        $front = self::document(self::BOOK)
            ->pageNumbering(PageNumbering::frontAndChapters('.title-page', '.chapter', 'lower-roman', 'bengali'))
            ->render();
        $chapters = self::document(self::BOOK)->pageNumbering(PageNumbering::chaptersOnly('.chapter', 'upper-alpha'))->render();

        self::assertSame(
            ['Cover [i]', 'Title [i]', 'Contents one ১ [ii]', 'One [১]', 'Two [২]', 'end [৩]'],
            self::pages($front->bytes()),
        );
        self::assertSame(['One [A]', 'Two [B]', 'end [C]'], array_slice(self::pages($chapters->bytes()), 3));
    }

    #[Test]
    public function labels_follow_the_chosen_letters_and_are_digits_for_a_page_without_a_number(): void
    {
        $letters = self::document('<div>a</div><div>b</div>')->pageNumbering(PageNumbering::continuous('upper-alpha'))->render();
        $none = self::document('<div>a</div><div class="x">b</div>')
            ->pageNumbering(PageNumbering::parts(new NumberedPart('.x', 'none', 5)))
            ->render();

        self::assertSame([[0, 'A', 1]], self::labels($letters->bytes()));
        self::assertSame(['a [1]', 'b []'], self::pages($none->bytes()));
        self::assertSame([[0, 'D', 1], [1, 'D', 5]], self::labels($none->bytes()));
    }

    #[Test]
    public function none_written_in_the_css_prints_nothing_and_keeps_the_labels(): void
    {
        $result = self::document('<style>@page { @bottom-center { content: "[" counter(page, none) "]" } }</style><div>a</div><div>b</div>')
            ->pageNumbering(PageNumbering::continuous('lower-roman'))
            ->render();

        self::assertSame(['a []', 'b []'], self::pages($result->bytes()));
        self::assertSame([[0, 'r', 1]], self::labels($result->bytes()));
    }

    #[Test]
    public function parts_start_although_strings_used_up_their_limit(): void
    {
        $result = self::document('<style>p { string-set: s content() }</style><div><p>a</p></div><div class="x">b</div>')
            ->limits(new Limits(maxStringSets: 1))
            ->pageNumbering(PageNumbering::parts(new NumberedPart('.x', start: 9)))
            ->render();

        self::assertSame(['a [1]', 'b [9]'], self::pages($result->bytes()));
    }

    #[Test]
    public function a_column_outside_a_table_is_warned_about(): void
    {
        $result = self::document('<div>a</div><div class="x" style="display: table-column">c</div><div>b</div>')
            ->pageNumbering(PageNumbering::parts(new NumberedPart('.x', start: 9)))
            ->render();
        $inside = self::document('<div>a</div><table style="break-before: page"><col class="x"><tr><td>b</td></tr></table>')
            ->pageNumbering(PageNumbering::parts(new NumberedPart('.x', start: 9)))
            ->render();

        self::assertSame(['Page numbering: an element that starts a part is not shown, so that part does not start'], $result->warnings());
        self::assertSame([], $inside->warnings());
        self::assertSame(['a [1]', 'b [9]'], self::pages($inside->bytes()));
    }

    /** @return iterable<string, array{\Closure(): mixed}> */
    public static function refused(): iterable
    {
        yield 'no selector' => [static fn () => new NumberedPart('')];
        yield 'bad selector' => [static fn () => new NumberedPart('a >')];
        yield 'unknown to the DOM' => [static fn () => new NumberedPart('a:nonsense')];
        yield 'pseudo-element' => [static fn () => new NumberedPart('a::before')];
        yield 'one bad of a list' => [static fn () => new NumberedPart('a, >')];
        yield 'long selector' => [static fn () => new NumberedPart(str_repeat('a ', 3000).'a')];
        yield 'not UTF-8' => [static fn () => new NumberedPart("\xff\xfe{")];
        yield 'bad format' => [static fn () => new NumberedPart('a', 'roman')];
        yield 'bad format of the whole' => [static fn () => PageNumbering::continuous('Bengali ')];
        yield 'bad format before' => [static fn () => PageNumbering::fromChapterOne('a', before: 'x')];
        yield 'number out of range' => [static fn () => new NumberedPart('a', start: 2147483648)];
        yield 'too many parts' => [static fn () => PageNumbering::parts(...array_fill(0, 101, new NumberedPart('a')))];
    }

    /** @param \Closure(): mixed $make */
    #[Test]
    #[DataProvider('refused')]
    public function what_cannot_be_used_is_refused(\Closure $make): void
    {
        $this->expectException(PapyrusException::class);

        $make();
    }

    private static function document(string $body): Document
    {
        return Papyrus::html('<style>'.self::CSS.'</style>'.$body)->created(new \DateTimeImmutable('2026-12-15T00:00:00Z'));
    }

    /** @return list<string> the text of each page on one line */
    private static function pages(string $pdf): array
    {
        return array_map(
            static fn (array $page): string => implode(' ', array_column($page['words'], 'text')),
            PdfInspector::pages($pdf),
        );
    }

    /** @return list<array{int, string, int}> the page each label range starts at, its style, and its first number */
    private static function labels(string $pdf): array
    {
        if (preg_match('~/PageLabels << /Nums \[(.*?)\] >>~', $pdf, $match) !== 1) {
            return [];
        }
        preg_match_all('~(\d+) << /S /(\w)(?: /St (\d+))? >>~', $match[1], $ranges, PREG_SET_ORDER);

        return array_map(static fn (array $r): array => [(int) $r[1], $r[2], (int) ($r[3] ?? 1)], $ranges);
    }
}
