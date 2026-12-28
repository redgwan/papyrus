<?php

declare(strict_types=1);

namespace Papyrus\Pdf;

/**
 * Checks a font before php-pdf parses it. php-pdf trusts the counts and offsets in the file, so
 * a damaged or hostile one can exhaust memory or time, which cannot be caught. This walks what
 * php-pdf reads and rejects anything out of bounds or out of proportion.
 *
 * @internal
 */
final class FontGuard
{
    private const MAX_TABLES = 100;

    /** Counted once for every subtable record, as each is parsed into its own array. */
    private const MAX_CHARACTERS = 400_000;

    private const MAX_NAME_BYTES = 2_000_000;

    private const MAX_PAIR_SUBTABLES = 2000;

    /** php-pdf appends a glyph's pairs into one string and searches it. */
    private const MAX_PAIR_BYTES_PER_GLYPH = 262_144;

    /** A lookup or subtable reached once costs this much in time, however small it is. */
    private const REACH = 64;

    /** Glyphs, pairs and table bytes that GPOS and GSUB may expand to, all together. */
    private const MAX_LAYOUT_WORK = 8_000_000;

    private const MAX_MATRIX_BYTES = 1_000_000;

    private const MAX_LIGATURES = 20_000;

    private const MAX_LIGATURES_PER_GLYPH = 500;

    private const MAX_COMPONENTS = 64;

    private const MAX_ALL_COMPONENTS = 100_000;

    private const MAX_CFF_DICT_BYTES = 65_536;

    private int $size;

    /** @var array<string, array{int, int}> Offset and length */
    private array $tables = [];

    private int $glyphs = 0;

    private int $characters = 0;

    private int $work = 0;

    private int $nameBytes = 0;

    private int $pairSubtables = 0;

    private int $ligatureCount = 0;

    private int $componentCount = 0;

    /** @var array<int, int> */
    private array $pairBytesByGlyph = [];

    /** @var array<int, int> */
    private array $ligaturesByGlyph = [];

    private function __construct(private readonly string $bytes)
    {
        $this->size = strlen($bytes);
    }

    /**
     * @return int Roughly how many bytes of memory the parsed font takes, beyond the file
     *
     * @throws \RuntimeException when the font must not be parsed
     */
    public static function check(string $bytes): int
    {
        $guard = new self($bytes);
        $guard->run();

        // A character costs a map entry and, when text is shaped, the same again the other way round.
        return 65_536 + 70 * $guard->characters + 32 * $guard->glyphs + $guard->work
            + 200 * $guard->ligatureCount + $guard->nameBytes;
    }

    private function run(): void
    {
        $this->directory();
        $head = $this->table('head', 54);
        $unitsPerEm = $this->u16($head + 18);
        $this->require($unitsPerEm >= 16 && $unitsPerEm <= 16384, 'unitsPerEm out of range');
        $this->glyphs = $this->u16($this->table('maxp', 6) + 4);
        $this->require($this->glyphs > 0, 'no glyphs');
        $metrics = $this->u16($this->table('hhea', 36) + 34);
        $this->span($this->table('hmtx', 0), $metrics * 4);
        if (isset($this->tables['post'])) {
            $this->span($this->tables['post'][0], 16);
        }
        $this->names();
        $this->cmap();
        if (substr($this->bytes, 0, 4) !== 'OTTO') {
            $this->outlines($this->u16($head + 50));
        } else {
            $this->cff();
        }
        $this->gpos();
        $this->gsub();
    }

    private function directory(): void
    {
        $this->require(in_array(substr($this->bytes, 0, 4), ["\0\1\0\0", 'true', 'OTTO'], true), 'not a TrueType or OpenType font');
        $count = $this->u16(4);
        $this->require($count > 0 && $count <= self::MAX_TABLES, 'bad table count');
        $this->span(12, $count * 16);
        $total = 0;
        for ($i = 0; $i < $count; $i++) {
            $record = 12 + $i * 16;
            $offset = $this->u32($record + 8);
            $length = $this->u32($record + 12);
            $this->span($offset, $length);
            $tag = substr($this->bytes, $record, 4);
            // Readers differ in which of two they take, and only one would have been checked.
            $this->require(!isset($this->tables[$tag]), 'a table listed twice');
            $this->tables[$tag] = [$offset, $length];
            $total += $length;
        }
        // The subsetter copies tables, so they must not share their bytes over and over.
        $this->require($total <= 2 * $this->size, 'tables overlap');
    }

