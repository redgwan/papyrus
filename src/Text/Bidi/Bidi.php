<?php

declare(strict_types=1);

namespace Papyrus\Text\Bidi;

use Papyrus\Budget;

/**
 * The Unicode Bidirectional Algorithm, UAX #9, version 18.0.0.
 *
 * A paragraph is a string with one letter per character, its bidirectional class: L, R, A (AL),
 * E (EN), e (ES), t (ET), n (AN), c (CS), m (NSM), N (BN), B, S, W (WS), O (ON), 1 (LRE),
 * 2 (LRO), 3 (RLE), 4 (RLO), 5 (PDF), 6 (LRI), 7 (RLI), 8 (FSI) and 9 (PDI). Embedding levels
 * come back as a string too, one byte per character: strings keep very long paragraphs small.
 */
final class Bidi
{
    private const int MAX_DEPTH = 125;

    private const int MAX_BRACKETS = 63;

    /** Characters that X9 takes out before the rules on runs */
    private const string REMOVED = '12345N';

    private const int CHUNK = 8192;

    private const int CACHE_MAX = 4096;

    /** @var array<string, string> Classes of the characters met */
    private static array $cache = [];

    /** Whether the text has anything written from right to left, or a control that asks for it */
    public static function needed(string $text): bool
    {
        // U+0590 is the first such character, so lower lead bytes need no decoding.
        return preg_match('/[\xD6-\xF4]/', $text) === 1 && preg_match(BidiData::RIGHT_TO_LEFT, $text) === 1;
    }

    /**
     * A single line of plain text cut into stretches in the order they are shown from left to
     * right, for text that is not laid out as a paragraph. The direction is that of its first
     * strong character.
     *
     * @return list<array{string, bool}> Text in logical order, and whether it runs from right to left
     */
    public static function visual(string $text): array
    {
        if (! self::needed($text)) {
            return [[$text, false]];
        }
        $classes = self::classes($text);
        $base = self::paragraphLevel($classes);
        $levels = self::lineLevels($classes, self::levels($classes, $base), $base);
        $runs = [];
        $of = [];
        for ($i = $byte = 0, $length = strlen($levels); $i < $length; $i += $count) {
            $count = strspn($levels, $levels[$i], $i);
            $part = mb_substr(substr($text, $byte), 0, $count, 'UTF-8');
            $byte += strlen($part);
            $runs[] = [$part, ord($levels[$i]) % 2 === 1];
            $of[] = ord($levels[$i]);
        }

        return array_map(static fn (int $i): array => $runs[$i], self::order($of));
    }

    /** The class of each character of valid UTF-8 text */
    public static function classes(string $text): string
    {
        $classes = '';
        for ($offset = 0, $length = strlen($text); $offset < $length; $offset += strlen($chunk)) {
            Budget::check();
            $chunk = mb_strcut($text, $offset, self::CHUNK, 'UTF-8');
            foreach (mb_str_split($chunk, 1, 'UTF-8') as $char) {
                $classes .= self::$cache[$char] ?? self::classOf($char);
            }
        }

        return $classes;
    }

    private static function classOf(string $char): string
    {
        $code = mb_ord($char, 'UTF-8');
        $low = 0;
        $high = count(BidiData::STARTS) - 1;
        while ($low < $high) {
            $middle = ($low + $high + 1) >> 1;
            BidiData::STARTS[$middle] <= $code ? $low = $middle : $high = $middle - 1;
        }
        if (count(self::$cache) >= self::CACHE_MAX) {
            self::$cache = [];
        }

        return self::$cache[$char] = BidiData::CLASSES[$low];
    }

    /** P2 and P3: 1 if the first strong character outside isolates is right-to-left, else 0 */
    public static function paragraphLevel(string $classes): int
    {
        for ($i = 0, $length = strlen($classes), $isolates = 0; $i < $length; $i++) {
            $i += strcspn($classes, $isolates > 0 ? '6789B' : 'LRA678B', $i);
            switch ($classes[$i] ?? 'B') {
                case '6':
                case '7':
                case '8':
                    $isolates++;
                    break;
                case '9':
                    $isolates--;
                    break;
                case 'B':
                case 'L':
                    return 0;
                default:
                    return 1;
            }
        }

        return 0;
    }

