<?php

declare(strict_types=1);

namespace Papyrus;

/**
 * The time and memory left to the render in progress. Long loops call check(), so that
 * a document too big for the machine ends in an exception rather than a fatal error.
 *
 * @internal
 */
final class Budget
{
    /** hrtime() at which to stop, or null when there is no limit */
    private static ?int $end = null;

    private static float $seconds = 0.0;

    /** Memory that may be in use, which leaves room for what happens between two checks */
    private static int $memory = PHP_INT_MAX;

    /**
     * Runs $work with at most $seconds for it; 0 adds no time limit. An outer limit still applies,
     * and so does max_execution_time, whose fatal error could not be caught.
     *
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    public static function run(float $seconds, \Closure $work): mixed
    {
        $outer = [self::$end, self::$seconds, self::$memory];
        $allowed = 0.9 * (int) ini_get('max_execution_time');
        $seconds = $allowed > 0 && ($seconds <= 0 || $allowed < $seconds) ? $allowed : $seconds;
        if ($seconds > 0) {
            $end = hrtime(true) + (int) min($seconds * 1e9, 1e18);
            if (self::$end === null || $end < self::$end) {
                [self::$end, self::$seconds] = [$end, $seconds];
            }
        }
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        self::$memory = $limit <= 0 ? PHP_INT_MAX : $limit - max(8 << 20, intdiv($limit, 10));
        try {
            return $work();
        } finally {
            [self::$end, self::$seconds, self::$memory] = $outer;
        }
    }

    public static function check(): void
    {
        if (self::$end !== null) {
            self::needTime(0);
        }
        if (memory_get_usage(true) > self::$memory) {
            self::need(0);
        }
    }

    /** Fails unless $seconds more are left, for work that cannot be interrupted. */
    public static function needTime(float $seconds): void
    {
        if (self::$end !== null && hrtime(true) + $seconds * 1e9 > self::$end) {
            $seconds = self::$seconds;
            throw new PapyrusException("Rendering took longer than $seconds seconds (Limits::\$maxSeconds, or max_execution_time in PHP).");
        }
    }

    /** Fails unless $bytes more fit under memory_limit. */
    public static function need(int $bytes): void
    {
        if (memory_get_usage(true) + $bytes <= self::$memory) {
            return;
        }
        // Freed memory may still be held.
        gc_collect_cycles();
        gc_mem_caches();
        if (memory_get_usage(true) + $bytes > self::$memory) {
            throw new PapyrusException('The document needs more memory than memory_limit allows.');
        }
    }
}
