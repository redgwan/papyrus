<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Rows with strings or page counter changes, many to a page. */
final class TableMarksTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function marks(): iterable
    {
        yield 'page counter' => ['counter-increment: page 1'];
        yield 'string' => ['string-set: a "x"'];
    }

    #[Test]
    #[DataProvider('marks')]
    public function twenty_thousand_rows_with_marks_fit_in_128_megabytes(string $declaration): void
    {
        $script = 'require $argv[1];'
            .'$html = "<style>table { border-spacing: 0 } tr { ".$argv[2]." }</style><table>".str_repeat("<tr></tr>", 20000).str_repeat("<tr><td>x</td></tr>", 5000)."</table>";'
            .'echo Papyrus\Papyrus::html($html)->render()->pageCount() > 1 ? "rendered" : "one page";';
        $process = proc_open(
            [PHP_BINARY, '-d', 'memory_limit=128M', '-r', $script, '--', dirname(__DIR__, 2).'/vendor/autoload.php', $declaration],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
        proc_close($process);

        self::assertSame('rendered', $output);
    }
}
