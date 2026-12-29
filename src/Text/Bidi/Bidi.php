<?php

declare(strict_types=1);

namespace Papyrus\Text\Bidi;

use Papyrus\Budget;

/**
 * The Unicode Bidirectional Algorithm (UAX #9) up to rule L2. Classes are strings with one byte
 * per character, as Unicode::bidiClass() gives them. The time taken grows with the length of the
 * paragraph, not with its square.
 */
final class Bidi
{
    private const int MAX_DEPTH = 125;

    private const int BRACKET_STACK = 63;

    /** Memory that the analysis takes for each character, and for each change of level on top */
    private const int CHARACTER_BYTES = 48;

    private const int RUN_BYTES = 400;

    /** Stands for the level of a character that rule X9 removes */
    public const int REMOVED = -1;

    /** The level of a paragraph, from its first strong character (rules P2 and P3). */
    public static function paragraphLevel(string $classes): int
    {
        $isolates = 0;
        for ($i = 0, $length = strlen($classes); $i < $length; $i++) {
            $class = $classes[$i];
            if ($class === '6' || $class === '7' || $class === '8') {
                $isolates++;
            } elseif ($class === '9') {
                $isolates = max(0, $isolates - 1);
            } elseif ($isolates === 0 && ($class === 'L' || $class === 'R' || $class === 'A')) {
                return $class === 'L' ? 0 : 1;
            } elseif ($class === 'B') {
                break;
            }
        }

        return 0;
    }

    /**
     * The embedding level of each character of a paragraph, after the implicit rules.
     *
     * @param list<int>    $codes   Code points, which only the bracket rule looks at
     * @param string       $classes The class of each
     * @param int          $base    Level of the paragraph
     *
     * @return list<int> REMOVED for the embedding controls and boundary neutrals
     */
    public static function levels(array $codes, string $classes, int $base): array
    {
        $length = strlen($classes);
        $types = $classes;
        $levels = self::explicit($classes, $types, $base);
        $matches = self::isolatePairs($classes);
        foreach (self::sequences($classes, $levels, $matches) as $sequence) {
            Budget::check();
            self::resolve($sequence, $codes, $classes, $types, $levels, $base, $matches);
        }
        // Rules I1 and I2
        for ($i = 0; $i < $length; $i++) {
            $level = $levels[$i];
            if ($level === self::REMOVED) {
                continue;
            }
            $type = $types[$i];
            if (($level & 1) === 0) {
                $levels[$i] = $level + ($type === 'R' ? 1 : ($type === 'n' || $type === 'E' ? 2 : 0));
            } elseif ($type === 'L' || $type === 'n' || $type === 'E') {
                $levels[$i] = $level + 1;
            }
        }

        return array_values($levels);
    }

    /**
     * Rule L1 for one line: separators, and white space before them or at the end, go back to the
     * level of the paragraph.
     *
     * @param list<int> $levels  Of the whole paragraph
     * @param string    $classes Original classes of the whole paragraph
     *
     * @return list<int> Of the line
     */
    public static function lineLevels(array $levels, string $classes, int $start, int $end, int $base): array
    {
        $line = array_slice($levels, $start, $end - $start);
        $trailing = true;
        for ($i = $end - 1; $i >= $start; $i--) {
            $class = $classes[$i];
            if ($class === 'S' || $class === 'B') {
                $trailing = true;
                $line[$i - $start] = $base;
            } elseif (str_contains('W6789', $class) || $line[$i - $start] === self::REMOVED) {
                if ($trailing && $line[$i - $start] !== self::REMOVED) {
                    $line[$i - $start] = $base;
                }
            } else {
                $trailing = false;
            }
        }

        return array_values($line);
    }

    /**
     * Rule L2: the order in which to draw things from left to right.
     *
     * @param list<int> $levels
     *
     * @return list<int> Indices into $levels, without the REMOVED ones
     */
    public static function order(array $levels): array
    {
        $order = [];
        $highest = 0;
        $lowestOdd = self::MAX_DEPTH + 2;
        foreach ($levels as $i => $level) {
            if ($level === self::REMOVED) {
                continue;
            }
            $order[] = $i;
            $highest = max($highest, $level);
            if (($level & 1) === 1) {
                $lowestOdd = min($lowestOdd, $level);
            }
        }
        $count = count($order);
        for ($level = $highest; $level >= $lowestOdd; $level--) {
            Budget::check();
            for ($i = 0; $i < $count; $i++) {
                if ($levels[$order[$i]] < $level) {
                    continue;
                }
                for ($end = $i + 1; $end < $count && $levels[$order[$end]] >= $level; $end++);
                for ($a = $i, $b = $end - 1; $a < $b; $a++, $b--) {
                    [$order[$a], $order[$b]] = [$order[$b], $order[$a]];
                }
                $i = $end - 1;
            }
        }

        return array_values($order);
    }

