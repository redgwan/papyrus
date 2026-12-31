<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Paged;

use Papyrus\Layout\BlockLayout;
use Papyrus\Layout\Box;
use Papyrus\Layout\Constraints;
use Papyrus\Layout\Footnote;
use Papyrus\Layout\Fragment;
use Papyrus\Layout\LineBuilder;
use Papyrus\Layout\TableModels;
use Papyrus\Limits;
use Papyrus\Paged\FootnotePages;
use Papyrus\Paged\LineCache;
use Papyrus\Paged\PageContent;
use Papyrus\Paged\PageStyles;
use Papyrus\Tests\Unit\Layout\FakeFonts;
use Papyrus\Tests\Unit\Layout\FloatDocuments;
use PHPUnit\Framework\Attributes\Test;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Random documents with footnotes among tables, lists and floats, on pages from 1px high.
 * PAPYRUS_FOOTNOTE_DOCUMENTS=5000 makes a long run of it, and PAPYRUS_FOOTNOTE_SEED=n starts elsewhere.
 */
final class FootnoteFuzzTest extends FootnoteTestCase
{
    private const string CALLS = '<style>::footnote-call { content: "[" counter(footnote) "]" } ::footnote-marker { content: "(" counter(footnote) ")" }</style>';

    private const int WIDTH = 200;

    /** @var array<int, string> the text of each note */
    private array $texts = [];

    #[Test]
    public function every_note_is_printed_once_from_the_page_of_its_call(): void
    {
        [$from, $count] = self::range(150);
        $late = 0;
        for ($seed = $from; $seed < $from + $count; $seed++) {
            $random = new Randomizer(new Mt19937($seed));
            $features = $seed % 3 === 0 ? ['blocks', 'margins', 'avoid', 'orphans', 'breaks', 'edges', 'lists'] : FloatDocuments::ALL;
            $html = $this->withNotes((new FloatDocuments($seed, $features, 2 + $seed % 6))->make()[0], $random, $random->getInt(1, 12));
            foreach ([$random->getInt(1, 40), $random->getInt(41, 200), 400] as $height) {
                $limit = [75, 100, 30][$seed % 3];
                $style = '<style>'.FloatDocuments::STYLE." @page { @footnote { max-height: $limit% } }</style>".self::CALLS;
                $late += $this->check($style.$html, $height, "document $seed on pages of $height");
            }
        }
        fprintf(STDERR, "late $late odd %s\n", json_encode($GLOBALS['odd'] ?? []));
        self::assertLessThan($count * 10, $late, 'Notes that begin on a later page are meant to be rare');
    }

    #[Test]
    public function a_page_of_paragraphs_holds_as_much_as_any_height_would(): void
    {
        [$from, $count] = self::range(60);
        $tried = 0;
        for ($seed = $from; $seed < $from + $count; $seed++) {
            $random = new Randomizer(new Mt19937($seed));
            $html = $this->withNotes((new FloatDocuments($seed, ['orphans', 'none'], 6))->make()[0], $random, 6);
            // Floats are for the other test, and the policy asks for less text.
            $html = (string) preg_replace('/float:(left|right)[^"]*|footnote-policy:block|margin:3px 0 4px/', '', $html);
            $height = $random->getInt(40, 200);
            [$root, $pages, $layout, $styles] = $this->start('<style>'.FloatDocuments::STYLE.' .f { break-inside: avoid } @page { @footnote { max-height: 100% } }</style>'.self::CALLS.$html, $height);
            $token = null;
            $isOpen = false;
            $begun = [];
            while (! $pages->isDone()) {
                $page = $pages->next($styles->page(1), $height);
                if (! $isOpen) {
                    $most = -1;
                    for ($h = 10; $h <= $height; $h += 5) {
                        $flow = $layout($h, $token);
                        $called = array_diff(self::calls($flow), $begun);
                        $room = $height - ($called === [] ? 0 : 10) - $flow->y - $flow->height;
                        foreach ($called as $index) {
                            $room -= $this->heightOf($root, $index, $height);
                        }
                        if (! $flow->moveToNextPage && $room >= -0.01) {
                            if (count(self::lines($flow)) > $most) $bh = $h.json_encode(self::lines($flow));
                            $most = max($most, count(self::lines($flow)));
                            $tried++;
                        }
                    }
                    self::assertGreaterThanOrEqual($most, count(self::lines($page->flow)), "document $seed on pages of $height".(getenv('DBG') ? "\n$html\nmine: h=".$page->flow->height.json_encode(self::lines($page->flow))." best=".$bh : ''));
                }
                $begun = [...$begun, ...array_map(static fn (Footnote $note): int => $note->index, $page->called)];
                $token = $page->flow->breakToken ?? $token;
                $isOpen = $this->isOpen($pages);
            }
        }
        self::assertGreaterThan($count, $tried);
    }

