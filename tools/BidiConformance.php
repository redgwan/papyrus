<?php

declare(strict_types=1);

namespace Papyrus\Tools;

use Papyrus\Text\Bidi\Bidi;
use Papyrus\Text\Bidi\Unicode;

/** Reads Unicode's BidiTest.txt and BidiCharacterTest.txt and checks Bidi against them. */
final class BidiConformance
{
    private const array CLASSES = [
        'L' => 'L', 'R' => 'R', 'AL' => 'A', 'EN' => 'E', 'ES' => 's', 'ET' => 't', 'AN' => 'n', 'CS' => 'c',
        'NSM' => 'm', 'BN' => 'b', 'B' => 'B', 'S' => 'S', 'WS' => 'W', 'ON' => 'o', 'LRE' => '1', 'RLE' => '2',
        'LRO' => '3', 'RLO' => '4', 'PDF' => '5', 'LRI' => '6', 'RLI' => '7', 'FSI' => '8', 'PDI' => '9',
    ];

    /**
     * @return \Generator<int, array{list<int>, string, int, string, string, string}> Line number => code points,
     *         classes, direction (0, 1 or 2 for the first strong), expected levels and order, and the line
     */
    public static function cases(string $file): \Generator
    {
        $levels = $order = '';
        $handle = fopen($file, 'r') ?: throw new \RuntimeException("cannot read $file");
        for ($number = 1; ($line = fgets($handle)) !== false; $number++) {
            $line = trim($line);
            if (str_starts_with($line, '@Levels:')) {
                $levels = trim(substr($line, 8));
            } elseif (str_starts_with($line, '@Reorder:')) {
                $order = trim(substr($line, 9));
            }
            if ($line === '' || $line[0] === '#' || $line[0] === '@') {
                continue;
            }
            $fields = array_map(trim(...), explode(';', $line));
            if (count($fields) === 2) {
                $classes = implode('', array_map(static fn (string $name): string => self::CLASSES[$name], explode(' ', $fields[0])));
                $codes = array_fill(0, strlen($classes), 0);
                foreach ([1 => 2, 2 => 0, 4 => 1] as $bit => $direction) {
                    if (((int) hexdec($fields[1]) & $bit) !== 0) {
                        yield $number => [$codes, $classes, $direction, $levels, $order, $line];
                    }
                }
            } else {
                $codes = array_map(static fn (string $hex): int => (int) hexdec($hex), explode(' ', $fields[0]));
                $classes = implode('', array_map(Unicode::bidiClass(...), $codes));
                yield $number => [$codes, $classes, (int) $fields[1], $fields[3], $fields[4], $line];
            }
        }
        fclose($handle);
    }

    /** @return array{int, list<string>} How many cases there are, and those that failed */
    public static function run(string $file): array
    {
        $count = 0;
        $failures = [];
        foreach (self::cases($file) as $number => [$codes, $classes, $direction, $levels, $order, $line]) {
            $count++;
            $base = $direction === 2 ? Bidi::paragraphLevel($classes) : $direction;
            $found = Bidi::lineLevels(Bidi::levels($codes, $classes, $base), $classes, 0, strlen($classes), $base);
            $shown = implode(' ', array_map(static fn (int $level): string => $level === Bidi::REMOVED ? 'x' : (string) $level, $found));
            $visual = implode(' ', Bidi::order($found));
            if ($shown !== $levels || $visual !== $order) {
                $failures[] = "line $number: $line => levels $shown, order $visual; expected $levels, $order";
            }
        }

        return [$count, $failures];
    }

    /** Prints every Nth case, with the lines that give BidiTest.txt its expected values. */
    public static function sample(string $file, int $step): void
    {
        $handle = fopen($file, 'r') ?: throw new \RuntimeException("cannot read $file");
        $levels = $order = '';
        $written = '';
        for ($count = 0; ($line = fgets($handle)) !== false;) {
            if (str_starts_with($line, '@Levels:')) {
                $levels = $line;
            } elseif (str_starts_with($line, '@Reorder:')) {
                $order = $line;
            }
            if (trim($line) === '' || $line[0] === '#' || $line[0] === '@' || $count++ % $step !== 0) {
                continue;
            }
            if ($levels.$order !== $written) {
                echo $written = $levels.$order;
            }
            echo $line;
        }
        fclose($handle);
    }
}
