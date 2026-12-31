<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Layout\Footnote;
use Papyrus\Style\CounterFormat;
use Papyrus\Style\PageCounter;

/**
 * The numbers of footnotes that start again on each page. As for the page numbers of targets, each
 * layout pass corrects those of the one before; a call and its marker always say the same.
 */
final class FootnoteNumbers
{
    /** @var array<int, int> by the index of the note */
    private array $numbers = [];

    private int $last = 0;

    /** @param list<Footnote> $notes */
    public function __construct(private readonly array $notes, private readonly PageStyles $styles)
    {
        $this->update();
    }

    /** @param int $number Of the next page, counting from 1 */
    public function read(PageContent $page, int $number): void
    {
        $this->last = $this->styles->page($number)->footnotesFrom ?? $this->last;
        foreach ($page->called as $note) {
            $this->numbers[$note->index] = $this->last = PageCounter::add($this->last, 1);
        }
    }

    /** @return bool Whether a number differs from what the pass was laid out with */
    public function update(): bool
    {
        $changed = false;
        foreach ($this->notes as $note) {
            foreach ($note->numbers as [$box, $parts]) {
                $text = '';
                foreach ($parts as $part) {
                    $text .= is_string($part) ? $part : CounterFormat::format($this->numbers[$note->index] ?? 1, $part->format);
                }
                $changed = $changed || $text !== $box->text;
                $box->text = $text;
            }
        }
        $this->last = 0;

        return $changed;
    }
}