    private function names(): void
    {
        if (!isset($this->tables['name'])) {
            return;
        }
        $start = $this->tables['name'][0];
        $count = $this->u16($start + 2);
        $strings = $start + $this->u16($start + 4);
        $total = 0;
        for ($i = 0; $i < $count; $i++) {
            $record = $start + 6 + $i * 12;
            $length = $this->u16($record + 8);
            $this->span($strings + $this->u16($record + 10), $length);
            $total += $length;
        }
        $this->require($total <= self::MAX_NAME_BYTES, 'name table too large');
        $this->nameBytes = $total;
    }

    private function cmap(): void
    {
        $start = $this->table('cmap', 4);
        $count = $this->u16($start + 2);
        $this->require($count <= 32, 'too many cmap subtables');
        for ($i = 0; $i < $count; $i++) {
            $offset = $start + $this->u32($start + 8 + $i * 8);
            match ($this->u16($offset)) {
                4 => $this->cmap4($offset),
                12 => $this->cmap12($offset),
                default => null,
            };
        }
    }

    private function cmap4(int $offset): void
    {
        $segments = $this->u16($offset + 6) >> 1;
        if ($segments === 0) {
            return;
        }
        $words = $this->words($offset + 14, $segments * 4 + 1);
        $rangeStart = $offset + 14 + ($segments * 3 + 1) * 2;
        $previous = -1;
        for ($i = 0; $i < $segments; $i++) {
            $end = $words[$i];
            $first = $words[$segments + 1 + $i];
            $this->require($first <= $end && $first > $previous, 'cmap segments unsorted');
            $previous = $end;
            if ($first === 0xFFFF) {
                continue;
            }
            $count = $end - $first + 1;
            $this->characters($count);
            $delta = $words[$segments * 2 + 1 + $i];
            $range = $words[$segments * 3 + 1 + $i];
            if ($range === 0) {
                $low = ($first + $delta) & 0xFFFF;
                // A run that wraps passes through the highest glyph id.
                $this->require($low + $count <= $this->glyphs || ($low + $count > 0x10000 && $this->glyphs > 0xFFFF), 'cmap glyph out of range');
                continue;
            }
            foreach ($this->words($rangeStart + $i * 2 + $range, $count) as $glyph) {
                $this->require($glyph === 0 || (($glyph + $delta) & 0xFFFF) < $this->glyphs, 'cmap glyph out of range');
            }
        }
    }

    private function cmap12(int $offset): void
    {
        $groups = $this->u32($offset + 12);
        if ($groups === 0) {
            return;
        }
        $this->require($groups <= intdiv($this->size, 12), 'cmap truncated');
        $this->span($offset + 16, $groups * 12);
        $previous = -1;
        for ($i = 0; $i < $groups; $i++) {
            $first = $this->u32($offset + 16 + $i * 12);
            $end = $this->u32($offset + 20 + $i * 12);
            $this->require($first <= $end && $first > $previous && $end <= 0x10FFFF, 'cmap groups unsorted');
            $previous = $end;
            $this->characters($end - $first + 1);
            $this->require($this->u32($offset + 24 + $i * 12) + $end - $first < $this->glyphs, 'cmap glyph out of range');
        }
    }

    private function characters(int $count): void
    {
        $this->characters += $count;
        $this->require($this->characters <= self::MAX_CHARACTERS, 'cmap maps too many characters');
    }

