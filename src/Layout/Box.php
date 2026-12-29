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

    public function __construct(public readonly BoxKind $kind, public readonly ComputedStyle $style)
    {
    }

    public function hasInlineChildren(): bool
    {
        return $this->children !== [] && $this->children[0]->kind->isInlineLevel();
    }
}
