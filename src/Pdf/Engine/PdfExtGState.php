<?php

declare(strict_types=1);

namespace Papyrus\Pdf\Engine;

/**
 * PDF Extended Graphics State (ExtGState).
 *
 * Describes graphics state parameters that cannot be expressed via inline
 * operators (for example opacity / transparency). Applied in a content
 * stream via the `<name> gs` operator.
 *
 * ISO 32000-1 §8.4.5 / §11.3 — Transparent imaging model.
 * Transparency requires PDF 1.4+. Documents are written as 1.7.
 *
 * Fields:
 *  - $fillOpacity (/ca, 0..1) — alpha for fill operators (including image Do).
 *  - $strokeOpacity (/CA, 0..1) — alpha for stroke operators.
 *
 * Hashing: readonly VO; equality by content is delegated to the
 * caller (see Page::registerExtGState).
 */
final readonly class PdfExtGState
{
    public function __construct(
        public ?float $fillOpacity = null,
        public ?float $strokeOpacity = null,
        /** /BM, without the slash */
        public ?string $blendMode = null,
        /** A shading whose lightness is the alpha, drawn over $maskBox: a soft mask */
        public ?PdfShading $mask = null,
        /** @var array{float, float, float, float}|null */
        public ?array $maskBox = null,
    ) {}

    /**
     * Unique key for dedup within a page (one ExtGState per
     * comparable opacity tuple).
     */
    public function key(): string
    {
        return ($this->blendMode ?? '').($this->mask === null ? '' : serialize([$this->mask, $this->maskBox])).sprintf(
            'ca=%s,CA=%s',
            $this->fillOpacity === null ? '-' : (string) $this->fillOpacity,
            $this->strokeOpacity === null ? '-' : (string) $this->strokeOpacity,
        );
    }

    /**
     * Body for PDF object emission.
     */
    /** @param int|null $maskForm The form that draws the soft mask */
    public function toDictBody(?int $maskForm = null): string
    {
        $parts = ['/Type /ExtGState'];
        if ($this->fillOpacity !== null) {
            $parts[] = '/ca '.$this->formatNumber($this->fillOpacity);
        }
        if ($this->strokeOpacity !== null) {
            $parts[] = '/CA '.$this->formatNumber($this->strokeOpacity);
        }

        if ($this->blendMode !== null) {
            $parts[] = '/BM /'.$this->blendMode;
        }
        if ($maskForm !== null) {
            $parts[] = "/SMask << /Type /Mask /S /Luminosity /G $maskForm 0 R >>";
        }

        return '<< '.implode(' ', $parts).' >>';
    }

    private function formatNumber(float $n): string
    {
        if ($n === floor($n)) {
            return (string) (int) $n;
        }

        return rtrim(rtrim(sprintf('%.4F', $n), '0'), '.');
    }
}
