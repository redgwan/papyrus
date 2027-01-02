<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Text\Font;
use Papyrus\Text\FontProvider;

/** Every character is as wide as the font size. Non-ASCII letters "ß…ÿ" keep the same font. */
final class FakeFonts implements FontProvider
{
    public readonly FakeFont $latin;

    /** Used for Greek letters, to exercise words in two fonts */
    public readonly FakeFont $greek;

    public function __construct()
    {
        $this->latin = new FakeFont;
        $this->greek = new FakeFont;
    }

    // sc: keeps out marks that newer PCRE2 also lists as Greek, such as U+0301.
    public function runs(string $text, array $families, int $weight, bool $italic, string $indicLetter = ''): array
    {
        preg_match_all('/\p{sc:Greek}+|\P{sc:Greek}+/u', $text, $matches);

        return array_map(
            fn (string $run): array => ['text' => $run, 'font' => preg_match('/^\p{sc:Greek}/u', $run) === 1 ? $this->greek : $this->latin],
            $matches[0],
        );
    }

    public function primary(array $families, int $weight, bool $italic): Font
    {
        return $this->latin;
    }
}
