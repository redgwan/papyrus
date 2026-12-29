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

    private const string EXAMPLES = __DIR__.'/../../examples';

    /** Documents that are only looked at, as their text cannot be compared in reading order */
    private const string DOCUMENTS = __DIR__.'/documents';

    /** @return iterable<string, array{string}> */
    public static function documents(): iterable
    {
        foreach (array_keys(Fixtures::ALL) as $name) {
            yield $name => [$name];
        }
        foreach ([...glob(self::EXAMPLES.'/*.html') ?: [], ...glob(self::DOCUMENTS.'/*.html') ?: []] as $file) {
            yield basename($file, '.html') => [basename($file, '.html')];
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

        $directory = is_file(self::DOCUMENTS."/$name.html") ? self::DOCUMENTS : self::EXAMPLES;

        return Papyrus::file("$directory/$name.html")->created(new \DateTimeImmutable('2025-01-01T00:00:00Z'));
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