    /**
     * Rules X1 to X9. Overrides are written into $types.
     *
     * @return list<int>
     */
    private static function explicit(string $classes, string &$types, int $base): array
    {
        $levels = [];
        /** @var list<array{int, string, bool}> $stack level, override ('' for none), isolate */
        $stack = [[$base, '', false]];
        $overflowIsolates = $overflowEmbeddings = $isolates = 0;
        $firstStrong = self::firstStrongIsolates($classes);
        for ($i = 0, $length = strlen($classes); $i < $length; $i++) {
            $class = $classes[$i];
            [$level, $override] = $stack[count($stack) - 1];
            switch ($class) {
                case '1':
                case '2':
                case '3':
                case '4':
                case '6':
                case '7':
                case '8':
                    $isolate = $class >= '6';
                    if ($class === '8') {
                        $class = isset($firstStrong[$i]) ? '7' : '6';
                    }
                    if ($isolate) {
                        $levels[] = $level;
                        if ($override !== '') {
                            $types[$i] = $override;
                        }
                    } else {
                        $levels[] = self::REMOVED;
                    }
                    $rtl = $class === '2' || $class === '4' || $class === '7';
                    $next = $rtl ? ($level + 1) | 1 : ($level + 2) & ~1;
                    if ($next <= self::MAX_DEPTH && $overflowIsolates === 0 && $overflowEmbeddings === 0) {
                        $isolates += $isolate ? 1 : 0;
                        $stack[] = [$next, match ($class) { '3' => 'L', '4' => 'R', default => '' }, $isolate];
                    } elseif ($isolate) {
                        $overflowIsolates++;
                    } elseif ($overflowIsolates === 0) {
                        $overflowEmbeddings++;
                    }
                    break;
                case '9':
                    if ($overflowIsolates > 0) {
                        $overflowIsolates--;
                    } elseif ($isolates > 0) {
                        $overflowEmbeddings = 0;
                        while (!$stack[count($stack) - 1][2]) {
                            array_pop($stack);
                        }
                        array_pop($stack);
                        $isolates--;
                    }
                    [$level, $override] = $stack[count($stack) - 1];
                    $levels[] = $level;
                    if ($override !== '') {
                        $types[$i] = $override;
                    }
                    break;
                case '5':
                    $levels[] = self::REMOVED;
                    if ($overflowIsolates === 0) {
                        if ($overflowEmbeddings > 0) {
                            $overflowEmbeddings--;
                        } elseif (!$stack[count($stack) - 1][2] && count($stack) > 1) {
                            array_pop($stack);
                        }
                    }
                    break;
                case 'B':
                    $levels[] = $base;
                    $stack = [[$base, '', false]];
                    $overflowIsolates = $overflowEmbeddings = $isolates = 0;
                    break;
                case 'b':
                    $levels[] = self::REMOVED;
                    break;
                default:
                    $levels[] = $level;
                    if ($override !== '') {
                        $types[$i] = $override;
                    }
            }
        }

        return $levels;
    }

    /**
     * Rule X5c, found for all first strong isolates at once, as looking ahead from each would take
     * too long.
     *
     * @return array<int, true> Those whose first strong character is right to left
     */
    private static function firstStrongIsolates(string $classes): array
    {
        $found = $open = [];
        for ($i = 0, $length = strlen($classes); $i < $length; $i++) {
            $class = $classes[$i];
            if ($class === '6' || $class === '7' || $class === '8') {
                $open[] = $class === '8' ? $i : -1;
            } elseif ($class === '9') {
                array_pop($open);
            } elseif ($class === 'B') {
                $open = [];
            } elseif (($class === 'L' || $class === 'R' || $class === 'A') && $open !== [] && $open[count($open) - 1] >= 0) {
                if ($class !== 'L') {
                    $found[$open[count($open) - 1]] = true;
                }
                $open[count($open) - 1] = -1;
            }
        }

        return $found;
    }

