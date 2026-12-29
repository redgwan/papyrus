<?php

declare(strict_types=1);

namespace Papyrus\Text;

interface FontProvider
{
    /**
     * Splits text into runs, each with the first suitable font that has the glyphs.
     * Joining the runs gives back the input. Characters no font supports use the first
     * font and are reported as a warning.
     *
     * @param  list<string>  $families  In order of preference; generic names are allowed
     * @param  string  $indicLetter  The last Indic letter before the text, whose font a danda takes
     * @return list<array{text: string, font: Font}>
     */
    public function runs(string $text, array $families, int $weight, bool $italic, string $indicLetter = ''): array;

    /**
     * The first available font, used for line-height struts.
     *
     * @param  list<string>  $families
     */
    public function primary(array $families, int $weight, bool $italic): Font;
}
