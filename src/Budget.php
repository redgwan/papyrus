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

    /** That room */
    private static int $margin = 0;

    /** Most bytes that one text or attribute of the document has */
    private static int $longest = 0;

    /** Memory for a small object or array in a list, with the growth of the list */
    private const int ITEM_BYTES = 300;

    /** Bytes that are not worth a test, as check() is called often enough for them */
    private const int SMALL = 20_000;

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
        $outer = [self::$end, self::$seconds, self::$memory, self::$margin, self::$longest];
        $allowed = 0.9 * (int) ini_get('max_execution_time');
        $seconds = $allowed > 0 && ($seconds <= 0 || $allowed < $seconds) ? $allowed : $seconds;
        if ($seconds > 0) {
            $end = hrtime(true) + (int) min($seconds * 1e9, 1e18);
            if (self::$end === null || $end < self::$end) {
                [self::$end, self::$seconds] = [$end, $seconds];
            }
        }
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        self::$margin = max(8 << 20, intdiv($limit, 10));
        self::$memory = $limit <= 0 ? PHP_INT_MAX : $limit - self::$margin;
        try {
            return $work();
        } finally {
            [self::$end, self::$seconds, self::$memory, self::$margin, self::$longest] = $outer;
        }
    }

    public static function check(): void
    {
        if (self::$end !== null && hrtime(true) > self::$end) {
            $seconds = self::$seconds;
            throw new PapyrusException("Rendering took longer than $seconds seconds (Limits::\$maxSeconds, or max_execution_time in PHP).");
        }
        if (memory_get_usage(true) > self::$memory) {
            self::free(0);
        }
    }

    /** Fails unless $bytes more fit under memory_limit. */
    public static function need(int $bytes): void
    {
        if ($bytes > self::SMALL && memory_get_usage(true) + $bytes > self::$memory) {
            self::free($bytes);
        }
    }

    private static function free(int $bytes): void
    {
        // Freed memory may still be held. To look for more of it takes memory as well.
        gc_mem_caches();
        if (memory_get_usage(true) <= self::$memory + intdiv(self::$margin, 2)) {
            gc_collect_cycles();
            gc_mem_caches();
        }
        if (memory_get_usage(true) + $bytes > self::$memory) {
            throw new PapyrusException('The document needs more memory than memory_limit allows.');
        }
    }

    /** Notes how long a text or attribute can be: PHP's DOM tells it only by copying it. */
    public static function expectValue(int $bytes): void
    {
        self::$longest = max(self::$longest, $bytes);
    }

    /** Fails unless there is room for copies of any text or attribute. */
    public static function needValue(int $copies = 1): void
    {
        self::need($copies * self::$longest);
    }

    /** Fails unless a list of so many small objects or arrays fits. For loops that do nothing else. */
    public static function needItems(int $count): void
    {
        $bytes = $count * self::ITEM_BYTES;
        if ($bytes > self::SMALL && memory_get_usage(true) + $bytes > self::$memory) {
            self::free($bytes);
        }
    }
}
