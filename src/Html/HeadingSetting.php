<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Papyrus\BookWord;
use Dom\HTMLDocument;
use Papyrus\Css\DomSelector;
use Papyrus\Css\Parser;
use Papyrus\Css\Selector;
use Papyrus\Css\Tokenizer;
use Papyrus\PapyrusException;
use Papyrus\Style\CounterFormat;
use Papyrus\Text\Languages;

/** One call of Document::numberHeadings(), checked when it is made. */
final readonly class HeadingSetting
{
    private const int MAX_TEXT = 4096;

    /** The selector in the form that the DOM matches */
    public string $query;

    /**
     * @param  BookWord|string  $word  or a pattern with "{n}" where the number stands
     *
     * @throws PapyrusException for a selector, word, format or language that cannot be used
     */
    public function __construct(
        public string $selector,
        public BookWord|string $word,
        public ?string $format,
        public ?string $language,
        public bool $inline,
    ) {
        if ($word instanceof BookWord) {
            if (! $word->takesNumber()) {
                throw new PapyrusException("The word \"$word->value\" takes no number, so it cannot number headings.");
            }
        } elseif (strlen($word) > self::MAX_TEXT || substr_count($word, '{n}') !== 1 || ! mb_check_encoding($word, 'UTF-8')) {
            throw new PapyrusException('A heading pattern is UTF-8 text with "{n}" once, such as "Lesson {n}".');
        }
        if ($format !== null) {
            CounterFormat::check($format);
        }
        if ($language !== null) {
            Languages::get($language);
        }
        $this->query = self::query($selector);
    }

    private static function query(string $selector): string
    {
        $shown = mb_strimwidth(mb_scrub($selector, 'UTF-8'), 0, 80, '...', 'UTF-8');
        $invalid = new PapyrusException("The selector \"$shown\" of numbered headings is invalid or not supported.");
        if (strlen($selector) > self::MAX_TEXT) {
            throw new PapyrusException('The selector of numbered headings is longer than '.self::MAX_TEXT.' bytes.');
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
}
