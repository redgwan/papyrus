<?php

declare(strict_types=1);

namespace Papyrus\Tests;

/** Measures computing time, so that other programs on a busy machine do not count. */
final class CpuTime
{
    /** @return float seconds */
    public static function of(\Closure $work): float
    {
        $start = self::now();
        $work();

        return self::now() - $start;
    }

    private static function now(): float
    {
        $usage = getrusage() ?: throw new \RuntimeException('getrusage() is not available.');

        return $usage['ru_utime.tv_sec'] + $usage['ru_utime.tv_usec'] / 1e6;
    }
}
