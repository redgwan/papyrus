<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/**
 * What few boxes carry. It stands aside so that a box stays small: a large table holds
 * tens of thousands of them.
 */
final class BoxNotes
{
    /** Set on the box of a ::before or ::after pseudo-element */
    public ?string $pseudo = null;

    /**
     * What page margin boxes learn from the page this box starts on, and further ids that
     * lead to it, and what the box does to the page counter
     *
     * @var list<array{'string', string, string}|array{'running', string, Box}|array{'id', string, string}|array{'page', int, array{int|null, int|null, int|null, string|null}}>
     */
    public array $marks = [];

    /** @var list<array{'string', string, string}|array{'running', string, Box}|array{'id', string, string}|array{'page', int, array{int|null, int|null, int|null, string|null}}> On the root box: marks that nothing follows */
    public array $endMarks = [];

    /** On the root box: what needs to know about pages */
    public ?PageNeeds $needs = null;

    /** Only there for the marks of a running element: it gives them to a neighbour */
    public bool $loose = false;

    /** The id a row of the table of contents leads to; empty for the contents as a whole */
    public ?string $contentsRow = null;

    /** Whether floats stand in this box, those in a formatting context inside it aside */
    public bool $floats = false;

    /** Whether this box or one in it may move below a float around it, those in a context inside it aside */
    public bool $clears = false;

    /** On a floated image, a block around the image itself: percentages are of the block outside */
    public bool $isReplaced = false;

    /** On a float made for ::first-letter: it stays on the page of the lines beside it */
    public bool $isDropCap = false;

    /** On the text of a floated first letter: it is not read out here, but with the rest of its word */
    public bool $isUnread = false;

    /** On the text after a floated first letter: the letter, read out before the text */
    public string $readBefore = '';

    /** On text cut inside a cursive word: the letters keep their joined forms */
    public bool $joinsBefore = false;

    public bool $joinsAfter = false;

    /** For a box made around another one, whose floats then stand in it as well */
    public static function around(Box $box): ?self
    {
        if (! ($box->notes->floats ?? false)) {
            return null;
        }
        $notes = new self;
        $notes->floats = true;

        return $notes;
    }
}
