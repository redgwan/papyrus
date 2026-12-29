<?php

declare(strict_types=1);

namespace Papyrus\Text;

/**
 * What the fonts of one document may cost together. A limit for each font alone is not enough,
 * as a document may bring any number of them.
 *
 * @internal
 */
final class FontBudget
{
    /** Bytes of memory the parsed tables of fonts that are not bundled may take, as estimated */
    public int $memory = 48_000_000;

    /** Bytes of the faces taken out of font collections, each of which is held on its own */
    public int $faceBytes = 64_000_000;

    /** Lookup steps that shaping may use beyond what each glyph pays for */
    public int $steps = 500_000;

    /** Steps for finding out which fonts can have their words shaped one by one */
    public int $checks = 1_000_000;

    /** Lookup indices and subtables that may be read from layout tables */
    public int $reads = 400_000;

    /** Glyphs that shaped text may have beyond a quarter more than it has characters */
    public int $glyphs = 10_000;
}
