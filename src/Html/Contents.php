<?php

declare(strict_types=1);

namespace Papyrus\Html;

/**
 * What a table of contents tells the box builder about elements of the document. It is kept
 * beside the document, not in attributes, which a document could write itself.
 */
final class Contents
{
    /** @var \SplObjectStorage<\Dom\Element, string> A row: the id of its heading; "" for contents with their own page break */
    public \SplObjectStorage $rows;

    /** @var \SplObjectStorage<\Dom\Element, string> A heading that cannot be linked by its id attribute: the id to use */
    public \SplObjectStorage $ids;

    public function __construct()
    {
        $this->rows = new \SplObjectStorage;
        $this->ids = new \SplObjectStorage;
    }
}
