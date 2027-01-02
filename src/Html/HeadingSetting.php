<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Papyrus\BookWord;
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
        $this->query = SelectorLookup::query($selector, 'numbered headings');
    }
}
