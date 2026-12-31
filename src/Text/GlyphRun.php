<?php

declare(strict_types=1);

namespace Papyrus\Text;

use Papyrus\Text\Shaping\ShapedGlyph;

/**
 * Text and the glyphs chosen to draw it, in drawing order. Each glyph names the cluster it
 * belongs to by the byte offset in the text where that cluster starts. The glyphs of one
 * cluster are next to each other.
 */
final readonly class GlyphRun
{
    /**
     * Stands in text for a zero-width joiner of our own, which the glyphs are chosen with but which is
     * not read out. A noncharacter, of as many bytes as the joiner.
     */
    public const string JOINER = "\u{FDD0}";

    /** @param list<ShapedGlyph> $glyphs */
    public function __construct(public string $text, public array $glyphs)
    {
        $length = strlen($text);
        foreach ($glyphs as $glyph) {
            // A cluster must start on a character, not inside one.
            if ($glyph->cluster < 0 || $glyph->cluster >= $length || (ord($text[$glyph->cluster]) & 0xC0) === 0x80) {
                throw new \InvalidArgumentException("A glyph's cluster {$glyph->cluster} is not a character of the text.");
            }
        }
    }

    /**
     * The clusters in drawing order, each with its source text and glyphs. The texts of all
     * clusters together are the whole text.
     *
     * @return list<array{text: string, glyphs: non-empty-list<ShapedGlyph>}>
     */
    public function clusters(): array
    {
        $groups = [];
        $previous = null;
        foreach ($this->glyphs as $glyph) {
            if ($glyph->cluster === $previous) {
                $groups[count($groups) - 1][] = $glyph;
            } else {
                $groups[] = [$glyph];
                $previous = $glyph->cluster;
            }
        }

        $starts = array_values(array_unique(array_map(static fn (ShapedGlyph $g): int => $g->cluster, $this->glyphs)));
        sort($starts);
        $texts = [];
        foreach ($starts as $i => $start) {
            // Text before the first cluster has no glyph of its own and goes with it.
            $from = $i === 0 ? 0 : $start;
            $texts[$start] = substr($this->text, $from, ($starts[$i + 1] ?? strlen($this->text)) - $from);
        }

        $clusters = [];
        foreach ($groups as $glyphs) {
            $start = $glyphs[0]->cluster;
            $clusters[] = ['text' => str_replace(self::JOINER, '', mb_scrub($texts[$start], 'UTF-8')), 'glyphs' => $glyphs];
            // A cluster split apart by another one reads its text once.
            $texts[$start] = '';
        }

        return $clusters;
    }

    /**
     * How far the pen moves over the run, in the unit of $size. Letter spacing follows each
     * cluster, not each glyph.
     */
    public function width(int $unitsPerEm, float $size, float $letterSpacing = 0.0): float
    {
        $units = 0;
        $clusters = 0;
        $previous = null;
        foreach ($this->glyphs as $glyph) {
            $units += $glyph->advance;
            if ($glyph->cluster !== $previous) {
                $clusters++;
                $previous = $glyph->cluster;
            }
        }

        return $units * $size / $unitsPerEm + $clusters * $letterSpacing;
    }
}