    /** @return int How many notes begin on a later page than their call */
    private function check(string $html, int $height, string $name): int
    {
        [$root, $pages, $layout, $styles] = $this->start($html, $height);
        $calls = $begins = $found = [];
        $flow = '';
        $token = null;
        $lowest = [];
        for ($number = 1; ! $pages->isDone(); $number++) {
            self::assertLessThan(4000, $number, "$name: no end");
            $page = $pages->next($styles->page($number), $height);
            foreach (self::calls($page->flow) as $index) {
                $calls[$index] ??= $number;
            }
            $lowest[$number] = [$token, $page];
            if (getenv('DBG')) fprintf(STDERR, "%d: %s | %s\n", $number, json_encode(self::lines($page->flow)), $page->notes ? json_encode(self::lines($page->notes)) : '');
            $flow .= implode("\n", self::lines($page->flow))."\n";
            $new = [];
            foreach ($page->notes->children[0]->children ?? [] as $note) {
                $text = implode('', self::lines($note));
                if ($note->isFirst) {
                    self::assertSame(1, preg_match('/^\((\d+)\)/', $text, $match), "$name: marker of \"$text\"");
                    $index = (int) $match[1] - 1;
                    self::assertArrayNotHasKey($index, $begins, "$name: note $index begins twice");
                    $begins[$index] = $number;
                    $new[] = $index;
                    $found[$index] = '';
                    $current = $index;
                }
                self::assertTrue(isset($current), "$name: goes on before it begins");
                $found[$current] .= $text;
            }
            $this->checkPlaces($page, $height, "$name, page $number");
            $new = array_values(array_intersect($new, array_map(static fn (Footnote $note): int => $note->index, $page->called)));
            self::assertSame(self::sorted($new), $new, "$name, page $number: order of notes");
            // A page of notes only leaves the text where it was.
            $token = $page->flow->isLast || $page->flow->breakToken !== null ? $page->flow->breakToken : $token;
        }

        ksort($found);
        $expected = [];
        foreach ($this->texts as $index => $text) {
            $expected[$index] = '('.($index + 1).')'.$text;
        }
        $squeeze = static fn (string $text): string => (string) preg_replace('/\s+/', '', $text);
        self::assertSame(array_map($squeeze, $expected), array_map($squeeze, $found), "$name: text of the notes");
        self::assertSame(
            count_chars($squeeze(implode('', self::words($html))), 1),
            count_chars($squeeze((string) preg_replace('/Header|\[\d+\]/', '', $flow)), 1),
            "$name: text",
        );
        $late = 0;
        foreach ($begins as $index => $number) {
            self::assertGreaterThanOrEqual($calls[$index], $number, "$name: note $index before its call");
            if ($number > $calls[$index]) {
                $late++;
                // Only where the page cannot be without the call, however low it is.
                [$from] = $lowest[$calls[$index]];
                $first = $layout(0.05, $from);
                if ($height > 40 && self::calls($first) === []) { $GLOBALS['odd'][] = "$name note $index page {$calls[$index]}"; }
            }
        }

        return $late;
    }

    private function checkPlaces(PageContent $page, int $height, string $name): void
    {
        $area = $page->notes?->children[0];
        if ($area === null) {
            return;
        }
        // On a page this low the area has no edges.
        $margin = $height < 20 ? 0.0 : 5.0;
        $end = $page->flow->y + $page->flow->height;
        if ($area->y > 0 && $end > 0) {
            self::assertLessThanOrEqual($area->y - $margin + 0.02, $end, "$name: text over notes");
        }
        $y = $margin;
        foreach ($area->children as $note) {
            self::assertGreaterThanOrEqual($y - 0.01, $note->y, "$name: notes over each other");
            $y = $note->y + $note->height;
        }
    }

