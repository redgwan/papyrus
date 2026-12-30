<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Dom\Element;
use Dom\HTMLDocument;
use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\PageNumbering;

/** The elements at which the parts of a PageNumbering begin. */
final class PartStarts
{
    /**
     * @return \SplObjectStorage<Element, array{int|null, string}> number and format; of two parts on one element,
     *         the later one. It holds the elements, so that the DOM hands out the same objects again.
     */
    public static function find(HTMLDocument $document, PageNumbering $numbering, Warnings $warnings): \SplObjectStorage
    {
        /** @var \SplObjectStorage<Element, array{int|null, string}> $starts */
        $starts = new \SplObjectStorage;
        foreach ($numbering->parts as $part) {
            Budget::check();
            // The one lookup, so that a guarded matcher can take its place.
            $element = $document->querySelector($part->query);
            if ($element === null) {
                $warnings->add('Page numbering: nothing matches "'.$part->selector.'", so that part does not start');

                continue;
            }
            $starts[$element] = [$part->start, $part->format];
        }

        return $starts;
    }
}