    /**
     * The same for what a first strong isolate holds. Isolates inside are jumped over, so that
     * nesting them takes no more than linear time.
     *
     * @param  array<int, int>  $matches  The PDI of each isolate initiator
     */
    private static function isolateLevel(string $classes, int $from, array $matches): int
    {
        for ($i = $from, $length = strlen($classes); $i < $length; $i++) {
            $i += strcspn($classes, 'LRA6789B', $i);
            switch ($classes[$i] ?? 'B') {
                case '6':
                case '7':
                case '8':
                    // An isolate that is not closed holds the rest of the paragraph.
                    $i = $matches[$i] ?? $length;
                    break;
                case 'R':
                case 'A':
                    return 1;
                default:
                    return 0;
            }
        }

        return 0;
    }

    /**
     * Rules X1 to I2: the embedding level of every character before lines are broken. Characters
     * that X9 removes get the level of what precedes them.
     *
     * @param  array<int, int>  $brackets  Code points of the paired brackets, by position
     */
    public static function levels(string $classes, int $base, array $brackets = []): string
    {
        $length = strlen($classes);
        if ($length === 0) {
            return '';
        }
        Budget::check();
        $types = $classes;
        $levels = str_repeat(chr(($base) & 0xFF), $length);
        $matches = self::explicit($classes, $base, $types, $levels);
        self::sequences($classes, $types, $levels, $base, $brackets, $matches);
        // Removed characters go with what precedes them.
        $level = chr(($base) & 0xFF);
        for ($i = 0; $i < $length; $i++) {
            $i2 = $i + strcspn($classes, self::REMOVED, $i);
            if ($i2 > $i) {
                $level = $levels[$i2 - 1];
                $i = $i2;
                if ($i >= $length) {
                    break;
                }
            }
            $levels[$i] = $level;
        }

        return $levels;
    }

    /**
     * Rules X1 to X8. Changes the types that an override changes and sets the explicit levels.
     *
     * @return array<int, int> The PDI of each isolate initiator that has one
     */
    private static function explicit(string $classes, int $base, string &$types, string &$levels): array
    {
        $length = strlen($classes);
        $matches = [];
        $open = [];
        for ($i = strcspn($classes, '6789B'); $i < $length; $i += 1 + strcspn($classes, '6789B', $i + 1)) {
            if ($classes[$i] === 'B') {
                $open = [];
            } elseif ($classes[$i] !== '9') {
                $open[] = $i;
            } elseif ($open !== []) {
                $matches[array_pop($open)] = $i;
            }
        }
        // Without controls every character stays at the paragraph level.
        if (strcspn($classes, '123456789') === $length) {
            return $matches;
        }
        // The level, the override ('' for none) and whether it is an isolate, of each entry
        $stack = [[$base, '', false]];
        $level = $base;
        $override = '';
        $overflowIsolates = $overflowEmbeddings = $isolates = 0;
        for ($i = 0; $i < $length; $i++) {
            if (($i & 0xFFFF) === 0) {
                Budget::check();
            }
            $class = $classes[$i];
            $levels[$i] = chr(($level) & 0xFF);
            switch ($class) {
                case '1':
                case '2':
                case '3':
                case '4':
                    $next = $class === '3' || $class === '4' ? ($level + 1) | 1 : ($level + 2) & ~1;
                    if ($next <= self::MAX_DEPTH && $overflowIsolates === 0 && $overflowEmbeddings === 0) {
                        $level = $next;
                        $override = $class === '2' ? 'L' : ($class === '4' ? 'R' : '');
                        $stack[] = [$level, $override, false];
                    } elseif ($overflowIsolates === 0) {
                        $overflowEmbeddings++;
                    }
                    break;
                case '6':
                case '7':
                case '8':
                    if ($override !== '') {
                        $types[$i] = $override;
                    }
                    $rtl = $class === '7' || ($class === '8' && self::isolateLevel($classes, $i + 1, $matches) === 1);
                    $next = $rtl ? ($level + 1) | 1 : ($level + 2) & ~1;
                    if ($next <= self::MAX_DEPTH && $overflowIsolates === 0 && $overflowEmbeddings === 0) {
                        $isolates++;
                        $level = $next;
                        $override = '';
                        $stack[] = [$level, $override, true];
                    } else {
                        $overflowIsolates++;
                    }
                    break;
                case '9':
                    if ($overflowIsolates > 0) {
                        $overflowIsolates--;
                    } elseif ($isolates > 0) {
                        $overflowEmbeddings = 0;
                        while ((array_pop($stack)[2] ?? true) === false) {
                        }
                        $isolates--;
                    }
                    [$level, $override] = $stack[count($stack) - 1];
                    $levels[$i] = chr(($level) & 0xFF);
                    if ($override !== '') {
                        $types[$i] = $override;
                    }
                    break;
                case '5':
                    if ($overflowIsolates > 0) {
                        break;
                    }
                    if ($overflowEmbeddings > 0) {
                        $overflowEmbeddings--;
                    } elseif (count($stack) > 1 && ! $stack[count($stack) - 1][2]) {
                        array_pop($stack);
                        [$level, $override] = $stack[count($stack) - 1];
                    }
                    break;
                case 'B':
                    $stack = [[$base, '', false]];
                    $level = $base;
                    $override = '';
                    $overflowIsolates = $overflowEmbeddings = $isolates = 0;
                    $levels[$i] = chr(($base) & 0xFF);
                    break;
                case 'N':
                    break;
                default:
                    if ($override !== '') {
                        $types[$i] = $override;
                    }
            }
        }

        return $matches;
    }

