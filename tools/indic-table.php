<?php

declare(strict_types=1);

/*
 * Writes src/Text/Shaping/IndicTable.php from files of the Unicode Character Database (Unicode License v3):
 *
 *   php tools/indic-table.php DIRECTORY
 *
 * DIRECTORY holds IndicSyllabicCategory.txt, IndicPositionalCategory.txt, UnicodeData.txt and
 * CompositionExclusions.txt from https://www.unicode.org/Public/18.0.0/ucd/. How the categories map to those
 * of the shaper, and where they are overridden, follows HarfBuzz's gen-indic-table.py (Old MIT licence).
 */

$directory = $argv[1] ?? exit("Usage: php tools/indic-table.php DIRECTORY\n");

/** @return iterable<int, string> Second field of a property file, by character */
$property = static function (string $file) use ($directory): iterable {
    foreach (file("$directory/$file") ?: [] as $line) {
        if (preg_match('/^([0-9A-F]+)(?:\.\.([0-9A-F]+))?\s*;\s*(\w+)/', $line, $m) === 1) {
            for ($c = (int) hexdec($m[1]), $end = (int) hexdec($m[2] === '' ? $m[1] : $m[2]); $c <= $end; $c++) {
                yield $c => $m[3];
            }
        }
    }
};
$between = static fn (int $c, int $from, int $to): bool => $c >= $from && $c <= $to;
$covered = static fn (int $c): bool => $c < 0x100 || $between($c, 0x0900, 0x0D7F) || $between($c, 0x1CD0, 0x1CFF)
    || $between($c, 0x2000, 0x209F) || $c === 0x25CC || $between($c, 0xA8E0, 0xA8FF);

// The letters of IndicSyllables.
$map = [
    'Avagraha' => 'Y', 'Bindu' => 'S', 'Cantillation_Mark' => 'A', 'Consonant' => 'C', 'Consonant_Dead' => 'C',
    'Consonant_Medial' => 'F', 'Consonant_Placeholder' => 'G', 'Consonant_Preceding_Repha' => 'P',
    'Consonant_With_Stacker' => 'K', 'Gemination_Mark' => 'S', 'Joiner' => 'J', 'Non_Joiner' => 'Z', 'Nukta' => 'N',
    'Number' => 'G', 'Pure_Killer' => 'M', 'Syllable_Modifier' => 'S', 'Tone_Mark' => 'N', 'Virama' => 'H',
    'Visarga' => 'S', 'Vowel' => 'V', 'Vowel_Dependent' => 'M', 'Vowel_Independent' => 'V',
];
$overrides = [
    // Ra
    0x0930 => 'R', 0x09B0 => 'R', 0x09F0 => 'R', 0x0A30 => 'R', 0x0AB0 => 'R', 0x0B30 => 'R', 0x0BB0 => 'R',
    0x0C30 => 'R', 0x0CB0 => 'R', 0x0D30 => 'R',
    // Placeholders
    0x2015 => 'G', 0x2022 => 'G', 0x25FB => 'G', 0x25FC => 'G', 0x25FD => 'G', 0x25FE => 'G', 0x09FC => 'G',
    0x0C80 => 'G', 0x0D04 => 'G',
    0x25CC => 'D',
    // Marks that act like a bindu, a vowel sign that may follow one, consonants, and marks that act like a nukta
    0x0953 => 'S', 0x0954 => 'S', 0x0A40 => 'Q', 0x0A72 => 'C', 0x0A73 => 'C', 0x0A51 => 'M', 0x0AFB => 'N', 0x0B55 => 'N',
]
    // Tone marks and symbols
    + array_fill(0x1CE2, 7, 'A') + [0x1CED => 'A'] + array_fill(0xA8F2, 6, 'Y') + array_fill(0x1CE9, 4, 'Y')
    + array_fill(0x1CEE, 4, 'Y');

$categories = [];
foreach ($property('IndicSyllabicCategory.txt') as $c => $category) {
    if ($covered($c)) {
        $categories[$c] = $map[$category] ?? 'X';
    }
}
$sides = [];
foreach ($property('IndicPositionalCategory.txt') as $c => $side) {
    $sides[$c] = match (true) {
        $side === 'Overstruck' => 'over',
        str_ends_with($side, 'Right') => 'right',
        $side === 'Left' => 'left',
        $side === 'Top', $side === 'Top_And_Left' => 'top',
        default => 'bottom',
    };
}
foreach ($categories as $c => $category) {
    // Superscript digits, which follow everything else.
    if ($category === 'S' && !isset($sides[$c])) {
        $categories[$c] = 'E';
    }
}
$categories = array_replace($categories, $overrides);

