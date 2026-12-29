<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Paint;

use Papyrus\Text\Font;
use Papyrus\Text\FontProvider;

/** One font: every character is half the size wide, ascent 0.8 and descent 0.2. */
final class FakeFonts implements Font, FontProvider
{
    public function width(string $text, float $size, string $language = ''): float
    {
        return mb_strlen($text) * $size / 2;
    }

    public function letters(string $text, string $language = ''): int
    {
        return mb_strlen($text);
    }

    public function ascent(float $size): float
    {
        return $size * 0.8;
    }

    public function descent(float $size): float
    {
        return $size * 0.2;
    }

    public function lineGap(float $size): float
    {
        return 0.0;
    }

    public function supports(string $text): bool
    {
        return true;
    }

    public function runs(string $text, array $families, int $weight, bool $italic, string $indicLetter = ''): array
    {
        return [['text' => $text, 'font' => $this]];
    }

    public function primary(array $families, int $weight, bool $italic): Font
    {
        return $this;
    }
}
