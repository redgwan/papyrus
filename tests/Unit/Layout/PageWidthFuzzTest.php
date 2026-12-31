<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Layout\BlockLayout;
use Papyrus\Layout\Constraints;
use Papyrus\Layout\Fragment;
use Papyrus\Layout\LineBuilder;
use Papyrus\Layout\TableModels;
use Papyrus\Limits;
use Papyrus\Paged\LineCache;
use PHPUnit\Framework\Attributes\Test;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Random documents on pages of which each is another width and height, as named pages make them.
 * PAPYRUS_WIDTH_DOCUMENTS=5000 makes a long run of it, and PAPYRUS_WIDTH_SEED=n starts elsewhere.
 */
final class PageWidthFuzzTest extends FloatTestCase
{
    /** Without what lays boxes over each other on purpose, or makes them too wide for a narrow container. */
    private const array CLEAR = ['blocks', 'clear', 'avoid', 'nested', 'middle', 'contexts', 'orphans', 'breaks'];

    #[Test]
    public function every_word_stands_once_on_pages_of_changing_width(): void
    {
        foreach (self::seeds() as $seed) {
            [$html] = (new FloatDocuments($seed, size: 2 + $seed % 7))->make();
            $pages = $this->paged($html, $seed);

            self::assertSame(self::expected($html), self::sorted($this->found($pages, $html, $seed)), "document $seed");
        }
    }

    #[Test]
    public function nothing_stands_over_anything_else(): void
    {
        foreach (self::seeds() as $seed) {
            [$html] = (new FloatDocuments($seed, self::CLEAR, 2 + $seed % 7))->make();
            // Text in a narrow box would otherwise run out of it.
            foreach ($this->paged('<style>* { overflow-wrap: anywhere; max-width: 100% }</style>'.$html, $seed, 15) as $number => $page) {
                $words = self::words([$page])[0];
                $rows = [];
                foreach ($words as $word => [$x, $y]) {
                    $rows[(int) round($y)][] = [$x, $x + 10 * strlen(rtrim((string) $word, '+')), $word];
                }
                foreach ($rows as $row) {
                    sort($row);
                    foreach ($row as $i => [$x, , $word]) {
                        self::assertGreaterThanOrEqual($row[$i - 1][1] ?? -INF, $x + 0.01, "document $seed, page $number: $word over another word");
                    }
                }
            }
        }
    }

    #[Test]
    public function text_without_floats_stays_in_order(): void
    {
        foreach (self::seeds() as $seed) {
            [$html] = (new FloatDocuments($seed, ['blocks', 'margins', 'avoid', 'nested', 'middle', 'orphans', 'breaks', 'long', 'edges', 'lists', 'contexts'], 2 + $seed % 7))->make();
            $html = str_replace('float:', 'x:', $html);

            preg_match_all('/[A-Z]\d\d/', $html, $matches);
            self::assertSame($matches[0], $this->found($this->paged($html, $seed), $html, $seed), "document $seed");
        }
    }

    /** @return iterable<int> */
    private static function seeds(): iterable
    {
        $from = (int) (getenv('PAPYRUS_WIDTH_SEED') ?: 1);

        return range($from, $from + (int) (getenv('PAPYRUS_WIDTH_DOCUMENTS') ?: 200) - 1);
    }

    /** @return list<Fragment> */
    private function paged(string $html, int $seed, int $narrowest = 4): array
    {
        $random = new Randomizer(new Mt19937($seed));
        $root = $this->build('<style>'.FloatDocuments::STYLE.'</style>'.$html);
        $cache = new LineCache(new LineBuilder(new FakeFonts));
        $models = new TableModels($cache, new Limits, $this->warnings);
        $pages = [];
        $token = null;
        do {
            $cache->nextPage();
            $constraints = new Constraints(10.0 * $random->getInt($narrowest, 30), (float) $random->getInt(21, 160), true);
            $page = (new BlockLayout($cache, models: $models))->layoutRoot($root, $constraints, $token);
            self::assertFalse($token !== null && $page->breakToken == $token, "document $seed: page ".count($pages).' makes no progress');
            self::assertLessThan(2000, count($pages), "document $seed: no end");
            $pages[] = $page;
            $token = $page->breakToken;
        } while ($token !== null);

        return $pages;
    }

    /**
     * The beginnings of the words found, in order. A long word may be broken, but keeps its letters.
     *
     * @param  list<Fragment>  $pages
     * @return list<string>
     */
    private function found(array $pages, string $html, int $seed): array
    {
        $text = '';
        foreach (self::words($pages) as $words) {
            foreach (array_keys($words) as $word) {
                $text .= rtrim((string) $word, '+');
            }
        }
        $text = str_replace('Header', '', $text);
        preg_match_all('/[A-Z]\d\dx*/', $html, $matches);
        self::assertSame(count_chars(implode('', $matches[0]), 1), count_chars($text, 1), "document $seed: letters");
        preg_match_all('/[A-Z]\d\d/', $text, $matches);

        return $matches[0];
    }

    /** @return list<string> */
    private static function expected(string $html): array
    {
        preg_match_all('/[A-Z]\d\d/', $html, $matches);

        return self::sorted($matches[0]);
    }

    /**
     * @param  list<string>  $words
     * @return list<string>
     */
    private static function sorted(array $words): array
    {
        sort($words);

        return $words;
    }
}
