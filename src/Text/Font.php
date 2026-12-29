<?php

declare(strict_types=1);

namespace Papyrus\Text;

/** One font face, as layout sees it. All metrics are in CSS pixels for the given font size. */
interface Font
{
    /**
     * Width including the kerning and ligatures the PDF backend will apply, without letter-spacing.
     *
     * @param string $language BCP 47 tag, as a font may shape it differently; empty when not known
     */
    public function width(string $text, float $size, string $language = ''): float;

    /** How many times letter-spacing is applied to the text: once per letter as the reader sees it. */
    public function letters(string $text, string $language = ''): int;

    /** Distance from the baseline up to the top of the content area (positive). */
    public function ascent(float $size): float;

    /** Distance from the baseline down to the bottom of the content area (positive). */
    public function descent(float $size): float;

    /** Extra space the font asks for between lines, never negative; only `line-height: normal` uses it. */
    public function lineGap(float $size): float;

    /** Whether every visible character in the text has a glyph. */
    public function supports(string $text): bool;
}
