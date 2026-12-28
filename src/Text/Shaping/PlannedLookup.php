<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

/**
 * A lookup together with how the features that use it want it applied.
 *
 * @internal
 */
final class PlannedLookup
{
    /**
     * @param int  $mask        Bits of the glyphs it applies to
     * @param bool $skipZwnj    Whether contexts may reach over a ZWNJ
     * @param bool $skipZwj     Whether glyphs with a ZWJ between them may be matched
     * @param bool $perSyllable Whether it must stay within a syllable
     */
    public function __construct(
        public readonly Lookup $lookup,
        public int $mask,
        public bool $skipZwnj,
        public bool $skipZwj,
        public bool $perSyllable,
    ) {}
}
