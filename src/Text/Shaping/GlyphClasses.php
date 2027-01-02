<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

/**
 * The GDEF table: which glyphs are bases, ligatures and marks, and the kinds of mark.
 *
 * @internal
 */
final class GlyphClasses
{
    private int $classes = 0;

    private int $attachment = 0;

    private int $markSets = 0;

    public function __construct(private readonly FontData $font, private readonly GlyphSets $sets)
    {
        $start = $font->table('GDEF');
        if ($start === 0 || $font->u16($start) !== 1) {
            return;
        }
        $this->classes = $font->follow($start, $start + 4);
        $this->attachment = $font->follow($start, $start + 10);
        if ($font->u16($start + 2) >= 2) {
            $this->markSets = $font->follow($start, $start + 12);
        }
    }

    public function known(): bool
    {
        return $this->classes !== 0;
    }

    /** The properties lookup flags test: a Glyph class, and the mark attachment class in the high byte. */
    public function properties(int $glyph): int
    {
        return match ($this->sets->classOf($this->classes, $glyph)) {
            1 => Glyph::BASE,
            2 => Glyph::LIGATURE,
            3 => Glyph::MARK | ($this->sets->classOf($this->attachment, $glyph) & 0xFF) << 8,
            default => 0,
        };
    }

    public function inMarkSet(int $set, int $glyph): bool
    {
        if ($this->markSets === 0 || $set >= $this->font->u16($this->markSets + 2)) {
            return false;
        }
        $offset = $this->font->u32($this->markSets + 4 + $set * 4);

        return $offset !== 0 && $this->sets->coverage($this->markSets + $offset, $glyph) >= 0;
    }
}
