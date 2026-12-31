<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** A note at the bottom of a page. The box of its call in the text carries it. */
final class Footnote
{
    /**
     * With numbers that start again on each page: what the call and the marker say.
     *
     * @var list<array{Box, list<string|FootnoteNumber>}>
     */
    public array $numbers = [];

    /**
     * @param  Box  $box  A block with the marker in it
     * @param  int  $index  Its place among the notes of the document
     * @param  string  $policy  auto, line or block: what may be done when it does not fit
     */
    public function __construct(public readonly Box $box, public readonly int $index, public readonly string $policy)
    {
    }

    /** The note that a box in the text calls, if it calls one. */
    public static function calledBy(Box $box): ?self
    {
        return $box->notes?->footnote;
    }
}