    /** php-pdf turns the CFF name and top dictionaries into arrays, several values per byte of file. */
    private function cff(): void
    {
        $start = $this->table('CFF ', 4);
        $position = $start + ord($this->bytes[$start + 2]);
        for ($index = 0; $index < 2; $index++) {
            $count = $this->u16($position);
            if ($count === 0) {
                $position += 2;

                continue;
            }
            $this->span($position + 2, 1);
            $width = ord($this->bytes[$position + 2]);
            $this->require($width >= 1 && $width <= 4, 'bad CFF index');
            $last = $position + 3 + $count * $width;
            $this->span($last, $width);
            $end = 0;
            for ($i = 0; $i < $width; $i++) {
                $end = $end << 8 | ord($this->bytes[$last + $i]);
            }
            $this->require($end <= self::MAX_CFF_DICT_BYTES, 'CFF dictionaries too large');
            $position += 2 + ($count + 1) * $width + $end;
        }
    }

    /** The loca offsets and composite glyphs, which the subsetter follows. */
    private function outlines(int $format): void
    {
        $this->require($format <= 1, 'unknown loca format');
        $glyf = $this->table('glyf', 0);
        $length = $this->tables['glyf'][1];
        $count = $this->glyphs + 1;
        $loca = $this->table('loca', $count * ($format === 0 ? 2 : 4));
        $offsets = array_values((array) unpack($format === 0 ? 'n*' : 'N*', substr($this->bytes, $loca, $count * ($format === 0 ? 2 : 4))));
        $previous = 0;
        foreach ($offsets as $gid => $offset) {
            $offset = (int) $offset * ($format === 0 ? 2 : 1);
            $this->require($offset >= $previous && $offset <= $length, 'loca offsets out of order');
            if ($gid > 0 && $offset - $previous >= 10 && ord($this->bytes[$glyf + $previous]) >= 0x80) {
                $this->composite($glyf + $previous + 10, $glyf + $offset);
            }
            $previous = $offset;
        }
    }

    private function composite(int $position, int $end): void
    {
        do {
            $this->require($position + 4 <= $end, 'composite glyph truncated');
            $flags = $this->u16($position);
            $this->require($this->u16($position + 2) < $this->glyphs, 'composite glyph out of range');
            $position += 4 + (($flags & 0x01) !== 0 ? 4 : 2) + match (true) {
                ($flags & 0x08) !== 0 => 2,
                ($flags & 0x40) !== 0 => 4,
                ($flags & 0x80) !== 0 => 8,
                default => 0,
            };
        } while (($flags & 0x20) !== 0);
    }

    private function gpos(): void
    {
        if (!isset($this->tables['GPOS'])) {
            return;
        }
        $start = $this->tables['GPOS'][0];
        $list = $start + $this->u16($start + 8);
        $lookups = $this->u16($list);
        for ($i = 0; $i < $lookups; $i++) {
            $lookup = $list + $this->u16($list + 2 + $i * 2);
            $type = $this->u16($lookup);
            $subtables = $this->u16($lookup + 4);
            $this->work(self::REACH);
            if ($type !== 2 && $type !== 9) {
                continue;
            }
            for ($j = 0; $j < $subtables; $j++) {
                $subtable = $lookup + $this->u16($lookup + 6 + $j * 2);
                $this->work(self::REACH);
                if ($type === 9) {
                    $inner = $this->u16($subtable + 2);
                    // An extension may not point at another extension.
                    $this->require($inner !== 9, 'nested extension lookup');
                    if ($inner !== 2) {
                        continue;
                    }
                    $subtable += $this->u32($subtable + 4);
                }
                $this->pairs($subtable);
            }
        }
    }