    /** @return array<int, int> Isolate initiator => its PDI (BD9) */
    private static function isolatePairs(string $classes): array
    {
        $pairs = $open = [];
        for ($i = 0, $length = strlen($classes); $i < $length; $i++) {
            $class = $classes[$i];
            if ($class === '6' || $class === '7' || $class === '8') {
                $open[] = $i;
            } elseif ($class === '9' && $open !== []) {
                $pairs[(int) array_pop($open)] = $i;
            } elseif ($class === 'B') {
                $open = [];
            }
        }

        return $pairs;
    }

    /**
     * The isolating run sequences of rule X10, each as the positions of its characters.
     *
     * @param list<int>       $levels
     * @param array<int, int> $matches
     *
     * @return list<non-empty-list<int>>
     */
    private static function sequences(string $classes, array $levels, array $matches): array
    {
        // Short runs take far more memory than the text in them, so count before building them.
        $changes = 0;
        $level = null;
        foreach ($levels as $found) {
            if ($found !== $level && $found !== self::REMOVED) {
                $level = $found;
                $changes++;
            }
        }
        Budget::need(count($levels) * self::CHARACTER_BYTES + $changes * self::RUN_BYTES);

        $runs = [];
        $run = [];
        $level = null;
        foreach ($levels as $i => $found) {
            if ($found === self::REMOVED) {
                continue;
            }
            if ($found !== $level && $run !== []) {
                $runs[] = $run;
                $run = [];
            }
            $level = $found;
            $run[] = $i;
        }
        if ($run !== []) {
            $runs[] = $run;
        }

        $startingAt = [];
        foreach ($runs as $r => $positions) {
            $startingAt[$positions[0]] = $r;
        }
        $continues = [];
        foreach ($matches as $pdi) {
            if (isset($startingAt[$pdi])) {
                $continues[$startingAt[$pdi]] = true;
            }
        }
        $sequences = [];
        foreach ($runs as $r => $positions) {
            if (isset($continues[$r])) {
                continue;
            }
            $sequence = $positions;
            while (isset($matches[$last = $sequence[count($sequence) - 1]], $startingAt[$matches[$last]])) {
                foreach ($runs[$startingAt[$matches[$last]]] as $position) {
                    $sequence[] = $position;
                }
            }
            $sequences[] = $sequence;
        }

        return $sequences;
    }

    /**
     * Rules X10 (sos and eos), W1 to W7 and N0 to N2 for one isolating run sequence.
     *
     * @param non-empty-list<int> $sequence
     * @param list<int>           $codes
     * @param list<int>           $levels
     * @param array<int, int>     $matches
     */
    private static function resolve(array $sequence, array $codes, string $classes, string &$types, array $levels, int $base, array $matches): void
    {
        $count = count($sequence);
        $first = $sequence[0];
        $last = $sequence[$count - 1];
        $level = $levels[$first];
        for ($i = $first - 1; $i >= 0 && $levels[$i] === self::REMOVED; $i--);
        $before = max($level, $i >= 0 ? $levels[$i] : $base);
        $after = $base;
        if (!(str_contains('678', $classes[$last]) && !isset($matches[$last]))) {
            for ($i = $last + 1, $length = strlen($classes); $i < $length && $levels[$i] === self::REMOVED; $i++);
            $after = $i < $length ? $levels[$i] : $base;
        }
        $sos = ($before & 1) === 1 ? 'R' : 'L';
        $eos = (max($level, $after) & 1) === 1 ? 'R' : 'L';

        $t = '';
        foreach ($sequence as $position) {
            $t .= $types[$position];
        }

        // W1 to W3
        $previous = $sos;
        $strong = $sos;
        for ($i = 0; $i < $count; $i++) {
            $type = $t[$i];
            if ($type === 'm') {
                $type = str_contains('6789', $previous) ? 'o' : $previous;
                $t[$i] = $type;
            }
            $previous = $type;
            if ($type === 'L' || $type === 'R' || $type === 'A') {
                $strong = $type;
            } elseif ($type === 'E' && $strong === 'A') {
                $t[$i] = 'n';
            }
        }
        $t = str_replace('A', 'R', $t);
        // W4
        for ($i = 1; $i < $count - 1; $i++) {
            $type = $t[$i];
            if (($type === 's' || $type === 'c') && $t[$i - 1] === 'E' && $t[$i + 1] === 'E') {
                $t[$i] = 'E';
            } elseif ($type === 'c' && $t[$i - 1] === 'n' && $t[$i + 1] === 'n') {
                $t[$i] = 'n';
            }
        }
        // W5 and W6
        for ($i = 0; $i < $count; $i++) {
            if ($t[$i] !== 't') {
                continue;
            }
            $end = $i + strspn($t, 't', $i);
            $type = ($i > 0 && $t[$i - 1] === 'E') || ($end < $count && $t[$end] === 'E') ? 'E' : 'o';
            for (; $i < $end; $i++) {
                $t[$i] = $type;
            }
            $i--;
        }
        $t = str_replace(['s', 'c'], 'o', $t);
        // W7
        $strong = $sos;
        for ($i = 0; $i < $count; $i++) {
            if ($t[$i] === 'L' || $t[$i] === 'R') {
                $strong = $t[$i];
            } elseif ($t[$i] === 'E' && $strong === 'L') {
                $t[$i] = 'L';
            }
        }

        self::brackets($sequence, $codes, $classes, $t, $sos, ($level & 1) === 1 ? 'R' : 'L');

        // N1 and N2
        $neutral = 'BSWo6789';
        $embedding = ($level & 1) === 1 ? 'R' : 'L';
        for ($i = 0; $i < $count; $i++) {
            $span = strspn($t, $neutral, $i);
            if ($span === 0) {
                continue;
            }
            $end = $i + $span;
            $left = $i === 0 ? $sos : ($t[$i - 1] === 'L' ? 'L' : 'R');
            $right = $end === $count ? $eos : ($t[$end] === 'L' ? 'L' : 'R');
            $type = $left === $right ? $left : $embedding;
            for (; $i < $end; $i++) {
                $t[$i] = $type;
            }
            $i--;
        }

        foreach ($sequence as $i => $position) {
            $types[$position] = $t[$i];
        }
    }

