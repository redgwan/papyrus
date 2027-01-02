<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Layout\Box;
use Papyrus\Layout\PageNumberRef;
use Papyrus\Style\CounterFormat;

/** The page numbers that target-counter() shows. Each layout pass corrects those of the one before. */
final class PageNumbers
{
    /** Guessed for every number before the first pass */
    private const string GUESS = '00';

    /** @param list<array{Box, list<string|PageNumberRef>}> $boxes */
    public function __construct(private readonly array $boxes)
    {
        $this->fill(static fn (): string => self::GUESS);
    }

    /** @return bool Whether a number differs from what the pass was laid out with */
    public function update(PageMarks $marks): bool
    {
        return $this->fill(static function (PageNumberRef $ref) use ($marks): string {
            $page = $marks->pageOf($ref->id);

            return $page === null ? '' : CounterFormat::format($page, $ref->format !== '' ? $ref->format : $marks->formatOf($ref->id));
        });
    }

    /** @param \Closure(PageNumberRef): string $number */
    private function fill(\Closure $number): bool
    {
        $changed = false;
        foreach ($this->boxes as [$box, $parts]) {
            $text = '';
            foreach ($parts as $part) {
                $text .= is_string($part) ? $part : $number($part);
            }
            $changed = $changed || $text !== $box->text;
            $box->text = $text;
        }

        return $changed;
    }
}
