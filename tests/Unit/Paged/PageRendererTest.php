<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Paged;

use Papyrus\Css\PageRule;
use Papyrus\Css\Parser;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Limits;
use Papyrus\Paged\PageRenderer;
use Papyrus\Paged\PageSetup;
use Papyrus\Paint\Destination;
use Papyrus\Paint\DrawText;
use Papyrus\Paint\FillRect;
use Papyrus\Paint\Page;
use Papyrus\PapyrusException;
use Papyrus\Pdf\Metadata;
use Papyrus\Pdf\PdfBackend;
use Papyrus\Style\Color;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;
use Papyrus\Tests\Unit\Layout\FakeFonts;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Every character is 16px wide and every line 20px high; pages are 400x300 with 50px margins. */
final class PageRendererTest extends TestCase
{
    private Warnings $warnings;

    protected function setUp(): void
    {
        $this->warnings = new Warnings;
    }

    /** @param array<string, mixed> $style */
    private static function block(string $text = '', array $style = []): Box
    {
        $style += ['display' => 'block', 'lineHeight' => 20.0];
        $box = new Box(BoxKind::Block, new ComputedStyle(...$style));
        if ($text !== '') {
            $child = new Box(BoxKind::Text, new ComputedStyle(lineHeight: 20.0));
            $child->text = $text;
            $box->children = [$child];
        }

        return $box;
    }

    /** One block per page, named "p1", "p2" and so on. */
    private static function document(int $pages): Box
    {
        $root = self::block();
        for ($i = 1; $i <= $pages; $i++) {
            $root->children[] = self::block("p$i", $i === 1 ? [] : ['breakBefore' => 'page']);
        }

        return $root;
    }

    /** @param array<string, string> $boxes name => declarations */
    private function rule(array $boxes, string $pseudo = ''): PageRule
    {
        $parser = new Parser($this->warnings);

        return new PageRule($pseudo, [], array_map($parser->parseInline(...), $boxes));
    }

    /** @param list<PageRule> $rules */
    private static function options(array $rules = [], ?Box $header = null, ?Box $footer = null, ?Limits $limits = null): PageSetup
    {
        return new PageSetup(400, 300, 50, 50, 50, 50, $header, $footer, $rules, new ComputedStyle(lineHeight: 20.0), $limits ?? new Limits);
    }

    private function render(Box $root, PageSetup $setup): RecordingBackend
    {
        $backend = new RecordingBackend;
        $count = (new PageRenderer(new FakeFonts, $this->warnings))->render($root, $setup, $backend);
        self::assertCount($count, $backend->pages);

        return $backend;
    }

    #[Test]
    public function an_empty_document_gives_one_blank_page(): void
    {
        $backend = $this->render(self::block(), self::options());

        self::assertCount(1, $backend->pages);
        self::assertSame([], $backend->pages[0]->commands);
        self::assertSame(400.0, $backend->pages[0]->width);
    }

    #[Test]
    public function content_continues_inside_the_margins(): void
    {
        $backend = $this->render(self::document(3), self::options());

        self::assertCount(3, $backend->pages);
        foreach ([1, 2, 3] as $page) {
            self::assertSame(["p$page" => [50.0, 64.8]], $backend->texts($page));
        }
    }

    #[Test]
    public function the_roots_top_margin_shows_on_the_first_page(): void
    {
        $root = self::document(2);
        $root = $root->withStyle(new ComputedStyle(display: 'block', marginTop: new Length(30)));
        $backend = $this->render($root, self::options());

        self::assertSame(['p1' => [50.0, 94.8]], $backend->texts(1));
        self::assertSame(['p2' => [50.0, 64.8]], $backend->texts(2));
    }

