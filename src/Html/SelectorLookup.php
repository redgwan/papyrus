<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Dom\Element;
use Dom\HTMLDocument;
use Papyrus\Css\DomSelector;
use Papyrus\Css\Parser;
use Papyrus\Css\Selector;
use Papyrus\Css\Tokenizer;
use Papyrus\PapyrusException;

/**
 * Finds the elements that a selector given in PHP matches. The one place where such a selector
 * meets the DOM, so that a guarded matcher can take its place.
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

    public static function first(HTMLDocument $document, string $query): ?Element
    {
        return $document->querySelector($query);
    }

    /** @return iterable<Element> in document order */
    public static function all(HTMLDocument $document, string $query): iterable
    {
        return $document->querySelectorAll($query);
    }
}