    /**
     * X10: splits the paragraph into isolating run sequences and resolves each.
     *
     * @param  array<int, int>  $brackets
     * @param  array<int, int>  $matches
     */
    private static function sequences(string $classes, string &$types, string &$levels, int $base, array $brackets, array $matches): void
    {
        // Level runs, without the removed characters at their ends
        $runs = [];
        $length = strlen($classes);
        for ($i = strspn($classes, self::REMOVED); $i < $length; ) {
            $level = $levels[$i];
            $end = $i;
            for ($j = $i + 1; $j < $length; $j++) {
                if (str_contains(self::REMOVED, $classes[$j])) {
                    continue;
                }
                if ($levels[$j] !== $level) {
                    break;
                }
                $end = $j;
            }
            $runs[] = [$i, $end];
            $i = $j;
        }
        $startingAt = [];
        foreach ($runs as $r => [$start]) {
            $startingAt[$start] = $r;
        }
        $matched = array_flip($matches);
        // The levels before the implicit rules, which sos and eos compare
        $explicit = $levels;
        foreach ($runs as $r => [$start, $end]) {
            if (isset($matched[$start])) {
                continue;
            }
            Budget::check();
            $parts = [$runs[$r]];
            $last = $end;
            while (isset($matches[$last], $startingAt[$matches[$last]])) {
                $next = $runs[$startingAt[$matches[$last]]];
                $parts[] = $next;
                $last = $next[1];
            }
            $level = ord($explicit[$start]);
            for ($before = $start - 1; $before >= 0 && str_contains(self::REMOVED, $classes[$before]); $before--);
            $sos = max($level, $before >= 0 ? ord($explicit[$before]) : $base) % 2 === 1 ? 'R' : 'L';
            $after = $last + 1;
            $after += strspn($classes, self::REMOVED, $after);
            // An isolate initiator without a PDI ends its sequence at the paragraph level.
            $unmatched = str_contains('678', $classes[$last]);
            $eos = max($level, ! $unmatched && $after < $length ? ord($explicit[$after]) : $base) % 2 === 1 ? 'R' : 'L';
            self::resolve($classes, $types, $levels, $parts, $level, $sos, $eos, $brackets);
        }
    }

    /**
     * Rules W1 to I2 on one isolating run sequence.
     *
     * @param  list<array{int, int}>  $parts  First and last position of each of its level runs
     * @param  array<int, int>  $brackets
     */
    private static function resolve(string $classes, string &$types, string &$levels, array $parts, int $level, string $sos, string $eos, array $brackets): void
    {
        $s = '';
        $pairs = [];
        foreach ($parts as [$start, $end]) {
            $part = substr($types, $start, $end - $start + 1);
            if (strcspn($classes, self::REMOVED, $start, strlen($part)) !== strlen($part)) {
                $kept = '';
                for ($i = 0, $n = strlen($part); $i < $n; $i++) {
                    if (! str_contains(self::REMOVED, $classes[$start + $i])) {
                        if (isset($brackets[$start + $i])) {
                            $pairs[strlen($s) + strlen($kept)] = $brackets[$start + $i];
                        }
                        $kept .= $part[$i];
                    }
                }
                $part = $kept;
            } elseif ($brackets !== []) {
                for ($i = 0, $n = strlen($part); $i < $n; $i++) {
                    if (isset($brackets[$start + $i])) {
                        $pairs[strlen($s) + $i] = $brackets[$start + $i];
                    }
                }
            }
            $s .= $part;
        }

        $s = self::weak($s, $sos);
        if ($pairs !== []) {
            $s = self::brackets($s, $pairs, $classes, $parts, $level % 2 === 1 ? 'R' : 'L', $sos);
        }
        $s = self::neutrals($s, $level % 2 === 1 ? 'R' : 'L', $sos, $eos);

        // I1 and I2
        $up = $level % 2 === 1
            ? ['R' => $level, 'L' => $level + 1, 'E' => $level + 1, 'n' => $level + 1]
            : ['L' => $level, 'R' => $level + 1, 'E' => $level + 2, 'n' => $level + 2];
        $at = 0;
        foreach ($parts as [$start, $end]) {
            for ($i = $start; $i <= $end; $i++) {
                if (! str_contains(self::REMOVED, $classes[$i])) {
                    $levels[$i] = chr(($up[$s[$at++]] ?? $level) & 0xFF);
                }
            }
        }
    }