    #[Test]
    public function header_and_footer_show_page_numbers_and_stay_out_of_the_content(): void
    {
        $header = self::block('h{page}/{pages}', ['height' => new Length(20)]);
        $header->id = 'top';
        $backend = $this->render(self::document(3), self::options(header: $header, footer: self::block('f{page}')));

        // 25px is half the margin; the footer ends the same distance from the bottom.
        self::assertSame([50.0, 39.8], $backend->texts(2)['h2/3']);
        self::assertSame([50.0, 269.8], $backend->texts(2)['f2']);
        self::assertSame([], array_filter($backend->pages[0]->commands, static fn ($c): bool => $c instanceof Destination));
        self::assertSame('h{page}/{pages}', $header->children[0]->text);
    }

    #[Test]
    public function a_header_taller_than_the_margin_pushes_the_content_down(): void
    {
        $header = self::block('h', ['height' => new Length(70)]);
        $footer = self::block('f', ['height' => new Length(40)]);
        $backend = $this->render(self::document(2), self::options(header: $header, footer: $footer));

        foreach ([1, 2] as $page) {
            self::assertSame([50.0, 14.8], $backend->texts($page)['h']);
            self::assertSame([50.0, 84.8], $backend->texts($page)["p$page"]);
            // 40px fits the 50px margin, so the footer starts where the content area ends.
            self::assertSame([50.0, 264.8], $backend->texts($page)['f']);
        }
    }

    #[Test]
    public function margin_boxes_show_counters_and_follow_the_page_side(): void
    {
        $rules = [
            $this->rule(['bottom-center' => 'content: counter(page, upper-roman) "/" counter(pages)']),
            $this->rule(['top-left' => 'content: "L"'], 'left'),
            $this->rule(['top-right' => 'content: "R"'], 'right'),
            $this->rule(['bottom-center' => 'content: none'], 'first'),
        ];
        $backend = $this->render(self::document(3), self::options($rules));

        self::assertSame(['p1', 'R'], array_keys($backend->texts(1)));
        self::assertSame([334.0, 29.8], $backend->texts(1)['R']);
        self::assertSame([50.0, 29.8], $backend->texts(2)['L']);
        // Centred: (400 - 4 * 16) / 2, in the middle of the bottom margin.
        self::assertSame([168.0, 279.8], $backend->texts(2)['II/3']);
    }

    #[Test]
    public function all_sixteen_boxes_are_placed(): void
    {
        $names = ['top-left-corner', 'top-left', 'top-center', 'top-right', 'top-right-corner', 'right-top', 'right-middle',
            'right-bottom', 'bottom-right-corner', 'bottom-right', 'bottom-center', 'bottom-left', 'bottom-left-corner',
            'left-bottom', 'left-middle', 'left-top'];
        $boxes = [];
        foreach ($names as $i => $name) {
            $boxes[$name] = 'content: "'.chr(65 + $i).'"';
        }
        $texts = $this->render(self::block(), self::options([$this->rule($boxes)]))->texts(1);

        self::assertSame([34.0, 29.8], $texts['A']);
        self::assertSame([50.0, 29.8], $texts['B']);
        self::assertSame([192.0, 29.8], $texts['C']);
        self::assertSame([334.0, 29.8], $texts['D']);
        self::assertSame([350.0, 29.8], $texts['E']);
        self::assertSame(367.0, $texts['F'][0]);
        self::assertSame(64.8, $texts['F'][1]);
        self::assertSame(154.8, $texts['G'][1]);
        self::assertSame(244.8, $texts['H'][1]);
        self::assertSame([17.0, 64.8], $texts['P']);
        self::assertCount(16, $texts);
    }

