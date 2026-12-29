<?php

declare(strict_types=1);

namespace Papyrus\Tests\Visual;

use Papyrus\Document;
use Papyrus\Papyrus;
use Papyrus\Tests\EndToEnd\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Compares what the sample documents look like with the pictures in reference/.
 * "composer visual:update" rewrites the pictures; nothing else does.
 */
final class VisualTest extends TestCase
{
    use RequiresRenderer;

    private const string REFERENCES = __DIR__.'/reference';

    private const string FAILURES = __DIR__.'/../../build/visual';

    /** Folders of further documents */
    private const array FOLDERS = [__DIR__.'/../../examples', __DIR__.'/documents'];

    /** @return iterable<string, array{string}> */
    public static function documents(): iterable
    {
        foreach (array_keys(Fixtures::ALL) as $name) {
            yield $name => [$name];
        }
        foreach (self::FOLDERS as $folder) {
            foreach (glob("$folder/*.html") ?: [] as $file) {
                // An example named like a fixture gets its own reference, so that neither overwrites the other
                $name = basename($file, '.html');
                $key = isset(Fixtures::ALL[$name]) ? "example-$name" : $name;
                yield $key => [$key];
            }
        }
    }

    #[DataProvider('documents')]
    public function testLooksLikeItsReference(string $name): void
    {
        $pages = Raster::pages(self::document($name)->render()->bytes());
        if (getenv('PAPYRUS_VISUAL_UPDATE') === '1') {
            self::update($name, $pages);
            self::assertFileExists(self::REFERENCES."/$name.json");

            return;
        }
        $hint = 'run "composer visual:update", look at the pictures and commit them';
        $json = self::REFERENCES."/$name.json";
        if (! is_file($json)) {
            self::fail("No reference for $name: $hint");
        }
        /** @var list<array<int, int>> $colours flat colours, one entry per page */
        $colours = json_decode((string) file_get_contents($json), true, flags: JSON_THROW_ON_ERROR);

        $problems = [];
        array_map(unlink(...), glob(self::FAILURES."/$name-[0-9]*.png") ?: []);
        if (count($pages) !== count($colours)) {
            $problems[] = sprintf('%d pages, expected %d', count($pages), count($colours));
        }
        foreach ($pages as $i => $actual) {
            $page = $name.'-'.($i + 1);
            $file = self::REFERENCES."/$page.png";
            if (! isset($colours[$i])) {
                self::write($actual, "$page-actual");

                continue;
            }
            if (! is_file($file)) {
                self::fail("No reference $page.png: $hint");
            }
            $expected = Raster::load($file, $colours[$i]);
            $problem = Comparer::compare($expected, $actual);
            if ($problem !== null) {
                self::write($actual, "$page-actual");
                self::write($expected, "$page-reference");
                imagepng(Comparer::difference($expected, $actual), self::FAILURES."/$page-difference.png");
                $problems[] = "page ".($i + 1).": $problem; see build/visual/$page-{actual,reference,difference}.png";
            }
        }

        self::assertSame([], $problems, "$name looks different. If the change is intended, $hint.\n".implode("\n", $problems));
    }

    private static function document(string $name): Document
    {
        if (isset(Fixtures::ALL[$name])) {
            return Fixtures::document($name);
        }

        $file = str_starts_with($name, 'example-') && isset(Fixtures::ALL[substr($name, 8)]) ? substr($name, 8) : $name;
        $folder = is_file(self::FOLDERS[0]."/$file.html") ? self::FOLDERS[0] : self::FOLDERS[1];

        return Papyrus::file("$folder/$file.html")->created(new \DateTimeImmutable('2025-01-01T00:00:00Z'));
    }

    /** @param  list<Page>  $pages */
    private static function update(string $name, array $pages): void
    {
        if (! is_dir(self::REFERENCES)) {
            mkdir(self::REFERENCES, 0777, true);
        }
        array_map(unlink(...), glob(self::REFERENCES."/$name-[0-9]*.png") ?: []);
        $colours = [];
        foreach ($pages as $i => $page) {
            Raster::save($page, self::REFERENCES."/$name-".($i + 1).'.png');
            $colours[] = (object) $page->colours;
        }
        file_put_contents(self::REFERENCES."/$name.json", json_encode($colours, JSON_THROW_ON_ERROR)."\n");
    }

    private static function write(Page $page, string $name): void
    {
        if (! is_dir(self::FAILURES)) {
            mkdir(self::FAILURES, 0777, true);
        }
        Raster::save($page, self::FAILURES."/$name.png");
    }
}
