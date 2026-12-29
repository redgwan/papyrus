<?php

declare(strict_types=1);

namespace Papyrus\Text;

/**
 * A font that may move glyphs for what stands beyond a space, as Nastaliq fonts do. Its words
 * cannot be added up to the width of a line.
 */
interface KernsAcrossSpaces
{
    /** Whether that may happen to this text. */
    public function kernsAcrossSpaces(string $text, string $language): bool;
}