    /**
     * Rule N0: a pair of brackets takes the direction of what is inside or before it.
     *
     * @param non-empty-list<int> $sequence
     * @param list<int>           $codes
     */
    private static function brackets(array $sequence, array $codes, string $classes, string &$t, string $sos, string $embedding): void
    {
        // BD16
        $stack = $pairs = [];
        $depth = 0;
        foreach ($sequence as $i => $position) {
            if ($t[$i] !== 'o') {
                continue;
            }
            $code = $codes[$position];
            $bracket = BidiData::BRACKETS[$code] ?? null;
            if ($bracket === null) {
                continue;
            }
            [$other, $opens] = $bracket;
            if ($opens) {
                if ($depth === self::BRACKET_STACK) {
                    break;
                }
                $stack[$depth++] = [self::canonical($other), $i];
                continue;
            }
            $code = self::canonical($code);
            for ($at = $depth - 1; $at >= 0; $at--) {
                if ($stack[$at][0] === $code) {
                    $pairs[$stack[$at][1]] = $i;
                    $depth = $at;
                    break;
                }
            }
        }
        if ($pairs === []) {
            return;
        }
        ksort($pairs);

        // Numbers count as R. $strong is the last strong direction before $seen.
        $strong = $sos;
        $seen = 0;
        $opposite = $embedding === 'L' ? 'R' : 'L';
        $count = strlen($t);
        foreach ($pairs as $open => $close) {
            for (; $seen < $open; $seen++) {
                $strong = match ($t[$seen]) {
                    'L' => 'L',
                    'R', 'E', 'n' => 'R',
                    default => $strong,
                };
            }
            $found = null;
            for ($i = $open + 1; $i < $close; $i++) {
                $type = match ($t[$i]) {
                    'L' => 'L',
                    'R', 'E', 'n' => 'R',
                    default => null,
                };
                if ($type === $embedding) {
                    $found = $embedding;
                    break;
                }
                $found = $type ?? $found;
            }
            if ($found === null) {
                continue;
            }
            $direction = $found === $embedding || $strong !== $opposite ? $embedding : $opposite;
            foreach ([$open, $close] as $at) {
                $t[$at] = $direction;
                for ($i = $at + 1; $i < $count && $classes[$sequence[$i]] === 'm'; $i++) {
                    $t[$i] = $direction;
                }
            }
        }
    }

    /** U+3008 and U+3009 are canonically the same as U+2329 and U+232A. */
    private static function canonical(int $code): int
    {
        return match ($code) {
            0x2329 => 0x3008,
            0x232A => 0x3009,
            default => $code,
        };
    }
}
