<?php

declare(strict_types=1);

namespace Papyrus\Tests\Visual;

use Papyrus\Papyrus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** An imported page must look as a reader shows it in its own file. */
final class ImportTest extends TestCase
{
    use RequiresRenderer;

    private const string FIXTURES = __DIR__.'/../fixtures/import/';

    /** @return iterable<string, array{string}> */
    public static function inputs(): iterable
    {
        foreach (['inherited', 'letterhead', 'filters', 'hybrid', 'classic'] as $name) {
            yield $name => [self::FIXTURES.$name.'.pdf'];
        }
    }

    #[DataProvider('inputs')]
    public function testAMergedPageLooksLikeTheOriginal(string $file): void
    {
        // Form fields are dropped, so the original is drawn without them.
        $expected = Raster::pages((string) file_get_contents($file), '-hide-annotations -cropbox');
        $actual = Raster::pages(Papyrus::html('<p></p>')->append($file)->render()->bytes(), '-hide-annotations');

        self::assertCount(count($expected) + 1, $actual);
        foreach ($expected as $i => $page) {
            self::assertNull(Comparer::compare($page, $actual[$i + 1]), 'page '.($i + 1));
        }
    }
}