    #[Test]
    public function margin_boxes_draw_their_own_backgrounds_in_their_share_of_the_side(): void
    {
        $blue = 'background-color: blue; ';
        $rules = [$this->rule([
            'top-left' => $blue.'content: "aaa"',
            'top-right' => $blue.'content: "a"',
            'bottom-center' => $blue.'content: "ab"; vertical-align: bottom',
            'bottom-left' => $blue.'content: ""',
        ])];
        $backend = $this->render(self::block(), self::options($rules));
        $rects = $backend->rects(1);

        // Side boxes divide the 300px in proportion to their content, 3 to 1.
        self::assertEqualsWithDelta(225, $rects[0][2], 0.1);
        self::assertEqualsWithDelta(75, $rects[1][2], 0.1);
        self::assertSame([50.0, 250.0], [$rects[0][3] * 1, $rects[2][1]]);
        // The centre box is centred, and the empty left box gets half of the rest.
        self::assertEqualsWithDelta(200, $rects[3][0] + $rects[3][2] / 2, 0.01);
        self::assertEqualsWithDelta($rects[3][0] - 50, $rects[2][2], 0.01);
        self::assertSame(294.8, $backend->texts(1)['ab'][1]);
    }

    #[Test]
    public function margin_boxes_inherit_from_the_page_context_and_the_root(): void
    {
        $parser = new Parser($this->warnings);
        $rule = new PageRule('', $parser->parseInline('color: red; background: #000'), ['top-center' => $parser->parseInline('content: "x"')]);
        $page = $this->render(self::block(), self::options([$rule]))->pages[0];

        [$background, $text] = $page->commands;
        self::assertInstanceOf(FillRect::class, $background);
        self::assertInstanceOf(DrawText::class, $text);
        self::assertEquals(new Color(0, 0, 0), $background->color);
        self::assertEquals(new Color(1, 0, 0), $text->color);
        self::assertSame([], $this->warnings->all());
    }

    #[Test]
    public function page_variables_reach_margin_boxes(): void
    {
        $parser = new Parser($this->warnings);
        $rule = new PageRule('', $parser->parseInline('--t: "v"; --w: 100px'), ['top-center' => $parser->parseInline('content: var(--t); width: var(--w); background: #000')]);
        $backend = $this->render(self::block(), self::options([$rule]));

        self::assertSame([[150.0, 0.0, 100.0, 50.0]], $backend->rects(1));
        self::assertSame(['v'], array_keys($backend->texts(1)));
    }

    #[Test]
    public function stops_at_the_page_limit(): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('more than 2 pages');

