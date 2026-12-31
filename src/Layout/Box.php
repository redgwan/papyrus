<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Barcode\Symbol;
use Papyrus\Paint\Image;
use Papyrus\Style\ComputedStyle;

/** A node of the box tree. Layout reads boxes and never changes them. */
final class Box
{
    /** @var list<Box> */
    public array $children = [];

    public string $text = '';

    public ?Image $image = null;

    /** A barcode, drawn where an image would be */
    public ?Symbol $barcode = null;

    /** Whether the value of the barcode is printed under it */
    public bool $barcodeText = false;

    /** List marker text, such as "•" or "3." */
    public ?string $marker = null;

    /** Element id, when something may link to it */
    public ?string $id = null;

    /** Link target, already checked to be safe */
    public ?string $link = null;

    /** The body element, whose background covers the page when the root has none */
    public bool $isBody = false;

    /** Outline level for headings, with its title */
    public ?int $bookmarkLevel = null;

    public string $bookmarkTitle = '';

    /** Columns that a table cell, column or column group covers */
    public int $colSpan = 1;

    /** Rows that a table cell covers; 0 is all to the end of the row group */
    public int $rowSpan = 1;

    public ?BoxNotes $notes = null;

    public function __construct(public readonly BoxKind $kind, public readonly ComputedStyle $style)
    {
    }

    /** A copy with another style and the same children. */
    public function withStyle(ComputedStyle $style): self
    {
        $copy = new self($this->kind, $style);
        foreach (get_object_vars($this) as $name => $value) {
            if ($name !== 'kind' && $name !== 'style') {
                $copy->$name = $value;
            }
        }

        return $copy;
    }

    /**
     * Whether the box starts a block formatting context of its own, wherever it stands. The root,
     * floats and table cells do so as well, which is up to those who lay them out.
     */
    public function startsContext(): bool
    {
        $display = $this->style->display;

        // The block around a table and its captions
        return $display === 'table' || $display === 'table-caption' || $display === 'inline-block'
            || ($this->style->placement !== null && ($this->style->placement->isContext || $this->style->placement->isAbsolute()))
            || ($this->children !== [] && ($this->children[0]->style->display === 'table-caption'
                || $this->children[count($this->children) - 1]->style->display === 'table-caption'));
    }

    public function hasInlineChildren(): bool
    {
        return $this->children !== [] && $this->children[0]->kind->isInlineLevel();
    }
}
