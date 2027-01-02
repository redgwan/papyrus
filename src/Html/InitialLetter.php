<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Papyrus\Pdf\PhpPdfFont;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;
use Papyrus\Text\Font;
use Papyrus\Text\FontProvider;

/**
 * The size and place of a letter with "initial-letter" (CSS Inline 3), worked out from the fonts.
 * The letter's top stands level with the top of the letters in the first line, and its base on the
 * baseline of the line it sinks to. The top is the cap height in Latin, Greek and Cyrillic, the
 * headline in Bangla, Devanagari and the like, and the letter named for its script below.
 */
final class InitialLetter
{
    /**
     * Blocks of characters and the letter whose top marks the height of their script: alef in Hebrew
     * and Arabic, a letter with the headline in the hanging scripts.
     */
    private const array REFERENCES = [
        [0x0590, 0x05FF, "\u{5D0}"], [0x0600, 0x06FF, "\u{627}"], [0x0750, 0x077F, "\u{627}"],
        [0x08A0, 0x08FF, "\u{627}"], [0x0900, 0x097F, "\u{915}"], [0x0980, 0x09FF, "\u{995}"],
        [0x0A00, 0x0A7F, "\u{A15}"], [0x0A80, 0x0AFF, "\u{A95}"], [0x0B00, 0x0B7F, "\u{B15}"],
        [0x0B80, 0x0BFF, "\u{B95}"], [0x0C00, 0x0C7F, "\u{C15}"], [0x0C80, 0x0CFF, "\u{C95}"],
        [0x0D00, 0x0D7F, "\u{D15}"], [0x0D80, 0x0DFF, "\u{D9A}"], [0x0E00, 0x0E7F, "\u{E01}"],
        [0x0F00, 0x0FFF, "\u{F40}"], [0x3040, 0x9FFF, "\u{6C38}"],
    ];

    /** Used where a font tells nothing about its letters, in em */
    private const float CAP_HEIGHT = 0.7;

    /** Ink below the baseline that may reach into the line under the letter's last, in lines */
    private const float TOLERANCE = 0.05;

    private const float LARGEST = 10000.0;

    public function __construct(private readonly FontProvider $fonts)
    {
    }

    /**
     * @param  ComputedStyle  $block  Of the block that has the first line
     * @param  ComputedStyle  $text  Of the text the letter began
     * @param  ComputedStyle  $style  Of the letter
     * @param  string  $letter  As it is drawn, with GlyphRun::JOINER where it joins the word
     * @param  string  $following  The first bytes of the text after it
     * @param  array{float, int}  $initial  Its height in lines, and the line it stands on
     * @return array{float, float, array<string, Length>, float} The letter's font size, line height and
     *                                                        margins, and by how much the first line starts lower
     */
    public function measure(ComputedStyle $block, ComputedStyle $text, ComputedStyle $style, string $letter, string $following, array $initial): array
    {
        [$size, $sink] = $initial;
        $reference = self::reference($letter);
        $sample = mb_scrub(mb_strcut($following, 0, 64, 'UTF-8'), 'UTF-8');

        // The first line, as LineComposer builds it: the block's own font and those of the text.
        $above = $below = 0.0;
        // With a set line height only the style's first font counts; fallback fonts make a normal one higher.
        $faces = $text->lineHeight === null ? $this->faces($text, $reference.$sample) : [[$text, $this->primary($text)]];
        foreach ([[$block, $this->primary($block)], ...$faces] as [$of, $font]) {
            $ascent = $font->ascent($of->fontSize);
            $descent = $font->descent($of->fontSize);
            $leading = $of->lineHeight === null ? $font->lineGap($of->fontSize) / 2 : ($of->lineHeight - $ascent - $descent) / 2;
            $above = max($above, $ascent + $leading);
            $below = max($below, $descent + $leading);
        }
        $pitch = max(1.0, $above + $below);
        $font = $this->faces($style, $letter)[0][1];
        $top = $this->top($this->faces($text, $reference === '' ? 'H' : $reference)[0][1], $reference) * $text->fontSize;
        $ratio = $this->top($font, $reference);
        $fontSize = min(self::LARGEST, max(0.0, (($size - 1) * $pitch + $top) / $ratio));

        // The content box ends on the baseline, where the font's metrics let it.
        // The baseline stands where the letter's own line height puts it, which the first font decides.
        $first = $this->primary($style);
        $difference = $first->ascent($fontSize) - $first->descent($fontSize);
        $lineHeight = max($difference, $ratio * $fontSize);
        $baseline = ($lineHeight + $difference) / 2;

        $raise = max(0.0, $size - $sink) * $pitch;
        $inside = $style->borderTopWidth + $style->paddingTop->px + $baseline - $ratio * $fontSize;
        $marginTop = $above - $top + max(0.0, $sink - $size) * $pitch - $inside;

        // Lines go beside the letter down to the one it stands on, and further if it hangs below that.
        $base = $above + ($sink - 1) * $pitch;
        $ink = $font instanceof PhpPdfFont ? $font->ink($letter) : null;
        $reach = $base + max(0.0, -($ink[1] ?? 0.0)) * $fontSize - ($above - $top);
        $lines = max($sink, (int) ceil(min(1000.0, $reach / $pitch - self::TOLERANCE)));
        $box = $style->borderTopWidth + $style->paddingTop->px + $lineHeight + $style->paddingBottom->px + $style->borderBottomWidth;
        $own = $style->marginTop ?? new Length(0);
        $end = $style->marginBottom ?? new Length(0);
        // Half a pixel short, so that rounding cannot put one more line beside it.
        $marginBottom = $raise + $lines * $pitch - 0.5 - $marginTop - $box + $end->px;

        $margins = [
            'marginTop' => new Length($marginTop + $own->px, $own->percent),
            'marginBottom' => new Length($marginBottom, $end->percent),
        ];
        // The side bearings are trimmed, so that the letter's ink stands at the margin, as in browsers.
        // Ink that reaches past its advance, such as a joining stroke, gets room, not the text. A space before the letter was written on purpose and stays.
        if ($ink !== null && preg_match('/^\p{Zs}/u', $letter) !== 1) {
            foreach (['marginLeft' => $ink[2], 'marginRight' => $ink[3]] as $side => $bearing) {
                $margin = $style->$side ?? new Length(0);
                $margins[$side] = new Length($margin->px - $bearing * $fontSize, $margin->percent);
            }
        }

        return [$fontSize, $lineHeight, $margins, $raise];
    }

