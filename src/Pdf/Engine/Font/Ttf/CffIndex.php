<?php

declare(strict_types=1);

namespace Papyrus\Pdf\Engine\Font\Ttf;

/**
 * An INDEX of a CFF table: its items are read where they lie in the file, so that the tens of
 * thousands of glyphs of a CJK font are not copied. All offsets are checked when it is made.
 *
 * @internal
 */
final class CffIndex
{
    /** @var list<int> One more than there are items, from 1 */
    private array $offsets = [];

    public readonly int $count;

    /** Where the byte after the index is */
    public readonly int $end;

    /** The byte before the first item's */
    private int $base = 0;

    public function __construct(private readonly string $bytes, private readonly int $position, int $limit)
    {
        self::require($position >= 0 && $position + 2 <= $limit, 'CFF index out of bounds');
        $this->count = ord($bytes[$position]) << 8 | ord($bytes[$position + 1]);
        if ($this->count === 0) {
            $this->end = $position + 2;

            return;
        }
        self::require($position + 3 <= $limit, 'CFF index out of bounds');
        $width = ord($bytes[$position + 2]);
        self::require($width >= 1 && $width <= 4, 'bad CFF index');
        $length = ($this->count + 1) * $width;
        self::require($position + 3 + $length <= $limit, 'CFF index out of bounds');
        $this->base = $position + 2 + $length;
        $previous = 1;
        $data = substr($bytes, $position + 3, $length);
        for ($i = 0; $i <= $this->count; $i++) {
            $offset = 0;
            for ($k = 0; $k < $width; $k++) {
                $offset = $offset << 8 | ord($data[$i * $width + $k]);
            }
            self::require($offset >= $previous && ($i > 0 || $offset === 1) && $this->base + $offset <= $limit, 'CFF index offsets out of order');
            $this->offsets[] = $previous = $offset;
        }
        $this->end = $this->base + $previous;
    }

    public function length(int $i): int
    {
        return $this->offsets[$i + 1] - $this->offsets[$i];
    }

    public function item(int $i): string
    {
        return substr($this->bytes, $this->base + $this->offsets[$i], $this->length($i));
    }

    /** The whole index as the font has it */
    public function raw(): string
    {
        return substr($this->bytes, $this->position, $this->end - $this->position);
    }

    /** The bytes of all items together */
    public function size(): int
    {
        return $this->count === 0 ? 0 : $this->offsets[$this->count] - 1;
    }

    private static function require(bool $condition, string $problem): void
    {
        if (!$condition) {
            throw new \RuntimeException('Unsupported or damaged font: '.$problem);
        }
    }
}
