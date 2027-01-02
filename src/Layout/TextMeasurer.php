<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Style\ComputedStyle;
use Papyrus\Text\Font;
use Papyrus\Text\FontProvider;
use Papyrus\Text\FontRegistry;

/** Font lookups and widths, cached for the layout of one block. */
final class TextMeasurer
{
    /** Longer strings rarely repeat, so they are not cached. */
    private const int CACHEABLE = 48;

    /**
     * Caches are keyed by what a result depends on, not by style: there may be very many.
     *
     * @var array<string, array<string, list<array{text: string, font: Font}>>>
     */
    private array $runs = [];

    /** @var \WeakMap<Font, array<string, float>> */
    private \WeakMap $widths;

    /** @var array<string, array{float, float, float}> */
    private array $metrics = [];

    /** The last Indic letter so far, whose font a danda takes */
    private string $indicLetter = '';

    public function __construct(private readonly FontProvider $fonts)
    {
        $this->widths = new \WeakMap;
    }

    /**
     * The texts of a block must come in their order.
     *
     * @return list<array{text: string, font: Font}>
     */
    public function runs(string $text, ComputedStyle $style): array
    {
        $before = $this->indicLetter;
        $this->indicLetter = FontRegistry::indicLetter($text, $before);
        $face = $this->face($style);
        $key = str_contains($text, '।') || str_contains($text, '॥') ? $before.'/'.$text : $text;
        if (isset($this->runs[$face][$key])) {
            return $this->runs[$face][$key];
        }
        $runs = $this->fonts->runs($text, $style->fontFamily, $style->fontWeight, $style->italic, $before);
        if (strlen($text) <= self::CACHEABLE) {
            $this->runs[$face][$key] = $runs;
        }

        return $runs;
    }

    /** What the text before says about the font of the next danda. */
    public function indicLetter(): string
    {
        return $this->indicLetter;
    }

    /** The next text follows after this letter, not after what was measured last. */
    public function goOnAfter(string $indicLetter): void
    {
        $this->indicLetter = $indicLetter;
    }

    /** Letter spacing would pull the joined letters of Arabic apart, so such text gets none. */
    public static function spacing(string $text, float $letterSpacing): float
    {
        return $letterSpacing !== 0.0 && preg_match('/[\x{0620}-\x{064A}\x{066E}-\x{06D3}\x{06FA}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08C9}]/u', $text) === 1 ? 0.0 : $letterSpacing;
    }

    /** Width including letter-spacing. */
    public function width(string $text, Font $font, ComputedStyle $style): float
    {
        if ($style->letterSpacing === 0.0) {
            // The font remembers these itself.
            return $font->width($text, $style->fontSize, $style->language);
        }
        $key = $style->fontSize.'/'.$style->letterSpacing.'/'.$style->language.'/'.$text;
        $cached = $this->widths[$font][$key] ?? null;
        if ($cached !== null) {
            return $cached;
        }
        $width = $font->width($text, $style->fontSize, $style->language);
        $spacing = self::spacing($text, $style->letterSpacing);
        if ($spacing !== 0.0) {
            // The backend spaces every character it draws, and never draws soft hyphens
            // or (see WordSplitter) variation selectors.
            $drawn = preg_replace('/[\x{AD}\x{FE00}-\x{FE0F}\x{E0100}-\x{E01EF}]/u', '', $text) ?? $text;
            $width += $spacing * $font->letters($drawn, $style->language);
        }
        if (strlen($text) <= self::CACHEABLE) {
            $this->widths[$font] ??= [];
            $this->widths[$font][$key] = $width;
        }

        return $width;
    }

    /** @return array{float, float, float} Ascent, descent and line gap of the style's primary font */
    public function metrics(ComputedStyle $style): array
    {
        $key = $this->face($style).'/'.$style->fontSize;
        if (! isset($this->metrics[$key])) {
            $font = $this->fonts->primary($style->fontFamily, $style->fontWeight, $style->italic);
            $this->metrics[$key] = [$font->ascent($style->fontSize), $font->descent($style->fontSize), $font->lineGap($style->fontSize)];
        }

        return $this->metrics[$key];
    }

    private function face(ComputedStyle $style): string
    {
        return implode(',', $style->fontFamily).'/'.$style->fontWeight.($style->italic ? 'i' : '');
    }
}