    /**
     * The line height of an empty inline box and its shift from the baseline, with which it raises
     * its line by so much.
     *
     * @return array{float, float}
     */
    public function strut(ComputedStyle $block, ComputedStyle $text, float $raise): array
    {
        $font = $this->primary($text);
        $above = 0.0;
        foreach ([[$block, $this->primary($block)], [$text, $font]] as [$of, $face]) {
            $ascent = $face->ascent($of->fontSize);
            $leading = $of->lineHeight === null ? $face->lineGap($of->fontSize) / 2 : ($of->lineHeight - $ascent - $face->descent($of->fontSize)) / 2;
            $above = max($above, $ascent + $leading);
        }
        $ascent = $font->ascent($text->fontSize);

        // As high as the font, so that half of no leading comes on top.
        return [$ascent + $font->descent($text->fontSize), $above + $raise - $ascent];
    }

    /** The letter that shows the height of a script; empty for those measured by their capitals. */
    private static function reference(string $letter): string
    {
        $code = preg_match('/[\p{L}\p{N}]/u', $letter, $match) === 1 ? (int) mb_ord($match[0], 'UTF-8') : 0;
        foreach (self::REFERENCES as [$from, $to, $reference]) {
            if ($code >= $from && $code <= $to) {
                return $reference;
            }
        }

        return '';
    }

    /** The height of a font's capitals, or of the reference letter of another script, in em. */
    private function top(Font $font, string $reference): float
    {
        $top = null;
        if ($font instanceof PhpPdfFont) {
            $top = $reference === '' ? $font->capHeight() ?? $font->ink('H')[0] ?? null : $font->ink($reference)[0] ?? $font->capHeight();
        }

        return $top !== null && $top > 0.1 ? $top : self::CAP_HEIGHT;
    }

    private function primary(ComputedStyle $style): Font
    {
        return $this->fonts->primary($style->fontFamily, $style->fontWeight, $style->italic);
    }

    /** @return non-empty-list<array{ComputedStyle, Font}> */
    private function faces(ComputedStyle $style, string $text): array
    {
        $faces = [];
        foreach ($this->fonts->runs($text, $style->fontFamily, $style->fontWeight, $style->italic) as $run) {
            $faces[] = [$style, $run['font']];
        }

        return $faces === [] ? [[$style, $this->primary($style)]] : $faces;
    }
}