    /** @return array{Box, FootnotePages, \Closure(float, mixed): Fragment, PageStyles} */
    private function start(string $html, int $height): array
    {
        [$root, $setup] = $this->document($html, $height, self::WIDTH);
        $lines = new LineCache(new LineBuilder(new FakeFonts));
        $models = new TableModels($lines, new Limits, $this->warnings);
        /** @var \WeakMap<Box, array{float, int}> $solid */
        $solid = new \WeakMap;
        $styles = new PageStyles($setup, $this->warnings);
        $layout = static fn (float $h, mixed $token): Fragment => (new BlockLayout($lines, $solid, $models))
            ->layoutRoot($root, new Constraints(self::WIDTH, $h, true), $token, $height);

        return [$root, new FootnotePages($root, self::WIDTH, $styles, $lines, $solid, $models, $this->warnings), $layout, $styles];
    }

    private function heightOf(Box $root, int $index, int $page): float
    {
        $note = ($root->notes->needs->footnotes ?? [])[$index];
        $lines = new LineCache(new LineBuilder(new FakeFonts));

        return (new BlockLayout($lines, models: new TableModels($lines, new Limits, $this->warnings)))
            ->layoutFootnote($note->box, new Constraints(self::WIDTH, 1e9, false), null, $page)->height;
    }

    private function isOpen(FootnotePages $pages): bool
    {
        return (bool) (new \ReflectionMethod($pages, 'isOpen'))->invoke($pages);
    }

    /** Puts notes after some of the words, one in $times. */
    private function withNotes(string $html, Randomizer $random, int $times): string
    {
        $this->texts = [];

        return (string) preg_replace_callback('/[A-Z]\d\dx*|Header/', function (array $match) use ($random, $times): string {
            if ($random->getInt(1, $times) > 1) {
                return $match[0];
            }
            $index = count($this->texts);
            $words = array_map(static fn (int $i): string => "n{$index}w$i", range(1, $random->getInt(1, 8) === 1 ? $random->getInt(20, 90) : $random->getInt(1, 9)));
            $this->texts[] = implode('', $words);
            $text = implode(' ', $words);
            $style = ['', '', '', 'break-inside:avoid', 'orphans:2;widows:2', 'footnote-policy:line', 'footnote-policy:block', 'margin:3px 0 4px'][$random->getInt(0, 7)];
            $text = match ($random->getInt(1, 9)) {
                1 => '<div>'.implode('</div><div style="margin-top:4px">', $words).'</div>',
                2 => "<table><tr><td>$text</td></tr></table>",
                3 => "<ul><li>$text</li></ul>",
                default => $text,
            };

            return "$match[0]<span class=f style=\"$style\">$text</span>";
        }, $html);
    }

    /**
     * @return list<int> index of each note called on the page, as printed
     */
    private static function calls(Fragment $flow): array
    {
        preg_match_all('/\[(\d+)\]/', implode('', self::lines($flow)), $matches);

        return array_values(array_unique(array_map(static fn (string $number): int => (int) $number - 1, $matches[1])));
    }

    /** @return list<string> */
    private static function lines(Fragment $fragment): array
    {
        $lines = [];
        foreach ($fragment->lines as $line) {
            $lines[] = implode('', array_column($line->items, 'text'));
        }
        foreach ([...$fragment->floats, ...$fragment->children] as $child) {
            array_push($lines, ...self::lines($child));
        }

        return $lines;
    }

    /** @return array<int, string> */
    private static function words(string $html): array
    {
        return preg_match_all('/[A-Z]\d\dx*/', $html, $matches) > 0 ? $matches[0] : [];
    }

    /**
     * @param  list<int>  $numbers
     * @return list<int>
     */
    private static function sorted(array $numbers): array
    {
        sort($numbers);

        return $numbers;
    }

    /** @return array{int, int} the first document and how many */
    private static function range(int $count): array
    {
        return [(int) (getenv('PAPYRUS_FOOTNOTE_SEED') ?: 1), (int) (getenv('PAPYRUS_FOOTNOTE_DOCUMENTS') ?: $count)];
    }
}
