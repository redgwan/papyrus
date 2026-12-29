<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** Where a table stopped. Only TableLayout reads it; blocks pass it on. */
final readonly class TableBreakToken extends BreakToken
{
    /**
     * @param  int  $row  The row to go on with
     * @param  list<OpenCell>  $open  Cells that reach over the break
     * @param  bool  $isRowSplit  The row itself has begun, so all its cells are among the open ones
     * @param  float  $rowConsumed  Height of the row on earlier pages
     */
    public function __construct(
        public int $row,
        public array $open,
        public bool $isRowSplit,
        public float $rowConsumed,
        float $consumed,
        bool $forced,
    ) {
        parent::__construct($row, null, $consumed, $forced);
    }
}