        $this->render(self::document(3), self::options(limits: new Limits(maxPages: 2)));
    }

    #[Test]
    public function stops_at_the_time_limit(): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('seconds');

        $this->render(self::document(3), self::options(limits: new Limits(maxSeconds: 1e-9)));
    }

    #[Test]
    public function memory_does_not_grow_with_the_page_count(): void
    {
        $backend = new class implements PdfBackend
        {
            /** @var list<int> */
            public array $usage = [];

            public int $pages = 0;

            public function addPage(Page $page): void
            {
                // Collecting walks all objects of the test run, so not on every page.
                if (++$this->pages % 20 === 0) {
                    gc_collect_cycles();
                    $this->usage[] = memory_get_usage();
                }
            }

            public function numberPage(int $number, string $style, bool $chosen = false): void
            {
            }

            public function finish(Metadata $metadata): string
            {
                return '';
            }
        };
        $root = self::block();
        for ($i = 0; $i < 2000; $i++) {
            $root->children[] = self::block(str_repeat('word ', 40));
        }
        (new PageRenderer(new FakeFonts, $this->warnings))->render($root, self::options(footer: self::block('{page} of {pages}')), $backend);

        $count = count($backend->usage);
        self::assertGreaterThan(500, $backend->pages);
        // Without releasing lines and pages this grows by many megabytes.
        self::assertLessThan(2 * 1024 * 1024, $backend->usage[$count - 1] - $backend->usage[0] - 8 * $count);
    }

    #[Test]
    public function a_body_header_never_paints_the_page(): void
    {
        $header = self::block('h', ['backgroundColor' => new Color(1, 0, 0), 'breakBefore' => 'page']);
        $header->isBody = true;
        $footer = self::block();
        $footer->children = [self::block('a', ['breakAfter' => 'page']), self::block('b', ['breakBefore' => 'page'])];
        $backend = $this->render(self::block(), self::options(header: $header, footer: $footer));

        self::assertSame([[50.0, 25.0, 300.0, 20.0]], $backend->rects(1));
        self::assertSame(['h', 'a', 'b'], array_keys($backend->texts(1)));
        self::assertSame([], $this->warnings->all());
    }

    /**
     * @param  array<string, string>  $boxes  name => declarations
     * @return list<array{float, float, float, float}> their backgrounds on one page
     */
    private function boxes(array $boxes): array
    {
        $rules = [];
        foreach ($boxes as $name => $css) {
            $rules[$name] = 'background-color: blue; content: ""; '.$css;
        }

        return $this->render(self::block(), self::options([$this->rule($rules)]))->rects(1);
    }

    #[Test]
    public function a_size_across_a_margin_leaves_the_rest_to_auto_margins(): void
    {
        // The box stays next to the page area unless its margins are auto, even when it is too big.
        self::assertSame([[50.0, 40.0, 300.0, 10.0]], $this->boxes(['top-center' => 'height: 10px']));
        self::assertSame([[50.0, 250.0, 300.0, 10.0]], $this->boxes(['bottom-center' => 'height: 10px']));
        self::assertSame([[50.0, 20.0, 300.0, 10.0]], $this->boxes(['top-center' => 'height: 10px; margin: auto 0']));
        self::assertSame([[50.0, -30.0, 300.0, 80.0]], $this->boxes(['top-center' => 'height: 80px']));
        self::assertSame([[40.0, 50.0, 10.0, 200.0]], $this->boxes(['left-middle' => 'width: 10px']));
        self::assertSame([[350.0, 50.0, 10.0, 200.0]], $this->boxes(['right-middle' => 'width: 20%; min-width: 0; max-width: 10px']));
        self::assertSame([[30.0, 45.0, 20.0, 5.0]], $this->boxes(['top-left-corner' => 'width: 20px; height: 5px']));
        self::assertSame([[362.5, 250.0, 25.0, 25.0]], $this->boxes(['bottom-right-corner' => 'width: 50%; height: 50%; margin: 0 auto']));
    }

    #[Test]
    public function sizes_along_a_side_keep_the_centre_box_centred(): void
    {
        self::assertSame([[50.0, 0.0, 30.0, 50.0], [300.0, 0.0, 50.0, 50.0]], $this->boxes(['top-left' => 'width: 10%', 'top-right' => 'width: 50px']));
        self::assertSame(
            [[50.0, 0.0, 100.0, 50.0], [150.0, 0.0, 100.0, 50.0]],
            $this->boxes(['top-left' => 'width: 100px', 'top-center' => '']),
        );
        self::assertSame([[150.0, 0.0, 100.0, 50.0]], $this->boxes(['top-center' => 'width: 100px']));
        self::assertSame([[175.0, 0.0, 50.0, 50.0]], $this->boxes(['top-center' => 'max-width: 50px']));
        self::assertSame([[0.0, 100.0, 50.0, 100.0]], $this->boxes(['left-middle' => 'height: 50%']));
        self::assertSame([[0.0, 210.0, 50.0, 40.0]], $this->boxes(['left-bottom' => 'height: 40px']));
        // min-width takes its share first, and the other box gets what remains.
        self::assertSame([[50.0, 0.0, 250.0, 50.0], [300.0, 0.0, 50.0, 50.0]], $this->boxes(['top-left' => 'min-width: 250px', 'top-right' => '']));
    }

    #[Test]
    public function the_header_is_measured_with_the_real_page_count(): void
    {
        // 18 characters fit the 300px line with one-digit numbers, but not with four.
        $header = self::block('abcdefghijk{page} of {pages}');
        $backend = $this->render(self::document(2), self::options(header: $header));

        self::assertCount(2, $backend->pages);
        self::assertSame(39.8, $backend->texts(1)['abcdefghijk1 of 2'][1] ?? null);
    }
}