    private function pairs(int $offset): void
    {
        $this->require(++$this->pairSubtables <= self::MAX_PAIR_SUBTABLES, 'too many kerning subtables');
        $format = $this->u16($offset);
        $coverageAt = $offset + $this->u16($offset + 2);
        $first = $this->u16($offset + 4);
        $second = $this->u16($offset + 6);
        if (($first & 0x0004) === 0 || ($format !== 1 && $format !== 2)) {
            return;
        }
        $covered = $this->coverage($coverageAt);
        $record = 2 * (substr_count(decbin($first & 0xFF), '1') + substr_count(decbin($second & 0xFF), '1'));
        if ($format === 1) {
            $sets = $this->u16($offset + 8);
            if ($sets !== count($covered)) {
                return;
            }
            for ($i = 0; $i < $sets; $i++) {
                $set = $offset + $this->u16($offset + 10 + $i * 2);
                $pairs = $this->u16($set);
                $this->span($set + 2, $pairs * (2 + $record));
                $this->work($pairs * (2 + $record));
                $this->pairBytesByGlyph[$covered[$i]] = ($this->pairBytesByGlyph[$covered[$i]] ?? 0) + $pairs * 4;
                $this->require($this->pairBytesByGlyph[$covered[$i]] <= self::MAX_PAIR_BYTES_PER_GLYPH, 'too many kerning pairs');
            }

            return;
        }
        $firstClasses = $this->u16($offset + 12);
        $secondClasses = $this->u16($offset + 14);
        $this->classes($offset + $this->u16($offset + 8), $firstClasses);
        $this->classes($offset + $this->u16($offset + 10), $secondClasses);
        $matrix = $firstClasses * $secondClasses * $record;
        $this->require($matrix <= self::MAX_MATRIX_BYTES, 'kerning matrix too large');
        $this->span($offset + 16, $matrix);
        $this->work($matrix);
    }

    private function classes(int $offset, int $classes): void
    {
        $this->work(self::REACH);
        $format = $this->u16($offset);
        if ($format === 1) {
            $start = $this->u16($offset + 2);
            $count = $this->u16($offset + 4);
            $this->require($start + $count <= $this->glyphs, 'class glyph out of range');
            foreach ($this->words($offset + 6, $count) as $class) {
                $this->require($class === 0 || $class < $classes, 'class out of range');
            }
            $this->work(($start + $count) * 2);
        } elseif ($format === 2) {
            $count = $this->u16($offset + 2);
            $words = $this->words($offset + 4, $count * 3);
            $previous = -1;
            for ($i = 0; $i < $count * 3; $i += 3) {
                $this->require($words[$i] > $previous && $words[$i + 1] >= $words[$i] && $words[$i + 1] < $this->glyphs, 'class ranges unsorted');
                $this->require($words[$i + 2] === 0 || $words[$i + 2] < $classes, 'class out of range');
                $previous = $words[$i + 1];
            }
            $this->work(($previous + 1) * 2);
        }
    }

    /**
     * A coverage table lists each glyph once, in order, so it cannot exceed the glyph count.
     * php-pdf may build it as a mask up to its highest glyph, however few it lists.
     *
     * @return list<int>
     */
    private function coverage(int $offset): array
    {
        $format = $this->u16($offset);
        $count = $this->u16($offset + 2);
        $glyphs = [];
        $previous = -1;
        if ($format === 1) {
            foreach ($this->words($offset + 4, $count) as $glyph) {
                $this->require($glyph > $previous && $glyph < $this->glyphs, 'coverage out of order');
                $glyphs[] = $previous = $glyph;
            }
        } elseif ($format === 2) {
            $words = $this->words($offset + 4, $count * 3);
            for ($i = 0; $i < $count * 3; $i += 3) {
                [$start, $end] = [$words[$i], $words[$i + 1]];
                $this->require($start > $previous && $end >= $start && $end < $this->glyphs, 'coverage out of order');
                for ($glyph = $start; $glyph <= $end; $glyph++) {
                    $glyphs[] = $glyph;
                }
                $previous = $end;
            }
        }
        $this->work($previous + 1 + self::REACH);

        return $glyphs;
    }

    /** The two GSUB features php-pdf reads: ligatures and the Indic reph. */
    private function gsub(): void
    {
        if (!isset($this->tables['GSUB'])) {
            return;
        }
        $start = $this->tables['GSUB'][0];
        $features = $start + $this->u16($start + 6);
        $list = $start + $this->u16($start + 8);
        $lookups = $this->u16($list);
        foreach (['liga', 'rphf'] as $wanted) {
            $indices = [];
            $count = $this->u16($features);
            for ($i = 0; $i < $count; $i++) {
                $record = $features + 2 + $i * 6;
                $this->span($record, 6);
                if (rtrim(substr($this->bytes, $record, 4)) !== $wanted) {
                    continue;
                }
                $feature = $features + $this->u16($record + 4);
                $used = $this->words($feature + 4, $this->u16($feature + 2));
                $this->work(count($used) + 1);
                $indices += array_fill_keys($used, true);
            }
            foreach (array_keys($indices) as $index) {
                if ($index < $lookups) {
                    $this->substitutions($list + $this->u16($list + 2 + $index * 2));
                }
            }
        }
    }

