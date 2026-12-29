<?php

declare(strict_types=1);

namespace Papyrus\Tests\Performance;

use PHPUnit\Framework\TestCase;

/** Speed and memory limits for long documents. The times are loose, because machines differ. */
final class SpeedTest extends TestCase
{
    public function testFiftyAndTwoHundredPages(): void
    {
        $small = $this->measure(50, 10.0);
        $large = $this->measure(200, 30.0);

        $growth = ($large - $small) / 150;
        fprintf(STDERR, "Memory per further page: %.3f MB\n", $growth);
        self::assertLessThan(0.2, $growth);
    }

    public function testATableOfFiveThousandRows(): void
    {
        $this->measure(112, 30.0, 'table.php', 5000);
    }

    /**
     * @param  int|null  $size  What the script is asked for, if not the number of pages
     * @return float peak memory in MB
     */
    private function measure(int $pages, float $seconds, string $script = 'render.php', ?int $size = null): float
    {
        $command = implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, '-d', 'memory_limit=128M', __DIR__."/$script", (string) ($size ?? $pages)]));
        exec("$command 2>&1", $lines, $status);
        $output = implode("\n", $lines);
        self::assertSame(0, $status, $output);

        /** @var array{pages: int, warnings: list<string>, seconds: float, megabytes: float, limit: string} $report */
        $report = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        fprintf(
            STDERR,
            "\n%d pages: %.2f s, %.1f MB peak, %.1f pages/s\n",
            $report['pages'],
            $report['seconds'],
            $report['megabytes'],
            $report['pages'] / $report['seconds'],
        );
        self::assertSame('128M', $report['limit']);
        self::assertSame([], $report['warnings']);
        self::assertSame($pages, $report['pages']);
        self::assertLessThan(128, $report['megabytes']);
        self::assertLessThan($seconds, $report['seconds']);

        return (float) $report['megabytes'];
    }
}
