<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Budget;
use Papyrus\Layout\AtomicItem;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\Fragment;
use Papyrus\Paint\LostAnchors;
use Papyrus\Style\CounterFormat;
use Papyrus\Style\PageCounter;

/**
 * Reads the pages in order: the page on which each id starts, and the strings and running
 * elements that margin boxes show, and the number each page shows. A box counts where its
 * first fragment is, and repeated table headers do not count.
 */
final class PageMarks
{
    /** Different texts of one format that are each measured */
    private const int MAX_MEASURED = 1000;

    /** @var array<string, int> */
    private array $ids = [];

    /** @var array<string, array<string, string|Box>> by kind and name: the values before this page */
    private array $before = ['string' => [], 'running' => []];

    /** @var array<string, array<string, array{string|Box, string|Box|null, string|Box}>> first, at the top, and last on this page */
    private array $page = ['string' => [], 'running' => []];

    /** @var \WeakMap<Box, true> */
    private \WeakMap $seen;

    private readonly LostAnchors $anchors;

    /** Whether a line with something on it has been passed on this page */
    private bool $hasContent = false;

    private int $number = 0;

    /** @var array<int, int> the number each page read so far shows */
    private array $shown = [];

    /** @var array<int, string> the format of the number on each page read so far */
    private array $formats = [];

    /** @var list<array{int, array{int|null, int|null, int|null, string|null}}> the page counter changes on this page */
    private array $changes = [];

    /** @param string|null $format With Document::pageNumbering(), the format of the first pages */
    public function __construct(private readonly ?PageStyles $styles = null, private ?string $format = null)
    {
        $this->seen = new \WeakMap;
        $this->anchors = new LostAnchors;
    }

    /** @param Fragment $root The next page */
    public function read(Fragment $root, int $number): void
    {
        foreach ($this->page as $kind => $names) {
            foreach ($names as $name => [, , $last]) {
                $this->before[$kind][$name] = $last;
            }
        }
        $this->page = ['string' => [], 'running' => []];
        $this->hasContent = false;
        $this->number = $number;

        $stack = [$root];
        while (($fragment = array_pop($stack)) !== null) {
            Budget::check();
            if ($fragment->repeated) {
                continue;
            }
            if ($fragment->isFirst) {
                $this->box($fragment->box);
            }
            foreach ($this->anchors->of($fragment) as $box) {
                $this->box($box);
            }
            $inside = [];
            foreach ($fragment->lines as $line) {
                foreach ($line->boxes as $area) {
                    if ($area->isFirst) {
                        $this->box($area->box);
                    }
                }
                foreach ($line->items as $item) {
                    if ($item->box->kind === BoxKind::Image) {
                        $this->box($item->box);
                    } elseif ($item instanceof AtomicItem) {
                        $inside[] = $item->fragment;
                    }
                }
                $this->hasContent = $this->hasContent || $line->items !== [];
            }
            foreach ([$fragment->children, $fragment->floats, $inside] as $fragments) {
                for ($i = count($fragments) - 1; $i >= 0; $i--) {
                    $stack[] = $fragments[$i];
                }
            }
        }
        if ($root->isLast) {
            $this->marks($root->box->notes->endMarks ?? []);
        }
        $this->shown[$number] = $this->count($number);
    }

    /** What counter(page) shows on the page last read. */
    public function number(): int
    {
        return $this->shown[$this->number] ?? $this->number;
    }

    /** The number shown on some page read that takes the most room. */
    public function widest(): int
    {
        $widest = 0;
        foreach ($this->shown as $number) {
            $widest = strlen((string) $number) > strlen((string) $widest) ? $number : $widest;
        }

        return $widest;
    }

    /** The format of the part that the page last read is in; empty when the caller chose none. */
    public function format(): string
    {
        return $this->formats[$this->number] ?? '';
    }

    /** The format of the page where the element with an id starts. */
    public function formatOf(string $id): string
    {
        return $this->formats[$id === '' ? 1 : $this->ids[$id] ?? 0] ?? '';
    }

