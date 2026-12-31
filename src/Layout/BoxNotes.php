<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Style\ComputedStyle;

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

    /** Of an inline-block: the style of an anonymous block beside it */
    public ?ComputedStyle $around = null;

    /** On the block around an inline table, whose baseline is that of its first row */
    public bool $isInlineTable = false;

    /**
     * On a block with inline content: positioned boxes, shifted inline boxes or inline-blocks
     * with such inside stand in it. On the root box: the document positions something.
     */
    public bool $positions = false;

    /** @var list<Box> On the root box: the holders of fixed boxes, in the order of the document */
    public array $fixed = [];

    /** @var list<\Papyrus\Style\Placement> On a table cell: the row and row group that are shifted */
    public array $shifts = [];

    /** For a box made around another one, whose floats and positioned boxes then stand in it as well */
    public static function around(Box $box): ?self
    {
        $floats = $box->notes->floats ?? false;
        $positions = $box->notes->positions ?? false;
        if (! $floats && ! $positions) {
            return null;
        }
        $notes = new self;
        $notes->floats = $floats;
        $notes->positions = $positions;
        $notes->fixed = $box->notes->fixed ?? [];

        return $notes;
    }
}
