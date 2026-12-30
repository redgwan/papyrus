<?php

declare(strict_types=1);

namespace Papyrus;

use Papyrus\Html\SelectorLookup;
use Papyrus\Style\CounterFormat;

/**
 * A part of a book for PageNumbering: it begins on the page where the first element that
 * the selector matches lands.
 */
final readonly class NumberedPart
{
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
        $this->query = SelectorLookup::query($selector, 'a numbered part');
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
}
