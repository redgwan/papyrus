<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Text\Font;

/** At size 10: 10px per character, ascent 8, descent 2. "AV" kerns by -2px. */
final class FakeFont implements Font
{
    public function width(string $text, float $size, string $language = ''): float
    {
        return (mb_strlen($text) * 10 - substr_count($text, 'AV') * 2) * $size / 10;
    }

    public function letters(string $text, string $language = ''): int
    {
        return mb_strlen($text);
    }

    public function ascent(float $size): float
    {
        return 0.8 * $size;
    }

    public function descent(float $size): float
    {
        return 0.2 * $size;
    }

    public function lineGap(float $size): float
    {
        return 0.0;
    }

    public function supports(string $text): bool
    {
        return true;
    }
}
