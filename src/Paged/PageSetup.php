<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Css\PageRule;
use Papyrus\Layout\Box;
use Papyrus\Limits;
use Papyrus\PapyrusException;
use Papyrus\Style\ComputedStyle;

/**
 * What the caller decides about pages; @page rules win over the size and margins given here.
 * All lengths are CSS pixels. The defaults are A4 with 20mm margins.
 */
final readonly class PageSetup
{
    /**
     * @param  Box|null  $header  Block box repeated on every page; "{page}" and "{pages}" in its text are replaced
     * @param  Box|null  $footer  Likewise
     * @param  list<PageRule>  $pageRules  In source order
     * @param  ComputedStyle  $rootStyle  Of the root element; page margin boxes inherit from it
     * @param  string|null  $pageFormat  With Document::pageNumbering(), the format of the first pages
     */
    public function __construct(
        public float $width = 210 * 96 / 25.4,
        public float $height = 297 * 96 / 25.4,
        public float $marginTop = 20 * 96 / 25.4,
        public float $marginRight = 20 * 96 / 25.4,
        public float $marginBottom = 20 * 96 / 25.4,
        public float $marginLeft = 20 * 96 / 25.4,
        public ?Box $header = null,
        public ?Box $footer = null,
        public array $pageRules = [],
        public ComputedStyle $rootStyle = new ComputedStyle(),
        public Limits $limits = new Limits(),
        public ?string $pageFormat = null,
    ) {
        if (! ($width > 0 && $height > 0 && is_finite($width) && is_finite($height))) {
            throw new PapyrusException('The page size must be positive.');
        }
    }
}