    /** Rules W1 to W7 */
    private static function weak(string $s, string $sos): string
    {
        // W1: a mark takes the type before it, or ON after an isolate control.
        if (str_contains($s, 'm')) {
            $previous = $sos;
            for ($i = 0, $n = strlen($s); $i < $n; $i++) {
                if ($s[$i] === 'm') {
                    $s[$i] = str_contains('6789', $previous) ? 'O' : $previous;
                }
                $previous = $s[$i];
            }
        }
        // W2 and W3
        if (str_contains($s, 'A')) {
            $arabic = false;
            for ($i = 0, $n = strlen($s); $i < $n; $i++) {
                switch ($s[$i]) {
                    case 'A':
                        $arabic = true;
                        $s[$i] = 'R';
                        break;
                    case 'L':
                    case 'R':
                        $arabic = false;
                        break;
                    case 'E':
                        if ($arabic) {
                            $s[$i] = 'n';
                        }
                }
            }
        }
        // The lookbehinds that a run does not start in its middle keep the matching linear.
        $s = (string) preg_replace(['/(?<=E)[ec](?=E)/', '/(?<=n)c(?=n)/'], ['E', 'n'], $s);
        $s = (string) preg_replace_callback('/(?<!t)t++(?=E)|(?<=E)t++/', static fn (array $m): string => str_repeat('E', strlen($m[0])), $s);
        $s = strtr($s, 'etc', 'OOO');
        // W7
        if (str_contains($s, 'E')) {
            $latin = $sos === 'L';
            for ($i = 0, $n = strlen($s); $i < $n; $i++) {
                switch ($s[$i]) {
                    case 'L':
                        $latin = true;
                        break;
                    case 'R':
                        $latin = false;
                        break;
                    case 'E':
                        if ($latin) {
                            $s[$i] = 'L';
                        }
                }
            }
        }

        return $s;
    }

    /**
     * N0: both brackets of a pair take the direction of what they enclose or follow.
     *
     * @param  array<int, int>  $found  Code points by position in the sequence
     * @param  list<array{int, int}>  $parts
     */
    private static function brackets(string $s, array $found, string $classes, array $parts, string $embedding, string $sos): string
    {
        // BD16
        $stack = [];
        $pairs = [];
        foreach ($found as $position => $code) {
            if ($s[$position] !== 'O') {
                continue;
            }
            if (isset(BidiData::OPENING[$code])) {
                if (count($stack) === self::MAX_BRACKETS) {
                    break;
                }
                $stack[] = [self::canonical(BidiData::OPENING[$code]), $position];

                continue;
            }
            $close = self::canonical($code);
            for ($i = count($stack) - 1; $i >= 0; $i--) {
                if ($stack[$i][0] === $close) {
                    $pairs[$stack[$i][1]] = $position;
                    array_splice($stack, $i);
                    break;
                }
            }
        }
        if ($pairs === []) {
            return $s;
        }
        ksort($pairs);
        // Which characters were marks, for those that follow a bracket
        $marks = '';
        foreach ($parts as [$start, $end]) {
            $part = substr($classes, $start, $end - $start + 1);
            $marks .= str_replace(['1', '2', '3', '4', '5', 'N'], '', $part);
        }
        // Where the next search for strong types starts, for each direction, so that it stays linear
        $next = ['L' => [], 'R' => []];
        $opposite = $embedding === 'L' ? 'R' : 'L';
        $at = 0;
        $strong = $sos;
        foreach ($pairs as $open => $close) {
            Budget::check();
            $inside = null;
            foreach ([$embedding, $opposite] as $direction) {
                if (self::nextStrong($s, $open + 1, $direction, $next) < $close) {
                    $inside = $direction;
                    break;
                }
            }
            if ($inside === null) {
                continue;
            }
            if ($inside === $opposite) {
                // The strong type before the pair; positions before it no longer change.
                for (; $at < $open; $at++) {
                    $strong = match ($s[$at]) {
                        'L' => 'L',
                        'R', 'E', 'n' => 'R',
                        default => $strong,
                    };
                }
                $inside = $strong === $opposite ? $opposite : $embedding;
            }
            foreach ([$open, $close] as $position) {
                $s[$position] = $inside;
                for ($i = $position + 1; isset($marks[$i]) && $marks[$i] === 'm'; $i++) {
                    $s[$i] = $inside;
                }
            }
        }

        return $s;
    }

