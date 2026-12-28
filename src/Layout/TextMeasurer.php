<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Style\ComputedStyle;
use Papyrus\Text\Font;
use Papyrus\Text\FontProvider;

/** Font lookups and widths, cached for the layout of one block. */
final class TextMeasurer
{
    /** Longer strings rarely repeat, so they are not cached. */
    private const int CACHEABLE = 48;

    /** @var array<int, array<string, list<array{text: string, font: Font}>>> */
    private array $runs = [];

    /** @var \WeakMap<ComputedStyle, array<string, float>> */
    private \WeakMap $widths;

    /** @var \WeakMap<ComputedStyle, array{float, float}> */
    private \WeakMap $metrics;

    public function __construct(private readonly FontProvider $fonts)
    {
        $this->widths = new \WeakMap;
        $this->metrics = new \WeakMap;
    }

    /** @return list<array{text: string, font: Font}> */
    public function runs(string $text, ComputedStyle $style): array
    {
        $id = spl_object_id($style);
        if (isset($this->runs[$id][$text])) {
            return $this->runs[$id][$text];
        }
        $runs = $this->fonts->runs($text, $style->fontFamily, $style->fontWeight, $style->italic);
        if (strlen($text) <= self::CACHEABLE) {
            $this->runs[$id][$text] = $runs;
        }

        return $runs;
    }

    /** Width including letter-spacing. */
    public function width(string $text, Font $font, ComputedStyle $style): float
    {
        $key = spl_object_id($font).':'.$text;
        $cached = $this->widths[$style][$key] ?? null;
        if ($cached !== null) {
            return $cached;
        }
        $width = $font->width($text, $style->fontSize);
        if ($style->letterSpacing !== 0.0) {
            $width += $style->letterSpacing * (int) preg_match_all('/\X/u', $text);
        }
        if (strlen($text) <= self::CACHEABLE) {
            $this->widths[$style] ??= [];
            $this->widths[$style][$key] = $width;
        }

        return $width;
    }

    /** @return array{float, float} Ascent and descent of the style's primary font */
    public function metrics(ComputedStyle $style): array
    {
        if (! isset($this->metrics[$style])) {
            $font = $this->fonts->primary($style->fontFamily, $style->fontWeight, $style->italic);
            $this->metrics[$style] = [$font->ascent($style->fontSize), $font->descent($style->fontSize)];
        }

        return $this->metrics[$style];
    }
}
