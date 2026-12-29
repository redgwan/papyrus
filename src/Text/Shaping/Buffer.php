<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

/**
 * The glyphs of one piece of text while it is being shaped, and what may still be spent on it.
 *
 * @internal
 */
final class Buffer
{
    /** Bangla fonts use up to 45 steps per character. */
    private const STEPS_PER_GLYPH = 256;

    private const MIN_STEPS = 2048;

    private const MAX_GROWTH = 4;

    /** Lookup steps left. At zero no more lookups run and the text stays as far as it got. */
    public int $steps;

    private readonly int $budget;

    public readonly int $maxLength;

    /** Whether the text is positioned from right to left; the glyphs stay in logical order */
    public bool $rtl = false;

    /** Number of ligatures formed so far, which also names them */
    public int $ligatures = 0;

    /**
     * @param list<Glyph> $glyphs
     * @param bool        $mayGrow  Whether substitutions may multiply the glyphs
     * @param bool        $generous Whether lookups may take far more steps than fonts need
     * @param int         $needed   Steps per glyph that fonts of this kind need, if more than most do
     */
    public function __construct(public array $glyphs, bool $mayGrow = true, bool $generous = true, int $needed = 0)
    {
        $perGlyph = max($needed, $generous ? self::STEPS_PER_GLYPH : self::STEPS_PER_GLYPH >> 1);
        $this->steps = $this->budget = self::MIN_STEPS + $perGlyph * count($glyphs);
        $this->maxLength = $mayGrow ? 64 + self::MAX_GROWTH * count($glyphs) : 8 + count($glyphs);
    }

    public function stepsUsed(): int
    {
        return $this->budget - max(0, $this->steps);
    }

    /** Puts the glyphs from $start up to $end, and those sharing a cluster with them, into one cluster. */
    public function mergeClusters(int $start, int $end): void
    {
        if ($end - $start < 2) {
            return;
        }
        $first = $this->glyphs[$start]->cluster;
        $last = $this->glyphs[$end - 1]->cluster;
        $cluster = $first;
        for ($i = $start + 1; $i < $end; $i++) {
            $cluster = min($cluster, $this->glyphs[$i]->cluster);
        }
        if ($cluster !== $last) {
            for ($count = count($this->glyphs); $end < $count && $this->glyphs[$end]->cluster === $last; $end++);
        }
        if ($cluster !== $first) {
            for (; $start > 0 && $this->glyphs[$start - 1]->cluster === $first; $start--);
        }
        for ($i = $start; $i < $end; $i++) {
            $this->glyphs[$i]->cluster = $cluster;
        }
    }

    /** Removes a glyph; its text joins a neighbouring cluster. */
    public function delete(int $index): void
    {
        $cluster = $this->glyphs[$index]->cluster;
        $next = $this->glyphs[$index + 1] ?? null;
        $previous = $this->glyphs[$index - 1] ?? null;
        if ($next?->cluster !== $cluster && $previous?->cluster !== $cluster) {
            if ($previous !== null) {
                for ($i = $index - 1, $old = $previous->cluster; $cluster < $old && $i >= 0 && $this->glyphs[$i]->cluster === $old; $i--) {
                    $this->glyphs[$i]->cluster = $cluster;
                }
            } elseif ($next !== null) {
                $this->mergeClusters($index, $index + 2);
            }
        }
        array_splice($this->glyphs, $index, 1);
    }

    /** Moves a glyph to another place in the text. */
    public function move(int $from, int $to): void
    {
        $moved = array_splice($this->glyphs, $from, 1);
        array_splice($this->glyphs, $to, 0, $moved);
    }
}
