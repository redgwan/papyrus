<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

/**
 * Bounds-checked access to a font file. A read past the end gives zero, which every table reads
 * as "none" or "empty", so damage costs a feature and never an error.
 *
 * @internal
 */
final class FontData
{
    private const MAX_TABLES = 100;

    private const CACHE_MAX = 20_000;

    /** Unicode character maps, best first: platform and encoding */
    private const CHARACTER_MAPS = [[3, 10], [0, 6], [0, 4], [3, 1], [0, 3], [0, 2], [0, 1], [0, 0]];

    public readonly int $unitsPerEm;

    public readonly int $glyphCount;

    private readonly int $size;

    /** @var array<string, int> Offset of each table that lies within the file */
    private array $tables = [];

    private int $metrics = 0;

    private int $metricCount = 0;

    private int $characterMap = 0;

    /** @var array<int, int> */
    private array $glyphs = [];

    public function __construct(private readonly string $bytes)
    {
        $this->size = strlen($bytes);
        $count = min($this->u16(4), self::MAX_TABLES);
        for ($i = 0; $i < $count; $i++) {
            $record = 12 + $i * 16;
            $offset = $this->u32($record + 8);
            $length = $this->u32($record + 12);
            if ($record + 16 <= $this->size && $length > 0 && $offset + $length <= $this->size) {
                $this->tables[substr($bytes, $record, 4)] = $offset;
            }
        }
        $head = $this->table('head');
        $unitsPerEm = $head === 0 ? 0 : $this->u16($head + 18);
        $this->unitsPerEm = $unitsPerEm >= 16 && $unitsPerEm <= 16384 ? $unitsPerEm : 1000;
        $maxp = $this->table('maxp');
        $this->glyphCount = $maxp === 0 ? 0 : $this->u16($maxp + 4);
        if ($this->table('hhea') !== 0 && $this->table('hmtx') !== 0) {
            $this->metrics = $this->table('hmtx');
            $this->metricCount = $this->u16($this->table('hhea') + 34);
        }
        $this->characterMap = $this->findCharacterMap();
    }

    /** Offset of a table in the file, or 0 when the font has no usable one. */
    public function table(string $tag): int
    {
        return $this->tables[$tag] ?? 0;
    }

    public function u16(int $offset): int
    {
        return $offset >= 0 && $offset + 1 < $this->size
            ? ord($this->bytes[$offset]) << 8 | ord($this->bytes[$offset + 1])
            : 0;
    }

    public function i16(int $offset): int
    {
        $value = $this->u16($offset);

        return $value >= 0x8000 ? $value - 0x10000 : $value;
    }

    public function u32(int $offset): int
    {
        return $this->u16($offset) << 16 | $this->u16($offset + 2);
    }

    /** Follows the 16-bit offset stored at $at, counted from $base; 0 when it is null. */
    public function follow(int $base, int $at): int
    {
        $offset = $this->u16($at);

        return $offset === 0 ? 0 : $base + $offset;
    }

    /** The glyph for a character, or 0 when the font has none. */
    public function glyph(int $character): int
    {
        if (isset($this->glyphs[$character])) {
            return $this->glyphs[$character];
        }
        if (count($this->glyphs) >= self::CACHE_MAX) {
            $this->glyphs = [];
        }
        $glyph = $this->characterMap === 0 ? 0 : $this->findGlyph($character);

        return $this->glyphs[$character] = $glyph < $this->glyphCount ? $glyph : 0;
    }

    public function advance(int $glyph): int
    {
        if ($this->metricCount === 0) {
            return intdiv($this->unitsPerEm, 2);
        }

        return $this->u16($this->metrics + 4 * min($glyph, $this->metricCount - 1));
    }

    private function findCharacterMap(): int
    {
        $start = $this->table('cmap');
        if ($start === 0) {
            return 0;
        }
        $found = [];
        $count = min($this->u16($start + 2), 32);
        for ($i = 0; $i < $count; $i++) {
            $record = $start + 4 + $i * 8;
            $offset = $start + $this->u32($record + 4);
            if (in_array($this->u16($offset), [4, 12], true)) {
                $found[$this->u16($record).','.$this->u16($record + 2)] ??= $offset;
            }
        }
        foreach (self::CHARACTER_MAPS as [$platform, $encoding]) {
            if (isset($found["$platform,$encoding"])) {
                return $found["$platform,$encoding"];
            }
        }

        return 0;
    }

    private function findGlyph(int $character): int
    {
        $map = $this->characterMap;
        if ($this->u16($map) === 12) {
            $low = 0;
            $high = min($this->u32($map + 12), intdiv($this->size, 12)) - 1;
            while ($low <= $high) {
                $middle = ($low + $high) >> 1;
                $group = $map + 16 + $middle * 12;
                if ($character < $this->u32($group)) {
                    $high = $middle - 1;
                } elseif ($character > $this->u32($group + 4)) {
                    $low = $middle + 1;
                } else {
                    return $this->u32($group + 8) + $character - $this->u32($group);
                }
            }

            return 0;
        }
        if ($character > 0xFFFF) {
            return 0;
        }
        $doubled = $this->u16($map + 6) & ~1;
        $low = 0;
        $high = ($doubled >> 1) - 1;
        while ($low <= $high) {
            $middle = ($low + $high) >> 1;
            $end = $map + 14 + $middle * 2;
            $first = $this->u16($end + $doubled + 2);
            if ($character > $this->u16($end)) {
                $low = $middle + 1;
            } elseif ($character < $first) {
                $high = $middle - 1;
            } else {
                $delta = $this->u16($end + 2 * $doubled + 2);
                $rangeAt = $end + 3 * $doubled + 2;
                $range = $this->u16($rangeAt);
                if ($range === 0) {
                    return ($character + $delta) & 0xFFFF;
                }
                $glyph = $this->u16($rangeAt + $range + 2 * ($character - $first));

                return $glyph === 0 ? 0 : ($glyph + $delta) & 0xFFFF;
            }
        }

        return 0;
    }
}
