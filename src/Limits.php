<?php

declare(strict_types=1);

namespace Papyrus;

/** Upper bounds that make hostile or broken input fail cleanly. */
final readonly class Limits
{
    public function __construct(
        public int $maxPages = 5000,
        public int $maxElements = 100_000,
        public int $maxDepth = 200,
        public int $maxAssetBytes = 32 * 1024 * 1024,
        public int $maxImagePixels = 50_000_000,
        public float $maxSeconds = 0.0,
        /**
         * Cap on one PNG that the PDF backend must unpack in PHP (transparency
         * or interlacing), in units of roughly one unpacked byte. The default
         * fits 2000x2000 8-bit RGBA, about 4 s at worst. With gd, larger images
         * are reduced to fit; without it they are refused.
         */
        public int $maxDecodedImageCost = 18_100_000,
        /** The same, summed over all images of one document. */
        public int $maxTotalDecodedImageCost = 55_000_000,
        /** Per stylesheet. About 1.2 MB of ordinary CSS; keeps hostile CSS within 128 MB. */
        public int $maxCssTokens = 500_000,
        /** Element and selector pairs matched in one document */
        public int $maxSelectorMatches = 5_000_000,
        /** Tokens produced by var() in one document */
        public int $maxVariableCost = 1_000_000,
        /**
         * Copies of a background image drawn for one box on one page. A box that needs
         * more gets the image stretched along the repeating sides instead.
         */
        public int $maxBackgroundTiles = 10_000,
        /** The same, summed over all boxes and pages of one document. */
        public int $maxTotalBackgroundTiles = 500_000,
    ) {
    }
}