// Where vowel signs go: after the main consonant (5), the forms below it (9) or those after it (C),
// or before the forms below it (7).
$places = [
    0x0900 => ['right' => '9', 'top' => '9', 'bottom' => '9'],
    0x0980 => ['right' => 'C', 'top' => '9', 'bottom' => '9'],
    0x0A00 => ['right' => 'C', 'top' => 'C', 'bottom' => 'C'],
    0x0A80 => ['right' => 'C', 'top' => '9', 'bottom' => 'C'],
    0x0B00 => ['right' => 'C', 'top' => '5', 'bottom' => '9'],
    0x0B80 => ['right' => 'C', 'top' => '9', 'bottom' => 'C'],
    0x0C00 => ['right' => '9', 'top' => '7', 'bottom' => '7'],
    0x0C80 => ['right' => '9', 'top' => '7', 'bottom' => '7'],
    0x0D00 => ['right' => 'C', 'top' => '9', 'bottom' => 'C'],
];
$place = static function (int $c, string $category) use ($sides, $places, $between): string {
    $side = $sides[$c] ?? '';

    return match (true) {
        $c === 0x0A51 => '8',
        $c === 0x0B01 => '7',
        str_contains('CKRFVGD', $category) => '4',
        str_contains('SEAY', $category) => 'D',
        $category === 'H' => match ($side) { 'top' => '6', 'bottom' => '8', default => 'E' },
        !str_contains('MQ', $category) => 'E',
        $side === 'left' => '2',
        // The signs these two scripts write to the right are not all alike.
        $side === 'right' && ($between($c, 0x0C00, 0x0C42) || ($between($c, 0x0C80, 0x0CFF) && !$between($c, 0x0CC3, 0x0CD6))) => '7',
        default => $places[$c & ~0x7F][$side] ?? '9',
    };
};

$table = '';
for ($c = 0x0900; $c < 0x0D80; $c += 16) {
    $row = '';
    for ($i = $c; $i < $c + 16; $i++) {
        $category = $categories[$i] ?? 'X';
        $row .= $category.$place($i, $category);
    }
    $table .= sprintf("        .'%s' // %04X\n", $row, $c);
}
$others = '';
ksort($categories);
foreach ($categories as $c => $category) {
    if (!$between($c, 0x0900, 0x0D7F) && $category !== 'X') {
        $others .= sprintf("0x%04X => '%s%s', ", $c, $category, $place($c, $category));
    }
}

$excluded = [];
foreach (file("$directory/CompositionExclusions.txt") ?: [] as $line) {
    if (preg_match('/^[0-9A-F]+/', $line, $m) === 1) {
        $excluded[(int) hexdec($m[0])] = true;
    }
}
// Bengali ya with a nukta is put together all the same; these four letters are never taken apart.
unset($excluded[0x09DF]);
$whole = [0x0931, 0x09DC, 0x09DD, 0x0B94];
$classes = $parts = $composed = '';
$letters = [];
foreach (file("$directory/UnicodeData.txt") ?: [] as $line) {
    $fields = explode(';', $line);
    $c = (int) hexdec($fields[0]);
    if (!$covered($c) || $c < 0x0900 || $between($c, 0x2000, 0x209F)) {
        continue;
    }
    // As in HarfBuzz, two Telugu length marks go before the nukta and the virama.
    $class = [0x0C55 => 4, 0x0C56 => 5][$c] ?? (int) $fields[3];
    if ($class !== 0) {
        $classes .= "0x$fields[0] => $class, ";
    }
    if (preg_match('/^([0-9A-F]+) ([0-9A-F]+)$/', $fields[5], $m) === 1) {
        if (!in_array($c, $whole, true)) {
            $parts .= "0x$fields[0] => [0x$m[1], 0x$m[2]], ";
        }
        // What starts with a vowel sign is not put together again.
        if (!isset($excluded[$c]) && ($categories[(int) hexdec($m[1])] ?? 'X') !== 'M') {
            $letters[$m[2]][] = "0x$m[1] => 0x$fields[0]";
        }
    }
}
foreach ($letters as $mark => $pairs) {
    $composed .= "0x$mark => [".implode(', ', $pairs).'], ';
}

// Lines may break after a comma only.
$wrap = static fn (string $entries): string => '        '.strtr(
    wordwrap((string) preg_replace('/(?<!,) (?!$)/', '_', rtrim($entries)), 112),
    ['_' => ' ', "\n" => "\n        "],
);
$code = <<<PHP
    <?php

    declare(strict_types=1);

    namespace Papyrus\Text\Shaping;

    /**
     * Properties of the characters of Indic scripts, from Unicode 18.0.0. Written by tools/indic-table.php.
     *
     * @internal
     */
    final class IndicTable
    {
        /**
         * Category and place in the syllable of U+0900 to U+0D7F, two letters each: a category of
         * IndicSyllables, and one of its places as a hexadecimal digit
         */
        public const CHARACTERS = ''
    %s
            .'';

        /** The same for characters outside those blocks */
        public const OTHERS = [
    %s
        ];

        /** Combining classes other than 0, by which marks in a row are sorted */
        public const COMBINING = [
    %s
        ];

        /** Characters written as two others */
        public const PARTS = [
    %s
        ];

        /** Letters put together again, by the mark and the letter it is on */
        public const COMPOSED = [
    %s
        ];
    }

    PHP;
file_put_contents(dirname(__DIR__).'/src/Text/Shaping/IndicTable.php', sprintf(
    $code, rtrim($table), $wrap($others), $wrap($classes), $wrap($parts), $wrap($composed),
));
