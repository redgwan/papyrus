<?php

declare(strict_types=1);

namespace Papyrus\Barcode;

/**
 * A code as a grid of modules, kept as one bit per module. Rectangles are made only while
 * painting, so that a document with many codes stays small in memory.
 */
final readonly class Symbol
{
    /** Columns and rows, quiet zone included */
    public int $columns;

    public int $rows;

    /** Modules of the code without its quiet zone, which the limits count */
    public int $cells;

    /** Modules along a row, without the quiet zone */
    private int $width;

    private string $bits;

    /**
     * @param  list<string>  $lines  one string of "0" and "1" per row of the code, all of one length
     * @param  bool  $square  The code keeps its shape: it is centred in the box and fitted to its smaller side
     * @param  float  $naturalWidth  CSS pixels, used when the CSS gives no width
     * @param  float  $naturalHeight  CSS pixels, used when the CSS gives no height
     * @param  string  $label  The value as printed under a linear code; empty for QR
     */
    public function __construct(
        array $lines,
        public int $quietLeft,
        int $quietRight,
        private int $quietY,
        public bool $square,
        public float $naturalWidth,
        public float $naturalHeight,
        public string $label = '',
    ) {
        $this->width = strlen($lines[0]);
        $this->columns = $quietLeft + $this->width + $quietRight;
        $this->rows = count($lines) + 2 * $quietY;
        $this->cells = $this->width * count($lines);
        $packed = '';
        foreach (str_split(implode('', $lines), 8) as $byte) {
            $packed .= chr((int) bindec(str_pad($byte, 8, '0')));
        }
        $this->bits = $packed;
    }

    /**
     * Dark runs, merged along each row and then down the rows where a run has the same
     * start and width, so that a run is one rectangle and not one per module.
     *
     * @return list<array{int, int, int, int}> x, y, width and height in modules, quiet zone included
     */
    public function runs(): array
    {
        $flat = '';
        for ($i = 0, $n = strlen($this->bits); $i < $n; $i++) {
            $flat .= sprintf('%08b', ord($this->bits[$i]));
        }
        $runs = $open = [];
        foreach (str_split(substr($flat, 0, $this->cells), max(1, $this->width)) as $y => $line) {
            $next = [];
            preg_match_all('/1+/', $line, $matches, PREG_OFFSET_CAPTURE);
            foreach ($matches[0] as [$run, $start]) {
                $key = $start.':'.strlen($run);
                if (isset($open[$key])) {
                    $index = $open[$key];
                    $runs[$index][3]++;
                } else {
                    $index = count($runs);
                    $runs[] = [$start + $this->quietLeft, $y + $this->quietY, strlen($run), 1];
                }
                $next[$key] = $index;
            }
            $open = $next;
        }

        /** @var list<array{int, int, int, int}> $runs */
        return $runs;
    }
}
