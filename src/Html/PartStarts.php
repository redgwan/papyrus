<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Papyrus\Budget;
use Papyrus\Css\Matcher;
use Papyrus\Css\Selector;
use Papyrus\Css\Tokenizer;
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
        $matcher = new Matcher($document);
        foreach ($numbering->parts as $part) {
            Budget::check();
            $element = self::first($matcher, $part->query);
            if ($element === null) {
                $warnings->add('Page numbering: nothing matches "'.$part->selector.'", so that part does not start');

                continue;
            }
            $starts[$element] = [$part->start, $part->format];
        }

        return $starts;
    }

    /** The first element in the document that any selector of the list matches. */
    private static function first(Matcher $matcher, string $query): ?Element
    {
        $first = null;
        foreach (Selector::split(Tokenizer::tokenize($query)) as $selector) {
            foreach ($matcher->find($selector) ?? [] as $element) {
                if ($first === null || ($element->compareDocumentPosition($first) & Node::DOCUMENT_POSITION_FOLLOWING) !== 0) {
                    $first = $element;
                }
                break;
            }
        }

        return $first;
    }
}
