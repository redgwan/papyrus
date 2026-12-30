<?php

declare(strict_types=1);

namespace Papyrus;

use Papyrus\Css\DomSelector;
use Papyrus\Css\Parser;
use Papyrus\Css\Selector;
use Papyrus\Css\Tokenizer;
use Papyrus\Style\CounterFormat;

/**
 * A part of a book for PageNumbering: it begins on the page where the first element that
 * the selector matches lands.
 */
final readonly class NumberedPart
{
    private const int MAX_SELECTOR = 4096;

    /** @internal The selector in the form that the DOM matches */
    public string $query;

    /**
     * @param  string  $selector  A CSS selector; only its first match in the document counts
     * @param  string  $format  A counter style such as "lower-roman" or "bengali", or "none" to print no number
     * @param  int|null  $start  The number of its first page; null counts on from the page before
     *
     * @throws PapyrusException for a selector or format that cannot be used
     */
    public function __construct(public string $selector, public string $format = 'decimal', public ?int $start = 1)
    {
        self::check($format);
        if ($start !== null && ($start < -2147483648 || $start > 2147483647)) {
            throw new PapyrusException("The page number $start is out of range.");
        }
        $this->query = self::query($selector);
    }

    /** @internal */
    public static function check(string $format): void
    {
        if ($format === 'none') {
            return;
        }
        try {
            CounterFormat::check($format);
        } catch (PapyrusException) {
            throw new PapyrusException('Unknown page number format "'.mb_strimwidth(mb_scrub($format, 'UTF-8'), 0, 40, '...', 'UTF-8')
                .'": use a list style such as decimal, lower-roman, bengali or bengali-consonants, or none.');
        }
    }

    private static function query(string $selector): string
    {
        $shown = mb_strimwidth(mb_scrub($selector, 'UTF-8'), 0, 80, '...', 'UTF-8');
        $invalid = new PapyrusException("The selector \"$shown\" of a numbered part is invalid or not supported.");
        if (strlen($selector) > self::MAX_SELECTOR) {
            throw new PapyrusException('The selector of a numbered part is longer than '.self::MAX_SELECTOR.' bytes.');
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
            \Dom\HTMLDocument::createEmpty()->querySelector($query);
        } catch (\DOMException) {
            throw $invalid;
        }

        return $query;
    }
}
