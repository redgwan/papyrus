<?php

declare(strict_types=1);

namespace Papyrus;

/** Upper bounds that make hostile or broken input fail cleanly. */
final readonly class Limits
{
    public function __construct(
        public int $maxPages = 5000,
        public int $maxElements = 500_000,
        public int $maxDepth = 200,
        public int $maxAssetBytes = 32 * 1024 * 1024,
        public int $maxImagePixels = 50_000_000,
        public float $maxSeconds = 0.0,
        /**
         * Cap on one PNG that the PDF backend must unpack in PHP (transparency
         * or interlacing), in units of roughly one unpacked byte. The default is
         * about 2 s and 64 MB: some 1.3 million 8-bit RGBA pixels.
         */
        public int $maxDecodedImageCost = 6_000_000,
        /** The same, summed over all images of one document. */
        public int $maxTotalDecodedImageCost = 30_000_000,
    ) {
    }
}
