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

/**
 * Random documents with floats, in random page heights. PAPYRUS_FLOAT_DOCUMENTS=5000 makes a long
 * run of it, and PAPYRUS_FLOAT_SEED=n starts elsewhere.
 */
final class FloatFuzzTest extends FloatTestCase
{
    private const float WIDTH = 200.0;

    #[Test]
    public function everyWordStandsOnOnePageAndEveryPageGoesOn(): void
    {
        $from = (int) (getenv('PAPYRUS_FLOAT_SEED') ?: 1);
        $count = (int) (getenv('PAPYRUS_FLOAT_DOCUMENTS') ?: 250);
        for ($seed = $from; $seed < $from + $count; $seed++) {
            [$html] = (new FloatDocuments($seed, size: 2 + $seed % 7))->make();
            foreach ([21 + $seed * 7 % 40, 61 + $seed * 13 % 150] as $height) {
                $this->check($html, (float) $height, "document $seed on pages of $height");
            }
        }
    }

    private function check(string $html, float $height, string $name): void
    {
        $root = $this->build('<style>'.FloatDocuments::STYLE.'</style>'.$html);
        $cache = new LineCache(new LineBuilder(new FakeFonts));
        $models = new TableModels($cache, new Limits, $this->warnings);
        $constraints = new Constraints(self::WIDTH, $height, true);
        $pages = [];
        $token = null;
        do {
            $cache->nextPage();
            $page = (new BlockLayout($cache, models: $models))->layoutRoot($root, $constraints, $token);
            if (count($pages) < 4) {
                // Whoever lays a page out twice, as for footnotes, gets the same page.
                $again = (new BlockLayout($cache, models: $models))->layoutRoot($root, $constraints, $token);
                self::assertSame(self::words([$page]), self::words([$again]), "$name: words the second time");
                self::assertSame(self::floats([$page]), self::floats([$again]), "$name: floats the second time");
                self::assertEquals($page->breakToken, $again->breakToken, "$name: break the second time");
            }
            self::assertFalse($token !== null && $page->breakToken == $token, "$name: page ".count($pages).' makes no progress');
            self::assertLessThan(2000, count($pages), "$name: no end");
            $pages[] = $page;
            $token = $page->breakToken;
        } while ($token !== null);

        $expected = self::sorted(preg_match_all('/[A-Z]\d\dx*/', $html, $matches) > 0 ? $matches[0] : []);
        $found = [];
        foreach (self::words($pages) as $words) {
            foreach (array_keys($words) as $word) {
                // The key of a word that a page holds twice ends with "+".
                $found[] = str_starts_with((string) $word, 'Header') ? '' : rtrim((string) $word, '+');
            }
        }
        // Long words may be broken, which leaves all their letters and one beginning.
        self::assertSame(count_chars(implode('', $expected), 1), count_chars(implode('', $found), 1), "$name: letters");
        self::assertSame(
            array_map(static fn (string $word): string => substr($word, 0, 3), $expected),
            self::sorted(array_map(static fn (string $word): string => substr($word, 0, 3), array_filter($found, static fn (string $word): bool => preg_match('/^[A-Z]\d\d/', $word) === 1))),
            "$name: words",
        );
    }

    /**
     * @param  array<int, string>  $words
     * @return list<string>
     */
    private static function sorted(array $words): array
    {
        sort($words);

        return $words;
    }
}
