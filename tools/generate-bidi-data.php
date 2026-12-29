<?php

declare(strict_types=1);

/*
 * Writes src/Text/Bidi/BidiData.php from the Unicode Character Database, under the Unicode
 * License v3 (see THIRD_PARTY_NOTICES.md).
 *
 * Usage: php tools/generate-bidi-data.php <directory>, with DerivedBidiClass.txt, BidiBrackets.txt,
 * BidiMirroring.txt, DerivedJoiningType.txt and DerivedCombiningClass.txt of one version in it.
 */

$directory = $argv[1] ?? '';
if (!is_file("$directory/DerivedBidiClass.txt")) {
    fwrite(STDERR, "usage: php tools/generate-bidi-data.php <directory with the UCD files>\n");
    exit(1);
}

/** One byte for each Bidi_Class */
const CODES = [
    'L' => 'L', 'R' => 'R', 'AL' => 'A', 'EN' => 'E', 'ES' => 's', 'ET' => 't', 'AN' => 'n', 'CS' => 'c',
    'NSM' => 'm', 'BN' => 'b', 'B' => 'B', 'S' => 'S', 'WS' => 'W', 'ON' => 'o', 'LRE' => '1', 'RLE' => '2',
    'LRO' => '3', 'RLO' => '4', 'PDF' => '5', 'LRI' => '6', 'RLI' => '7', 'FSI' => '8', 'PDI' => '9',
];

const LONG_NAMES = [
    'Left_To_Right' => 'L', 'Right_To_Left' => 'R', 'Arabic_Letter' => 'AL', 'European_Terminator' => 'ET',
    'Boundary_Neutral' => 'BN', 'Other_Neutral' => 'ON', 'Nonspacing_Mark' => 'NSM', 'Arabic_Number' => 'AN',
    'European_Number' => 'EN', 'Common_Separator' => 'CS', 'European_Separator' => 'ES',
    'Paragraph_Separator' => 'B', 'Segment_Separator' => 'S', 'White_Space' => 'WS',
];

/** @return list<list<string>> The fields of each line, without comments */
function fields(string $file): array
{
    $rows = [];
    foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim(explode('#', $line, 2)[0]);
        if ($line !== '') {
            $rows[] = array_map(trim(...), explode(';', $line));
        }
    }

    return $rows;
}

/** @return array{int, int} */
function ends(string $range): array
{
    $parts = explode('..', $range);

    return [(int) hexdec($parts[0]), (int) hexdec($parts[1] ?? $parts[0])];
}

/**
 * @param array<int, string> $values Value of each code point that has one
 *
 * @return list<array{int, int, string}>
 */
function ranges(array $values): array
{
    ksort($values);
    $ranges = [];
    foreach ($values as $code => $value) {
        $last = count($ranges) - 1;
        if ($last >= 0 && $ranges[$last][1] === $code - 1 && $ranges[$last][2] === $value) {
            $ranges[$last][1] = $code;
        } else {
            $ranges[] = [$code, $code, $value];
        }
    }

    return $ranges;
}

$version = preg_match('/DerivedBidiClass-([\d.]+)\.txt/', (string) file_get_contents("$directory/DerivedBidiClass.txt"), $match) === 1 ? $match[1] : '?';

// Unassigned code points have the class of their block, given in the @missing lines.
$classes = [];
foreach (file("$directory/DerivedBidiClass.txt", FILE_IGNORE_NEW_LINES) ?: [] as $line) {
    if (preg_match('/^# @missing: ([0-9A-F]+\.\.[0-9A-F]+); (\w+)/', $line, $match) === 1) {
        [$from, $to] = ends($match[1]);
        $class = LONG_NAMES[$match[2]] ?? $match[2];
        for ($code = $from; $code <= $to; $code++) {
            if ($class === 'L') {
                unset($classes[$code]);
            } else {
                $classes[$code] = CODES[$class];
            }
        }
    }
}
foreach (fields("$directory/DerivedBidiClass.txt") as [$range, $class]) {
    [$from, $to] = ends($range);
    for ($code = $from; $code <= $to; $code++) {
        if ($class === 'L') {
            unset($classes[$code]);
        } else {
            $classes[$code] = CODES[$class];
        }
    }
}

$brackets = [];
foreach (fields("$directory/BidiBrackets.txt") as [$code, $pair, $type]) {
    $brackets[(int) hexdec($code)] = [(int) hexdec($pair), $type === 'o'];
}

$mirrors = [];
foreach (fields("$directory/BidiMirroring.txt") as [$code, $mirror]) {
    $mirrors[(int) hexdec($code)] = (int) hexdec($mirror);
}

// Only the scripts that are shaped with joining forms.
$joining = [];
foreach (fields("$directory/DerivedJoiningType.txt") as [$range, $type]) {
    [$from, $to] = ends($range);
    for ($code = $from; $code <= $to; $code++) {
        $joining[$code] = $type;
    }
}

$combining = [];
foreach (fields("$directory/DerivedCombiningClass.txt") as [$range, $class]) {
    [$from, $to] = ends($range);
    for ($code = $from; $code <= $to; $code++) {
        if ($class !== '0') {
            $combining[$code] = $class;
        }
    }
}

$list = static function (array $ranges, bool $quoted): string {
    $items = array_map(
        static fn (array $r): string => sprintf($quoted ? "[0x%X,0x%X,'%s']" : '[0x%X,0x%X,%s]', ...$r),
        $ranges,
    );

    return implode('', array_map(static fn (array $chunk): string => '        '.implode(', ', $chunk).",\n", array_chunk($items, 6)));
};
$map = static function (array $values, Closure $format): string {
    ksort($values);
    $items = [];
    foreach ($values as $key => $value) {
        $items[] = sprintf('0x%X => ', $key).$format($value);
    }

    return implode('', array_map(static fn (array $chunk): string => '        '.implode(', ', $chunk).",\n", array_chunk($items, 6)));
};

$out = "<?php\n\ndeclare(strict_types=1);\n\nnamespace Papyrus\\Text\\Bidi;\n\n"
    ."/**\n * Generated by tools/generate-bidi-data.php from the Unicode Character Database $version. Do not edit.\n *\n * @internal\n */\n"
    ."final class BidiData\n{\n"
    ."    /** Ranges of code points whose Bidi_Class is not L, with one byte for the class */\n"
    ."    public const array CLASSES = [\n".$list(ranges($classes), true)."    ];\n\n"
    ."    /** Bracket => the other of its pair, and whether it opens */\n"
    ."    public const array BRACKETS = [\n".$map($brackets, static fn (array $v): string => sprintf('[0x%X, %s]', $v[0], $v[1] ? 'true' : 'false'))."    ];\n\n"
    ."    public const array MIRRORS = [\n".$map($mirrors, static fn (int $v): string => sprintf('0x%X', $v))."    ];\n\n"
    ."    /** Ranges with a Joining_Type other than U */\n"
    ."    public const array JOINING = [\n".$list(ranges($joining), true)."    ];\n\n"
    ."    /** Ranges with a Canonical_Combining_Class other than 0 */\n"
    ."    public const array COMBINING = [\n".$list(ranges($combining), false)."    ];\n}\n";

file_put_contents(dirname(__DIR__).'/src/Text/Bidi/BidiData.php', $out);