    /**
     * Texts to measure headers with: what the pages read show, in the format of each. Which of
     * two is wider depends on the font, so each is measured. Where a format has too many, each
     * of its characters is repeated to the longest length instead, which no number is wider than.
     *
     * @return list<string>
     */
    public function widestTexts(): array
    {
        $texts = $characters = $longest = [];
        foreach ($this->formats as $page => $format) {
            $text = CounterFormat::format($this->shown[$page], $format);
            if (count($texts[$format] ??= []) <= self::MAX_MEASURED) {
                $texts[$format][$text] = true;
            }
            foreach (mb_str_split($text, 1, 'UTF-8') as $character) {
                $characters[$format][$character] = true;
            }
            $longest[$format] = max($longest[$format] ?? 0, mb_strlen($text, 'UTF-8'));
        }
        $result = [];
        foreach ($texts as $format => $seen) {
            if (count($seen) > self::MAX_MEASURED) {
                $seen = [];
                foreach (array_keys($characters[$format]) as $character) {
                    $seen[str_repeat((string) $character, $longest[$format])] = true;
                }
            }
            foreach (array_keys($seen) as $text) {
                // A key of digits comes back as a number.
                $result[] = (string) $text;
            }
        }

        return $result;
    }

    /** The number of the page before, and then what the @page rules and the elements of this page do. */
    private function count(int $number): int
    {
        $style = $this->styles?->page($number);
        $value = $style->counterSet ?? PageCounter::add($this->shown[$number - 1] ?? 0, $style->counterStep ?? 1);
        // In document order, wherever on the page the boxes ended up.
        usort($this->changes, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        foreach ($this->changes as [, [$reset, $increment, $set, $format]]) {
            $value = $set ?? PageCounter::add($reset ?? $value, $increment ?? 0);
            $this->format = $format ?? $this->format;
        }
        $this->changes = [];
        if ($this->format !== null) {
            $this->formats[$number] = $this->format;
        }

        return $value;
    }

    /** The number shown on the page where the element with an id starts. */
    public function pageOf(string $id): ?int
    {
        $page = $id === '' ? 1 : $this->ids[$id] ?? null;

        return $page === null ? null : $this->shown[$page] ?? $page;
    }

    /**
     * string() and element() on the page last read (CSS Generated Content for Paged Media).
     *
     * @param  string  $kind  string or running
     * @param  string  $keyword  first, start, last or first-except
     * @return string|Box|null null before the first assignment
     */
    public function value(string $kind, string $name, string $keyword): string|Box|null
    {
        $carried = $this->before[$kind][$name] ?? null;
        $here = $this->page[$kind][$name] ?? null;
        if ($here === null) {
            return $carried;
        }
        [$first, $top, $last] = $here;

        return match ($keyword) {
            'last' => $last,
            'start' => $top ?? $carried,
            'first-except' => null,
            default => $first,
        };
    }

    private function box(Box $box): void
    {
        $marks = $box->notes->marks ?? [];
        if (($box->id === null && $marks === []) || isset($this->seen[$box])) {
            return;
        }
        $this->seen[$box] = true;
        if ($box->id !== null) {
            $this->ids[$box->id] ??= $this->number;
        }
        $this->marks($marks);
    }

    /** @param list<array{'string', string, string}|array{'running', string, Box}|array{'id', string, string}|array{'page', int, array{int|null, int|null, int|null, string|null}}> $marks */
    private function marks(array $marks): void
    {
        foreach ($marks as $mark) {
            if ($mark[0] === 'page') {
                $this->changes[] = [$mark[1], $mark[2]];

                continue;
            }
            [$kind, $name, $value] = $mark;
            if ($kind === 'id') {
                $this->ids[$name] ??= $this->number;

                continue;
            }
            [$first, $top] = $this->page[$kind][$name] ?? [$value, null];
            $this->page[$kind][$name] = [$first, $this->hasContent ? $top : $value, $value];
        }
    }
}
