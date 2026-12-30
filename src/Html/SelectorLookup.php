<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Papyrus\Css\DomSelector;
use Papyrus\Css\Matcher;
use Papyrus\Css\Parser;
use Papyrus\Css\Selector;
use Papyrus\Css\Tokenizer;
use Papyrus\PapyrusException;

/**
 * Finds the elements that a selector given in PHP matches. The one place where such a selector
 * meets the DOM.
 *
 * @internal
 */
final class SelectorLookup
{
    private const int MAX_SELECTOR = 4096;

    /**
     * The selector in the form that the DOM matches.
     *
     * @param  string  $of  what the selector belongs to, for the message
     *
     * @throws PapyrusException for a selector that cannot be used
     */
    public static function query(string $selector, string $of): string
    {
        $shown = mb_strimwidth(mb_scrub($selector, 'UTF-8'), 0, 80, '...', 'UTF-8');
        $invalid = new PapyrusException("The selector \"$shown\" of $of is invalid or not supported.");
        if (strlen($selector) > self::MAX_SELECTOR) {
            throw new PapyrusException("The selector of $of is longer than ".self::MAX_SELECTOR.' bytes.');
        }
        $queries = [];
        foreach (Selector::split(Parser::trim(Tokenizer::tokenize($selector))) as $part) {
            if ($part === [] || Selector::pseudoElement($part)[1] !== '' || ! Selector::isValid($part)) {
                throw $invalid;
            }
            [$tokens, $unsupported] = Selector::forMatching($part);
            if ($tokens === null || $unsupported || ! DomSelector::supports($tokens)) {
                throw $invalid;
            }
            $queries[] = DomSelector::from($tokens);
        }
        $query = implode(', ', $queries);
        try {
            // Now, so that what the DOM refuses fails here and not while rendering.
            HTMLDocument::createEmpty()->querySelector($query);
        } catch (\DOMException) {
            throw $invalid;
        }

        return $query;
    }

    /** The first element in the document that any selector of the list matches. */
    public static function first(Matcher $matcher, string $query): ?Element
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

    /** @return iterable<Element> in document order */
    public static function all(Matcher $matcher, string $query): iterable
    {
        $selectors = Selector::split(Tokenizer::tokenize($query));

        return count($selectors) === 1 ? $matcher->find($selectors[0]) ?? [] : $matcher->findAny($selectors);
    }
}
