<?php

declare(strict_types=1);

namespace Papyrus;

/**
 * How Document::pageNumbering() numbers the pages of a book, without CSS. A part's format is
 * used wherever the CSS names none: counter(page), {page} and target-counter(…, page).
 */
final readonly class PageNumbering
{
    private const int MAX_PARTS = 100;

    /**
     * @internal Use the named constructors
     *
     * @param  string  $format  Of the pages before the first part
     * @param  list<NumberedPart>  $parts
     */
    private function __construct(public string $format, public array $parts)
    {
        NumberedPart::check($format);
        if (count($parts) > self::MAX_PARTS) {
            throw new PapyrusException('Page numbering takes at most '.self::MAX_PARTS.' parts.');
        }
    }

    /** Straight through: 1, 2, 3, 4, 5, 6. */
    public static function continuous(string $format = 'decimal'): self
    {
        return new self($format, []);
    }

    /**
     * Chapter one starts again at 1: 1, 2, 3, 1, 2, 3.
     *
     * @param  string  $before  The format of the pages in front of it
     */
    public static function fromChapterOne(string $chapter, string $format = 'decimal', string $before = 'decimal'): self
    {
        return new self($before, [new NumberedPart($chapter, $format)]);
    }

    /** No number on the cover, title page and contents; chapter one starts at 1: -, -, -, 1, 2, 3. */
    public static function chaptersOnly(string $chapter, string $format = 'decimal'): self
    {
        return self::fromChapterOne($chapter, $format, before: 'none');
    }

    /**
     * The cover, the front pages and the chapters each start at 1: 1, 1, 2, 1, 2, 3.
     *
     * @param  string  $front  The first front page, such as the title page; what precedes it is the cover
     * @param  string  $frontFormat  Of the front pages and the cover
     */
    public static function frontAndChapters(string $front, string $chapter, string $frontFormat = 'decimal', string $format = 'decimal'): self
    {
        return new self($frontFormat, [new NumberedPart($front, $frontFormat), new NumberedPart($chapter, $format)]);
    }

    /** Any parts. The pages before the first are numbered from 1 in decimal digits. */
    public static function parts(NumberedPart ...$parts): self
    {
        return new self('decimal', array_values($parts));
    }
}
