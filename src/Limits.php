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
        /** Per stylesheet. About 1.2 MB of ordinary CSS; keeps hostile CSS within 128 MB. */
        public int $maxCssTokens = 500_000,
    ) {
    }
}
