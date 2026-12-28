<?php

declare(strict_types=1);

namespace Papyrus\Pdf;

use Dskripchenko\PhpPdf\Font\Ttf\TtfFile;
use Dskripchenko\PhpPdf\Pdf\PdfFont;
use Papyrus\Text\Font;

/** A TrueType or OpenType face, measured exactly as php-pdf draws it. */
final class PhpPdfFont implements Font
{
    private const CACHE_MAX = 4096;

    /** Only used to measure: measuring marks glyphs as used, so documents get their own instance. */
    private readonly PdfFont $measurer;

    /** @var array<string, int> Advance in 1000/em units */
    private array $widths = [];

    public function __construct(private readonly TtfFile $ttf)
    {
        $this->measurer = new PdfFont($ttf);
    }

    /** @param string $source A file path, or the font file itself when $isBytes is true */
    public static function load(string $source, bool $isBytes = false): self
    {
        // The parser reports truncated files as PHP warnings.
        set_error_handler(
            static fn (int $level, string $message): never => throw new \ErrorException($message, 0, $level),
            E_WARNING | E_NOTICE,
        );
        try {
            return new self($isBytes ? new TtfFile($source) : TtfFile::fromFile($source));
        } finally {
            restore_error_handler();
        }
    }

    /** A font object for one document, so that its subset holds only that document's glyphs. */
    public function createPdfFont(): PdfFont
    {
        return new PdfFont($this->ttf);
    }

    public function width(string $text, float $size): float
    {
        $units = $this->widths[$text] ?? null;
        if ($units === null) {
            $units = 0;
            foreach ($this->segments($text) as $segment) {
                foreach ($this->clusters($segment) as $cluster) {
                    $units += $cluster['advance'] - $cluster['kern'];
                }
            }
            if (count($this->widths) >= self::CACHE_MAX) {
                unset($this->widths[array_key_first($this->widths)]);
            }
            $this->widths[$text] = $units;
        }

        return $units * $size / 1000;
    }

    public function ascent(float $size): float
    {
        return $this->ttf->ascent() * $size / $this->ttf->unitsPerEm();
    }

    public function descent(float $size): float
    {
        return abs($this->ttf->descent()) * $size / $this->ttf->unitsPerEm();
    }

    public function supports(string $text): bool
    {
        $visible = preg_replace('/[\s\p{Cc}]+/u', '', mb_scrub($text, 'UTF-8')) ?? '';
        foreach (mb_str_split($visible, 1, 'UTF-8') as $char) {
            if ($this->ttf->glyphIdForChar((int) mb_ord($char, 'UTF-8')) === 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * The text as it must be drawn: valid UTF-8 without control characters, in pieces
     * that are shaped separately.
     *
     * @internal
     *
     * @return list<string>
     */
    public function segments(string $text): array
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]/', ' ', mb_scrub($text, 'UTF-8')) ?? '';

        // php-pdf miscounts a ligature glyph typed directly in a string that also forms it.
        return preg_split('/([\x{FB00}-\x{FB06}])/u', $clean, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * One entry per glyph: its source text, advance, and the kerning to subtract before it.
     *
     * @internal
     *
     * @return list<array{text: string, length: int, advance: int, kern: int}>
     */
    public function clusters(string $segment): array
    {
        $clusters = [];
        $previous = null;
        foreach ($this->measurer->shapedGlyphs($segment) as ['gid' => $gid, 'sourceCps' => $codepoints]) {
            $clusters[] = [
                'text' => implode('', array_map(static fn (int $cp): string => (string) mb_chr($cp, 'UTF-8'), $codepoints)),
                'length' => count($codepoints),
                // php-pdf writes no width for .notdef, so readers use the default of 1000.
                'advance' => $gid === 0 ? 1000 : $this->measurer->widthOfGlyphPdfUnits($gid),
                'kern' => $previous === null ? 0 : $this->measurer->kerningPdfUnits($previous, $gid),
            ];
            $previous = $gid;
        }

        return $clusters;
    }
}
