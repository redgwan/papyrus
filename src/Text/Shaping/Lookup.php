<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

/**
 * One lookup of a GSUB or GPOS table.
 *
 * @internal
 */
final class Lookup
{
    public const MARK_FILTERING_SET = 0x10;

    /** @var array<int, list<array{int, int}>> Subtables that start at a glyph, with its coverage index */
    public array $starts = [];

    /** @param list<int> $subtables File offsets */
    public function __construct(
        public readonly int $type,
        public readonly int $flags,
        public readonly int $markSet,
        public readonly array $subtables,
    ) {}
}
