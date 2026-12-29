<?php

declare(strict_types=1);

namespace Papyrus\Import;

use Papyrus\Budget;
use Papyrus\PapyrusException;

/**
 * A string built from pieces. Appending to one long string copies it into a larger block
 * each time, which can pass memory_limit between two checks; here the pieces are kept in
 * blocks and joined once, after asking whether that fits.
 *
 * @internal
 */
final class Buffer
{
    private const int BLOCK = 65536;

    /** @var list<string> */
    private array $blocks = [];

    private string $tail = '';

    private int $size = 0;

    public function __construct(private readonly int $limit = PHP_INT_MAX, private readonly string $tooLarge = '')
    {
    }

    public function add(string $piece): void
    {
        $length = strlen($piece);
        $this->size += $length;
        if ($this->size > $this->limit) {
            throw new PapyrusException($this->tooLarge);
        }
        if ($length >= self::BLOCK) {
            Budget::need(2 * $length);
        }
        $this->tail .= $piece;
        if (strlen($this->tail) >= self::BLOCK) {
            Budget::check();
            $this->blocks[] = $this->tail;
            $this->tail = '';
        }
    }

    public function size(): int
    {
        return $this->size;
    }

    /** The whole string. The buffer is empty afterwards. */
    public function take(): string
    {
        $this->blocks[] = $this->tail;
        $this->tail = '';
        if (count($this->blocks) > 1) {
            Budget::need($this->size);
        }
        $whole = implode('', $this->blocks);
        $this->blocks = [];
        $this->size = 0;

        return $whole;
    }
}
