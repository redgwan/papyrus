<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

/**
 * A character on its way to becoming a positioned glyph.
 *
 * @internal
 */
final class Glyph
{
    /** Values of $properties, equal to the lookup flags that ignore them */
    public const BASE = 0x02;

    public const LIGATURE = 0x04;

    public const MARK = 0x08;

    public const ATTACH_MARK = 1;

    public const ATTACH_CURSIVE = 2;

    public int $gid = 0;

    /** Which features apply here, as bits given out by the ShapePlan */
    public int $mask = ShapePlan::EVERYWHERE;

    public int $properties = 0;

    public bool $substituted = false;

    public bool $ligated = false;

    /** Whether this is one of several glyphs that replaced a single one */
    public bool $multiplied = false;

    /** Which ligature this glyph is, or is a mark on; 0 for none */
    public int $ligature = 0;

    public bool $isLigature = false;

    /** Components of the ligature, or the component a mark belongs to */
    public int $component = 0;

    /** Glyphs of one syllable share a number; 0 outside Indic scripts */
    public int $syllable = 0;

    public int $syllableType = 0;

    public string $category = 'X';

    public int $position = 0;

    public int $advance = 0;

    public int $xOffset = 0;

    public int $yOffset = 0;

    /** Distance to the glyph this one is attached to, or 0 */
    public int $attachedTo = 0;

    public int $attachment = 0;

    /** How far cursive attachment has raised the glyph, which the marks on it follow */
    public int $lift = 0;

    /**
     * @param int  $flags   Flags of Characters
     * @param int  $cluster Byte offset in the text
     */
    public function __construct(public int $character, public int $flags, public int $cluster) {}

    /** Whether the glyph is an invisible character that matching may step over. */
    public function isIgnorable(): bool
    {
        return ($this->flags & Characters::IGNORABLE) !== 0 && !$this->substituted;
    }

    public function componentOfLigature(): int
    {
        return $this->isLigature ? 0 : $this->component;
    }

    public function componentCount(): int
    {
        return $this->isLigature && ($this->properties & self::LIGATURE) !== 0 ? $this->component : 1;
    }

    public function attachToComponent(int $ligature, int $component): void
    {
        $this->ligature = $ligature;
        $this->component = $component & 0x0F;
        $this->isLigature = false;
    }
}
