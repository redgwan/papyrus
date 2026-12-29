<?php

declare(strict_types=1);

namespace Papyrus\Pdf;

use Papyrus\Budget;

/**
 * Takes one face out of a TrueType or OpenType collection (.ttc, .otc) as a font file of its
 * own, which FontGuard then checks as it checks any other. A collection is untrusted: every
 * offset is checked, and a face may not be larger than the file.
 *
 * @internal
 */
final class FontCollection
{
    private const MAX_FACES = 256;

    private const MAX_TABLES = 100;

    private const MAX_NAMES = 1000;

    /** Far more than finding a face by name takes, in a collection of many large faces */
    private const MAX_READS = 100_000;

    private int $reads = 0;

    public static function is(string $bytes): bool
    {
        return str_starts_with($bytes, 'ttcf');
    }

    /**
     * @param int|string               $face  Its number, counted from 0, or its PostScript name
     * @param (\Closure(int): void)|null $admit Is given the size of the face before it is built
     *
     * @throws \RuntimeException
     */
    public static function extract(string $bytes, int|string $face = 0, ?\Closure $admit = null): string
    {
        $read = static fn (int $offset, int $length): string => substr($bytes, $offset, $length);
        $collection = new self($read, strlen($bytes));

        return $collection->build($collection->directory($face), $admit);
    }

    /**
     * As extract(), reading only what the face needs, so that the file may be larger than memory.
     *
     * @param (\Closure(int): void)|null $admit
     *
     * @throws \RuntimeException
     */
    public static function extractFile(string $path, int|string $face = 0, ?\Closure $admit = null): string
    {
        return self::open($path, static fn (self $collection): string => $collection->build($collection->directory($face), $admit));
    }

    /**
     * How large the face is as a font of its own, from the table directory alone.
     *
     * @throws \RuntimeException
     */
    public static function sizeInFile(string $path, int|string $face = 0): int
    {
        return self::open($path, static fn (self $collection): int => self::size($collection->tables($collection->directory($face))));
    }

    /**
     * @template T
     *
     * @param  \Closure(self): T  $work
     * @return T
     */
    private static function open(string $path, \Closure $work): mixed
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('The font collection cannot be opened');
        }
        try {
            $read = static function (int $offset, int $length) use ($handle): string {
                fseek($handle, $offset);

                return $length > 0 ? (string) stream_get_contents($handle, $length) : '';
            };
            $status = fstat($handle);

            return $work(new self($read, $status === false ? 0 : $status['size']));
        } finally {
            fclose($handle);
        }
    }

    /** @param \Closure(int, int): string $read Bytes of the file from an offset */
    private function __construct(private readonly \Closure $read, private readonly int $size)
    {
    }

    /** Where the table directory of the face begins */
    private function directory(int|string $face): int
    {
        self::require($this->size >= 12 && self::is($this->bytes(0, 4)), 'not a font collection');
        $faces = $this->u32(8);
        self::require($faces >= 1 && $faces <= self::MAX_FACES, 'bad number of faces');
        if (is_int($face)) {
            self::require($face >= 0 && $face < $faces, "the collection has no face $face");

            return $this->u32(12 + 4 * $face);
        }
        for ($i = 0; $i < $faces; $i++) {
            Budget::check();
            $offset = $this->u32(12 + 4 * $i);
            if ($this->postScriptName($offset) === $face) {
                return $offset;
            }
        }
        // The name comes from a style sheet and goes into a message.
        $shown = mb_substr(preg_replace('/\p{C}+/u', ' ', mb_scrub($face, 'UTF-8')) ?? '', 0, 60, 'UTF-8');

        throw new \RuntimeException('Unsupported or damaged font: the collection has no face named "'.$shown.'"');
    }

    /** @return array<string, array{int, int}> Tag => offset in the file and length */
    private function tables(int $directory): array
    {
        $count = $this->u16($directory + 4);
        self::require($count > 0 && $count <= self::MAX_TABLES, 'bad table count');
        $tables = [];
        $total = 0;
        $records = $this->bytes($directory + 12, 16 * $count);
        self::require(strlen($records) === 16 * $count, 'table directory out of bounds');
        foreach (str_split($records, 16) as $record) {
            /** @var array{offset: int, length: int} $at */
            $at = unpack('Noffset/Nlength', $record, 8);
            self::require($at['offset'] + $at['length'] <= $this->size, 'table out of bounds');
            $tables[substr($record, 0, 4)] = [$at['offset'], $at['length']];
            $total += $at['length'];
        }
        // Tables that overlap would be copied many times over.
        self::require($total <= $this->size, 'tables overlap');

        return $tables;
    }

    /** @param array<array{int, int}> $tables */
    private static function size(array $tables): int
    {
        $size = 12 + 16 * count($tables);
        foreach ($tables as [, $length]) {
            $size += $length + (4 - $length % 4) % 4;
        }

        return $size;
    }

    /** @param (\Closure(int): void)|null $admit */
    private function build(int $directory, ?\Closure $admit): string
    {
        $tables = $this->tables($directory);
        if ($admit !== null) {
            $admit(self::size($tables));
        }
        $offset = 12 + 16 * count($tables);
        $records = '';
        foreach ($tables as $tag => [, $length]) {
            $records .= str_pad((string) $tag, 4).pack('NNN', 0, $offset, $length);
            $offset += $length + (4 - $length % 4) % 4;
        }
        $font = $this->bytes($directory, 4).pack('nnnn', count($tables), 0, 0, 0).$records;
        foreach ($tables as [$at, $length]) {
            $font .= $this->bytes($at, $length);
            $font .= str_repeat("\0", (4 - $length % 4) % 4);
        }

        return $font;
    }

    /** Name 6 of the face, as ASCII; empty if it has none. */
    private function postScriptName(int $directory): string
    {
        [$start, $length] = $this->tables($directory)['name'] ?? [0, 0];
        if ($length < 6) {
            return '';
        }
        $count = min($this->u16($start + 2), self::MAX_NAMES);
        $strings = $start + $this->u16($start + 4);
        for ($i = 0; $i < $count; $i++) {
            $record = $start + 6 + 12 * $i;
            self::require($record + 12 <= $this->size, 'name table out of bounds');
            if ($this->u16($record + 6) !== 6) {
                continue;
            }
            $text = $this->bytes($strings + $this->u16($record + 10), min($this->u16($record + 8), 256));

            // Windows and Unicode names are UTF-16BE; a PostScript name is ASCII.
            return $this->u16($record) === 1 ? $text : str_replace("\0", '', $text);
        }

        return '';
    }

    private function bytes(int $offset, int $length): string
    {
        self::require(++$this->reads <= self::MAX_READS, 'the collection takes too long to read');
        if ($this->reads % 1000 === 0) {
            Budget::check();
        }

        return ($this->read)($offset, $length);
    }

    private function u16(int $offset): int
    {
        self::require($offset >= 0 && $offset + 2 <= $this->size, 'offset out of bounds');
        $two = $this->bytes($offset, 2);
        self::require(strlen($two) === 2, 'file cannot be read');

        return ord($two[0]) << 8 | ord($two[1]);
    }

    private function u32(int $offset): int
    {
        return $this->u16($offset) << 16 | $this->u16($offset + 2);
    }

    private static function require(bool $condition, string $problem): void
    {
        if (!$condition) {
            throw new \RuntimeException('Unsupported or damaged font: '.$problem);
        }
    }
}
