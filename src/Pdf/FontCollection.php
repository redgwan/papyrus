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

    public static function is(string $bytes): bool
    {
        return str_starts_with($bytes, 'ttcf');
    }

    /**
     * @param int|string $face Its number, counted from 0, or its PostScript name
     *
     * @throws \RuntimeException
     */
    public static function extract(string $bytes, int|string $face = 0): string
    {
        self::require(self::is($bytes), 'not a font collection');
        $faces = self::u32($bytes, 8);
        self::require($faces >= 1 && $faces <= self::MAX_FACES, 'bad number of faces');
        if (is_int($face)) {
            self::require($face >= 0 && $face < $faces, "the collection has no face $face");

            return self::build($bytes, self::u32($bytes, 12 + 4 * $face));
        }
        for ($i = 0; $i < $faces; $i++) {
            Budget::check();
            $offset = self::u32($bytes, 12 + 4 * $i);
            if (self::postScriptName($bytes, $offset) === $face) {
                return self::build($bytes, $offset);
            }
        }

        throw new \RuntimeException('Unsupported or damaged font: the collection has no face named "'.mb_substr(mb_scrub($face, 'UTF-8'), 0, 60, 'UTF-8').'"');
    }

    /** @return array<string, array{int, int}> Tag => offset in the file and length */
    private static function tables(string $bytes, int $directory): array
    {
        $count = self::u16($bytes, $directory + 4);
        self::require($count > 0 && $count <= self::MAX_TABLES, 'bad table count');
        $tables = [];
        $total = 0;
        for ($i = 0; $i < $count; $i++) {
            $record = $directory + 12 + 16 * $i;
            $offset = self::u32($bytes, $record + 8);
            $length = self::u32($bytes, $record + 12);
            self::require($offset + $length <= strlen($bytes), 'table out of bounds');
            $tables[substr($bytes, $record, 4)] = [$offset, $length];
            $total += $length;
        }
        // Tables that overlap would be copied many times over.
        self::require($total <= strlen($bytes), 'tables overlap');

        return $tables;
    }

    private static function build(string $bytes, int $directory): string
    {
        $tables = self::tables($bytes, $directory);
        $header = substr($bytes, $directory, 4).pack('nnnn', count($tables), 0, 0, 0);
        $offset = 12 + 16 * count($tables);
        $records = '';
        foreach ($tables as $tag => [, $length]) {
            $records .= str_pad((string) $tag, 4).pack('NNN', 0, $offset, $length);
            $offset += $length + (4 - $length % 4) % 4;
        }
        $font = $header.$records;
        foreach ($tables as [$at, $length]) {
            $font .= substr($bytes, $at, $length).str_repeat("\0", (4 - $length % 4) % 4);
        }

        return $font;
    }

    /** Name 6 of the face, as ASCII; empty if it has none. */
    private static function postScriptName(string $bytes, int $directory): string
    {
        [$start, $length] = self::tables($bytes, $directory)['name'] ?? [0, 0];
        if ($length < 6) {
            return '';
        }
        $count = min(self::u16($bytes, $start + 2), self::MAX_NAMES);
        $strings = $start + self::u16($bytes, $start + 4);
        for ($i = 0; $i < $count; $i++) {
            $record = $start + 6 + 12 * $i;
            self::require($record + 12 <= strlen($bytes), 'name table out of bounds');
            if (self::u16($bytes, $record + 6) !== 6) {
                continue;
            }
            $text = substr($bytes, $strings + self::u16($bytes, $record + 10), min(self::u16($bytes, $record + 8), 256));

            // Windows and Unicode names are UTF-16BE; a PostScript name is ASCII.
            return self::u16($bytes, $record) === 1 ? $text : str_replace("\0", '', $text);
        }

        return '';
    }

    private static function u16(string $bytes, int $offset): int
    {
        self::require($offset >= 0 && $offset + 2 <= strlen($bytes), 'offset out of bounds');

        return ord($bytes[$offset]) << 8 | ord($bytes[$offset + 1]);
    }

    private static function u32(string $bytes, int $offset): int
    {
        return self::u16($bytes, $offset) << 16 | self::u16($bytes, $offset + 2);
    }

    private static function require(bool $condition, string $problem): void
    {
        if (!$condition) {
            throw new \RuntimeException('Unsupported or damaged font: '.$problem);
        }
    }
}
