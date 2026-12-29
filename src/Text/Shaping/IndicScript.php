<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

use Papyrus\Text\Shaping\IndicSyllables as Syllables;

/**
 * What sets the Indic scripts apart from each other, as in HarfBuzz's hb-ot-shaper-indic.cc and
 * hb-ot-shaper-vowel-constraints.cc. The cases are the older OpenType script tags.
 *
 * @internal
 */
enum IndicScript: string
{
    case Devanagari = 'deva';
    case Bengali = 'beng';
    case Gurmukhi = 'guru';
    case Gujarati = 'gujr';
    case Oriya = 'orya';
    case Tamil = 'taml';
    case Telugu = 'telu';
    case Kannada = 'knda';
    case Malayalam = 'mlym';

    /** Vowel letters, and signs, with the signs that make them look like another letter */
    private const CONFUSABLE = [
        0x0905 => [0x093A, 0x093B, 0x093E, 0x0945, 0x0946, 0x0949, 0x094A, 0x094B, 0x094C, 0x094F, 0x0956, 0x0957],
        0x0906 => [0x093A, 0x0945, 0x0946, 0x0947, 0x0948], 0x0909 => [0x0941], 0x090F => [0x0945, 0x0946, 0x0947],
        0x0985 => [0x09BE], 0x098B => [0x09C3], 0x098C => [0x09E2],
        0x0A05 => [0x0A3E, 0x0A48, 0x0A4C], 0x0A72 => [0x0A3F, 0x0A40, 0x0A47], 0x0A73 => [0x0A41, 0x0A42, 0x0A4B],
        0x0A85 => [0x0ABE, 0x0AC5, 0x0AC7, 0x0AC8, 0x0AC9, 0x0ACB, 0x0ACC], 0x0AC5 => [0x0ABE],
        0x0B05 => [0x0B3E], 0x0B0F => [0x0B57], 0x0B13 => [0x0B57],
        0x0B85 => [0x0BC2],
        0x0C12 => [0x0C4C, 0x0C55], 0x0C3F => [0x0C55], 0x0C46 => [0x0C55], 0x0C4A => [0x0C55],
        0x0C89 => [0x0CBE], 0x0C8B => [0x0CBE], 0x0C92 => [0x0CCC],
        0x0D07 => [0x0D57], 0x0D09 => [0x0D57], 0x0D0E => [0x0D46], 0x0D12 => [0x0D3E, 0x0D57],
    ];

    /** @return list<string> OpenType script tags, best first */
    public function tags(): array
    {
        $new = match ($this) {
            self::Devanagari => 'dev2',
            self::Bengali => 'bng2',
            self::Gurmukhi => 'gur2',
            self::Gujarati => 'gjr2',
            self::Oriya => 'ory2',
            self::Tamil => 'tml2',
            self::Telugu => 'tel2',
            self::Kannada => 'knd2',
            self::Malayalam => 'mlm2',
        };

        return [$new, $this->value];
    }

    public function virama(): int
    {
        return match ($this) {
            self::Devanagari => 0x094D,
            self::Bengali => 0x09CD,
            self::Gurmukhi => 0x0A4D,
            self::Gujarati => 0x0ACD,
            self::Oriya => 0x0B4D,
            self::Tamil => 0x0BCD,
            self::Telugu => 0x0C4D,
            self::Kannada => 0x0CCD,
            self::Malayalam => 0x0D4D,
        };
    }

    /** Where the reph goes: the place in the syllable that it follows, or the last one */
    public function rephPlace(): int
    {
        return match ($this) {
            self::Oriya, self::Malayalam => Syllables::AFTER_BASE,
            self::Bengali => Syllables::AFTER_BELOW,
            default => Syllables::LAST,
        };
    }

    /** Whether a ra only becomes a reph if the text asks for it with a ZWJ */
    public function hasExplicitReph(): bool
    {
        return $this === self::Telugu;
    }

    /** Whether consonants before the base may take the form they have below it */
    public function hasFormsBelowBeforeBase(): bool
    {
        return $this !== self::Telugu && $this !== self::Kannada;
    }

    /** Whether 'half' makes half letters; in other scripts it makes whole letters without a vowel */
    public function hasHalfForms(): bool
    {
        return $this !== self::Tamil && $this !== self::Malayalam;
    }

    public static function areConfusable(int $vowel, int $sign): bool
    {
        return isset(self::CONFUSABLE[$vowel]) && in_array($sign, self::CONFUSABLE[$vowel], true);
    }
}