    private function substitutions(int $lookup): void
    {
        $type = $this->u16($lookup);
        $subtables = $this->u16($lookup + 4);
        $this->work(self::REACH);
        if ($type !== 1 && $type !== 4) {
            return;
        }
        for ($i = 0; $i < $subtables; $i++) {
            $subtable = $lookup + $this->u16($lookup + 6 + $i * 2);
            $this->work(self::REACH);
            $format = $this->u16($subtable);
            if ($type === 4 && $format !== 1) {
                continue;
            }
            $covered = $this->coverage($subtable + $this->u16($subtable + 2));
            if ($type === 4) {
                $this->ligatureSets($subtable, $covered);
            } elseif ($format === 1) {
                $delta = $this->u16($subtable + 4);
                foreach ($covered as $glyph) {
                    $this->require((($glyph + $delta) & 0xFFFF) < $this->glyphs, 'substitute out of range');
                }
            } elseif ($format === 2 && $this->u16($subtable + 4) === count($covered)) {
                foreach ($this->words($subtable + 6, count($covered)) as $glyph) {
                    $this->require($glyph < $this->glyphs, 'substitute out of range');
                }
            }
        }
    }

    /** @param list<int> $covered */
    private function ligatureSets(int $subtable, array $covered): void
    {
        if ($this->u16($subtable + 4) !== count($covered)) {
            return;
        }
        foreach ($covered as $i => $first) {
            $set = $subtable + $this->u16($subtable + 6 + $i * 2);
            $count = $this->u16($set);
            $this->ligatureCount += $count;
            $this->ligaturesByGlyph[$first] = ($this->ligaturesByGlyph[$first] ?? 0) + $count;
            $this->require(
                $this->ligatureCount <= self::MAX_LIGATURES && $this->ligaturesByGlyph[$first] <= self::MAX_LIGATURES_PER_GLYPH,
                'too many ligatures',
            );
            for ($j = 0; $j < $count; $j++) {
                $ligature = $set + $this->u16($set + 2 + $j * 2);
                $this->require($this->u16($ligature) < $this->glyphs, 'ligature out of range');
                $components = max(0, $this->u16($ligature + 2) - 1);
                $this->span($ligature + 4, $components * 2);
                $this->componentCount += $components;
                $this->require(
                    $components < self::MAX_COMPONENTS && $this->componentCount <= self::MAX_ALL_COMPONENTS,
                    'ligatures too long',
                );
                $this->work($components + 1);
            }
        }
    }

    private function work(int $units): void
    {
        $this->work += $units;
        $this->require($this->work <= self::MAX_LAYOUT_WORK, 'layout tables too large');
    }

    /** The offset of a required table that holds at least $length bytes of the file. */
    private function table(string $tag, int $length): int
    {
        $this->require(isset($this->tables[$tag]), "no $tag table");
        $this->span($this->tables[$tag][0], $length);

        return $this->tables[$tag][0];
    }

    private function span(int $offset, int $length): void
    {
        $this->require($offset >= 0 && $length >= 0 && $offset + $length <= $this->size, 'offset out of bounds');
    }

    private function u16(int $offset): int
    {
        $this->span($offset, 2);

        return ord($this->bytes[$offset]) << 8 | ord($this->bytes[$offset + 1]);
    }

    private function u32(int $offset): int
    {
        return $this->u16($offset) << 16 | $this->u16($offset + 2);
    }

    /** @return list<int> */
    private function words(int $offset, int $count): array
    {
        $this->span($offset, $count * 2);

        /** @var list<int> */
        return $count === 0 ? [] : array_values((array) unpack('n*', substr($this->bytes, $offset, $count * 2)));
    }

    private function require(bool $condition, string $problem): void
    {
        if (!$condition) {
            throw new \RuntimeException('Unsupported or damaged font: '.$problem);
        }
    }
}
