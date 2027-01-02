<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

/**
 * Coverage and class tables, searched in the file and remembered per glyph asked for, so the
 * cost depends on the text and not on what the font claims to cover.
 *
 * @internal
 */
final class GlyphSets
{
    private const CACHE_MAX = 200_000;

    /** @var array<int, array<int, int>> Index by table offset and glyph */
    private array $coverage = [];

    /** @var array<int, array<int, int>> Class by table offset and glyph */
    private array $classes = [];

    private int $cached = 0;

    public function __construct(private readonly FontData $font) {}

    /** The glyph's index in a coverage table, or -1 when it is not covered. */
    public function coverage(int $offset, int $glyph): int
    {
        return $this->coverage[$offset][$glyph] ?? $this->findCoverage($offset, $glyph);
    }

    /** The glyph's class; 0 for a glyph the table does not list. */
    public function classOf(int $offset, int $glyph): int
    {
        return $this->classes[$offset][$glyph] ?? $this->findClass($offset, $glyph);
    }

    private function findCoverage(int $offset, int $glyph): int
    {
        $this->remember();
        $index = -1;
        $format = $offset === 0 ? 0 : $this->font->u16($offset);
        if ($format === 1) {
            $low = 0;
            $high = $this->font->u16($offset + 2) - 1;
            while ($low <= $high) {
                $middle = ($low + $high) >> 1;
                $found = $this->font->u16($offset + 4 + $middle * 2);
                if ($found === $glyph) {
                    $index = $middle;
                    break;
                }
                $found < $glyph ? $low = $middle + 1 : $high = $middle - 1;
            }
        } elseif ($format === 2) {
            $range = $this->range($offset, $glyph);
            if ($range !== 0) {
                $index = $this->font->u16($range + 4) + $glyph - $this->font->u16($range);
            }
        }

        return $this->coverage[$offset][$glyph] = $index;
    }

    private function findClass(int $offset, int $glyph): int
    {
        $this->remember();
        $class = 0;
        $format = $offset === 0 ? 0 : $this->font->u16($offset);
        if ($format === 1) {
            $index = $glyph - $this->font->u16($offset + 2);
            if ($index >= 0 && $index < $this->font->u16($offset + 4)) {
                $class = $this->font->u16($offset + 6 + $index * 2);
            }
        } elseif ($format === 2) {
            $range = $this->range($offset, $glyph);
            $class = $range === 0 ? 0 : $this->font->u16($range + 4);
        }

        return $this->classes[$offset][$glyph] = $class;
    }

    /** Offset of the record of three (start, end, value) that holds the glyph, or 0. */
    private function range(int $offset, int $glyph): int
    {
        $low = 0;
        $high = $this->font->u16($offset + 2) - 1;
        while ($low <= $high) {
            $middle = ($low + $high) >> 1;
            $record = $offset + 4 + $middle * 6;
            if ($glyph < $this->font->u16($record)) {
                $high = $middle - 1;
            } elseif ($glyph > $this->font->u16($record + 2)) {
                $low = $middle + 1;
            } else {
                return $record;
            }
        }

        return 0;
    }

    private function remember(): void
    {
        if (++$this->cached > self::CACHE_MAX) {
            $this->coverage = $this->classes = [];
            $this->cached = 1;
        }
    }
}
