<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Budget;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\Fragment;
use Papyrus\Paint\LostAnchors;

/**
 * Reads the pages in order: the page on which each id starts, and the strings and running
 * elements that margin boxes show. A box counts where its first fragment is, and repeated
 * table headers do not count.
 */
final class PageMarks
{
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

    public function __construct()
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
            foreach ($fragment->lines as $line) {
                foreach ($line->boxes as $area) {
                    if ($area->isFirst) {
                        $this->box($area->box);
                    }
                }
                foreach ($line->items as $item) {
                    if ($item->box->kind === BoxKind::Image) {
                        $this->box($item->box);
                    }
                }
                $this->hasContent = $this->hasContent || $line->items !== [];
            }
            foreach ([$fragment->children, $fragment->floats] as $fragments) {
                for ($i = count($fragments) - 1; $i >= 0; $i--) {
                    $stack[] = $fragments[$i];
                }
            }
        }
        if ($root->isLast) {
            $this->marks($root->box->notes->endMarks ?? []);
        }
    }

    public function pageOf(string $id): ?int
    {
        return $id === '' ? 1 : $this->ids[$id] ?? null;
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

    /** @param list<array{'string', string, string}|array{'running', string, Box}|array{'id', string, string}> $marks */
    private function marks(array $marks): void
    {
        foreach ($marks as [$kind, $name, $value]) {
            if ($kind === 'id') {
                $this->ids[$name] ??= $this->number;

                continue;
            }
            [$first, $top] = $this->page[$kind][$name] ?? [$value, null];
            $this->page[$kind][$name] = [$first, $this->hasContent ? $top : $value, $value];
        }
    }
}
