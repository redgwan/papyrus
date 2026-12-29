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

    /** Set on the box of a ::before or ::after pseudo-element */
    public ?string $pseudo = null;

    /** @var list<array{'string', string, string}|array{'running', string, Box}> What page margin boxes learn from the page this box starts on */
    public array $marks = [];

    /** On the root box: what needs to know about pages */
    public ?PageNeeds $needs = null;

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

    public function hasInlineChildren(): bool
    {
        return $this->children !== [] && $this->children[0]->kind->isInlineLevel();
    }
}
