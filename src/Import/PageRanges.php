<?php

declare(strict_types=1);

namespace Papyrus\Import;

use Papyrus\PapyrusException;

/**
 * Page numbers written as "1-3,5,8-". A list of integers means the same as its numbers.
 *
 * @internal
 */
final readonly class PageRanges
{
    /** @param list<array{int, int|null}> $ranges */
    private function __construct(private array $ranges)
    {
    }

    /** @param string|array<mixed> $pages */
    public static function parse(string|array $pages): self
    {
        $parts = is_array($pages) ? $pages : explode(',', $pages);
        if ($parts === [] || count($parts) > 1000) {
            throw new PapyrusException('A page selection needs between 1 and 1000 parts.');
        }
        $ranges = [];
        foreach ($parts as $part) {
            $text = is_int($part) ? (string) $part : (is_string($part) ? trim($part) : '');
            if (preg_match('/^([1-9]\d{0,6})(?:\s*(-)\s*([1-9]\d{0,6})?)?$/D', $text, $m) !== 1) {
                throw new PapyrusException('A page selection is written as numbers and ranges from 1, such as "1-3,5,8-".');
            }
            $from = (int) $m[1];
            $to = ! isset($m[2]) ? $from : (isset($m[3]) ? (int) $m[3] : null);
            if ($to !== null && $to < $from) {
                throw new PapyrusException("The page range \"$text\" runs backwards.");
            }
            $ranges[] = [$from, $to];
        }

        return new self($ranges);
    }

    public function has(int $page): bool
    {
        return array_any($this->ranges, static fn (array $r): bool => $page >= $r[0] && ($r[1] === null || $page <= $r[1]));
    }

    /**
     * The pages in the order written, for a file of $count pages.
     *
     * @return list<int>
     */
    public function of(int $count, int $limit): array
    {
        $pages = [];
        foreach ($this->ranges as [$from, $to]) {
            $to ??= max($from, $count);
            if ($to > $count) {
                throw new PapyrusException("The page selection asks for page $to of a PDF that has $count.");
            }
            if (count($pages) + $to - $from + 1 > $limit) {
                throw new PapyrusException('The page selection is longer than Limits::$maxPages.');
            }
            array_push($pages, ...range($from, $to));
        }

        return $pages;
    }
}