    /**
     * The position of the next strong type of a direction, numbers counting as R. Brackets that
     * N0 changes later are not seen: they stand for what the search has already passed or found.
     *
     * @param  array{L: array<int, int>, R: array<int, int>}  $known
     */
    private static function nextStrong(string $s, int $from, string $direction, array &$known): int
    {
        $last = $known[$direction] === [] ? null : $known[$direction][0];
        if ($last !== null && $from >= $known[$direction][1] && $from <= $last) {
            return $last;
        }
        $at = $from + strcspn($s, $direction === 'L' ? 'L' : 'REn', $from);
        $at = $at >= strlen($s) ? PHP_INT_MAX : $at;
        $known[$direction] = [$at, $from];

        return $at;
    }

    private static function canonical(int $code): int
    {
        // U+2329 and U+232A are canonically equivalent to U+3008 and U+3009.
        return match ($code) {
            0x2329 => 0x3008,
            0x232A => 0x3009,
            default => $code,
        };
    }

    /** Rules N1 and N2 */
    private static function neutrals(string $s, string $embedding, string $sos, string $eos): string
    {
        return (string) preg_replace_callback(
            '/[BSWO6789]++/',
            static function (array $match) use ($s, $embedding, $sos, $eos): string {
                [$run, $at] = $match[0];
                $strong = static fn (string $type): string => $type === 'L' ? 'L' : 'R';
                $before = $at === 0 ? $sos : $strong($s[$at - 1]);
                $end = $at + strlen($run);
                $after = $end === strlen($s) ? $eos : $strong($s[$end]);

                return str_repeat($before === $after ? $before : $embedding, strlen($run));
            },
            $s,
            flags: PREG_OFFSET_CAPTURE,
        );
    }

    /**
     * L1: the levels of one line, where separators, and white space at the end or before them,
     * go back to the paragraph level.
     *
     * @param  string  $classes  Of the line's characters
     */
    public static function lineLevels(string $classes, string $levels, int $base): string
    {
        $reset = true;
        for ($i = strlen($classes) - 1; $i >= 0; $i--) {
            $class = $classes[$i];
            if ($class === 'B' || $class === 'S') {
                $reset = true;
                $levels[$i] = chr(($base) & 0xFF);
            } elseif ($reset && str_contains('W6789'.self::REMOVED, $class)) {
                $levels[$i] = chr(($base) & 0xFF);
            } else {
                $reset = false;
            }
        }

        return $levels;
    }

    /**
     * L2: the order in which the items of a line are shown, from left to right.
     *
     * @param  list<int>  $levels  Of the items in logical order; a run of characters of one level may be one item
     * @return list<int> Positions in logical order
     */
    public static function order(array $levels): array
    {
        $order = array_keys($levels);
        if ($levels === []) {
            return $order;
        }
        $highest = max($levels);
        $lowestOdd = self::MAX_DEPTH + 2;
        foreach ($levels as $level) {
            if ($level % 2 === 1 && $level < $lowestOdd) {
                $lowestOdd = $level;
            }
        }
        $count = count($levels);
        for ($level = $highest; $level >= $lowestOdd; $level--) {
            Budget::check();
            for ($i = 0; $i < $count; $i++) {
                if ($levels[$order[$i]] < $level) {
                    continue;
                }
                for ($j = $i + 1; $j < $count && $levels[$order[$j]] >= $level; $j++);
                for ($a = $i, $b = $j - 1; $a < $b; $a++, $b--) {
                    [$order[$a], $order[$b]] = [$order[$b], $order[$a]];
                }
                $i = $j;
            }
        }

        return array_values($order);
    }
}
