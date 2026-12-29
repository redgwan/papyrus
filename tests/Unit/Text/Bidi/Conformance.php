<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Text\Bidi;

use Papyrus\Text\Bidi\Bidi;
use Papyrus\Text\Bidi\BidiData;

/** Runs the cases of Unicode's BidiTest.txt and BidiCharacterTest.txt. */
final class Conformance
{
    private const array CLASSES = [
        'L' => 'L', 'R' => 'R', 'AL' => 'A', 'EN' => 'E', 'ES' => 'e', 'ET' => 't', 'AN' => 'n', 'CS' => 'c', 'NSM' => 'm',
        'BN' => 'N', 'B' => 'B', 'S' => 'S', 'WS' => 'W', 'ON' => 'O', 'LRE' => '1', 'LRO' => '2', 'RLE' => '3',
        'RLO' => '4', 'PDF' => '5', 'LRI' => '6', 'RLI' => '7', 'FSI' => '8', 'PDI' => '9',
    ];

    /**
     * @param  iterable<string>  $lines  Of BidiTest.txt
     * @return array{int, list<string>} Cases run, and those that failed
     */
    public static function classes(iterable $lines): array
    {
        $levels = $order = [];
        $count = 0;
        $failed = [];
        foreach ($lines as $line) {
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if ($line[0] === '@') {
                [$name, $value] = explode(':', $line, 2) + [1 => ''];
                $value = preg_split('/\s+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                if ($name === '@Levels') {
                    $levels = $value;
                } elseif ($name === '@Reorder') {
                    $order = array_map(intval(...), $value);
                }

                continue;
            }
            [$types, $bits] = explode(';', $line);
            $classes = implode('', array_map(static fn (string $t): string => self::CLASSES[$t], preg_split('/\s+/', trim($types)) ?: []));
            foreach ([1 => -1, 2 => 0, 4 => 1] as $bit => $base) {
                if (((int) trim($bits) & $bit) === 0) {
                    continue;
                }
                $count++;
                $base = $base < 0 ? Bidi::paragraphLevel($classes) : $base;
                $wrong = self::compare($classes, Bidi::levels($classes, $base), $base, $levels, $order);
                if ($wrong !== null) {
                    $failed[] = "$line (level $base): $wrong";
                }
            }
        }

        return [$count, $failed];
    }

    /**
     * @param  iterable<string>  $lines  Of BidiCharacterTest.txt
     * @return array{int, list<string>}
     */
    public static function characters(iterable $lines): array
    {
        $count = 0;
        $failed = [];
        foreach ($lines as $line) {
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            [$codes, $direction, $paragraph, $levels, $order] = explode(';', $line);
            $text = '';
            $brackets = [];
            foreach (explode(' ', $codes) as $i => $code) {
                $code = (int) hexdec($code);
                $text .= mb_chr($code, 'UTF-8');
                if (isset(BidiData::OPENING[$code]) || isset(BidiData::CLOSING[$code])) {
                    $brackets[$i] = $code;
                }
            }
            $classes = Bidi::classes($text);
            $base = $direction === '2' ? Bidi::paragraphLevel($classes) : (int) $direction;
            $count++;
            $wrong = $base !== (int) $paragraph ? "paragraph level $base" : self::compare(
                $classes,
                Bidi::levels($classes, $base, $brackets),
                $base,
                explode(' ', $levels),
                array_map(intval(...), preg_split('/ /', $order, -1, PREG_SPLIT_NO_EMPTY) ?: []),
            );
            if ($wrong !== null) {
                $failed[] = "$line: $wrong";
            }
        }

        return [$count, $failed];
    }

    /**
     * @param  list<string>  $levels  "x" for a character that X9 removes
     * @param  list<int>  $order
     */
    private static function compare(string $classes, string $resolved, int $base, array $levels, array $order): ?string
    {
        $line = Bidi::lineLevels($classes, $resolved, $base);
        $got = $kept = $positions = [];
        foreach (str_split($line) as $i => $level) {
            $removed = str_contains('12345N', $classes[$i]);
            $got[] = $removed ? 'x' : (string) ord($level);
            if (! $removed) {
                $kept[] = ord($level);
                $positions[] = $i;
            }
        }
        if ($got !== $levels) {
            return 'levels '.implode(' ', $got);
        }
        $shown = array_map(static fn (int $i): int => $positions[$i], Bidi::order($kept));

        return $shown === $order ? null : 'order '.implode(' ', $shown);
    }
}
