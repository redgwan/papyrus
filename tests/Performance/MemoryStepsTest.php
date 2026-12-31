<?php

declare(strict_types=1);

namespace Papyrus\Tests\Performance;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Between two checks of Budget memory grows by less than Budget keeps free. The tool measures
 * more documents than these, some of which take long.
 */
final class MemoryStepsTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function documents(): iterable
    {
        foreach (['paragraphs drawn', 'cells', 'one wide running element', 'arabic', 'lines', 'tokens', 'header groups', 'words', 'narrow floats', 'tiles', 'tiles in a group', 'invalid bytes', 'large pictures'] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('documents')]
    public function testMemoryGrowsInSmallSteps(string $name): void
    {
        exec(implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, dirname(__DIR__, 2).'/tools/memory-steps.php', $name])).' 2>&1', $output, $status);

        self::assertSame(0, $status, implode("\n", $output));
        self::assertStringStartsWith('ok', $output[0] ?? '');
    }
}
