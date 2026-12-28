<?php

declare(strict_types=1);

namespace Papyrus;

/**
 * The time limit of the render in progress. Long loops call check().
 *
 * @internal
 */
final class Deadline
{
    /** hrtime() at which to stop, or null when there is no limit */
    private static ?int $end = null;

    private static float $seconds = 0.0;

    /**
     * Runs $work with at most $seconds for it; 0 adds no limit. An outer limit still applies.
     *
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    public static function run(float $seconds, \Closure $work): mixed
    {
        $outer = [self::$end, self::$seconds];
        if ($seconds > 0) {
            $end = hrtime(true) + (int) min($seconds * 1e9, 1e18);
            if (self::$end === null || $end < self::$end) {
                [self::$end, self::$seconds] = [$end, $seconds];
            }
        }
        try {
            return $work();
        } finally {
            [self::$end, self::$seconds] = $outer;
        }
    }

    public static function check(): void
    {
        if (self::$end !== null && hrtime(true) > self::$end) {
            $seconds = self::$seconds;
            throw new PapyrusException("Rendering took longer than $seconds seconds (Limits::\$maxSeconds).");
        }
    }
}
