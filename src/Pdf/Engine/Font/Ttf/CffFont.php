<?php

declare(strict_types=1);

namespace Papyrus\Pdf\Engine\Font\Ttf;

/**
 * The structure of a `CFF ` table that subsetting needs. Everything is checked against the table
 * and against limits when it is read, so the same reading also guards against hostile fonts.
 *
 * DICT entries map an operator to its operands as the font wrote them, to be copied unchanged,
 * and their integer values.
 *
 * @internal
 *
 * @phpstan-type Dict array<int, array{string, list<int>}>
 */
final class CffFont
{
    public const CHARSET = 15;
    public const ENCODING = 16;
    public const CHARSTRINGS = 17;
    public const PRIVATE_DICT = 18;
    public const SUBRS = 19;
    public const CHARSTRING_TYPE = 1206;
    public const ROS = 1230;
    public const FD_ARRAY = 1236;
    public const FD_SELECT = 1237;
    public const SYNTHETIC_BASE = 1220;

    private const MAX_DICT_BYTES = 65_536;

    /** All the dictionaries of fonts and private data together, which are parsed into arrays */
    private const MAX_ALL_DICT_BYTES = 262_144;

    private const MAX_FONT_DICTS = 256;

    private const MAX_LOCAL_SUBRS = 200_000;

    /** The longest charstring the specification allows */
    private const MAX_CHARSTRING = 65_535;

    public bool $cidKeyed = false;

    public CffIndex $strings;

    public CffIndex $globalSubrs;

    public CffIndex $charStrings;

    public string $name = '';

    /** @var Dict */
    public array $top = [];

    /** @var list<Dict> Font dictionaries without their Private entry; one, empty, for a name-keyed font */
    public array $fontDicts = [];

    /** @var list<Dict> Private dictionaries without their Subrs entry, one for each font dictionary */
    public array $privateDicts = [];

    /** @var list<CffIndex|null> Local subroutines of each font dictionary */
    public array $localSubrs = [];

    /** @var string One byte for each glyph, its font dictionary; empty for a name-keyed font */
    private string $fdSelect = '';

    private readonly int $end;

    private int $dictBytes = 0;

    private function __construct(private readonly string $bytes, private readonly int $start, int $length)
    {
        $this->end = $start + $length;
    }

    /**
     * Reads the table of $length bytes at $start, for a font that says it has $glyphs glyphs.
     *
     * @throws \RuntimeException
     */
    public static function read(string $bytes, int $start, int $length, int $glyphs): self
    {
        self::require($start >= 0 && $length >= 4 && $start + $length <= strlen($bytes), 'CFF table out of bounds');
        $cff = new self($bytes, $start, $length);
        $cff->parse($glyphs);

        return $cff;
    }

    /** The font dictionary that a glyph belongs to. */
    public function fontDictOf(int $gid): int
    {
        return $this->fdSelect === '' ? 0 : ord($this->fdSelect[$gid]);
    }

    private function parse(int $glyphs): void
    {
        self::require(ord($this->bytes[$this->start]) === 1, 'unsupported CFF version');
        $names = $this->index($this->start + ord($this->bytes[$this->start + 2]));
        self::require($names->count === 1 && $names->size() <= self::MAX_DICT_BYTES, 'CFF must hold one font');
        $this->name = $names->item(0);
        $tops = $this->index($names->end);
        self::require($tops->count === 1 && $tops->size() <= self::MAX_DICT_BYTES, 'CFF dictionaries too large');
        $this->top = $this->dict($tops->item(0));
        $this->strings = $this->index($tops->end);
        self::require($this->strings->size() <= 2_000_000, 'CFF strings too large');
        $this->globalSubrs = $this->index($this->strings->end);
        self::shortItems($this->globalSubrs, 'subroutine');
        self::require(!isset($this->top[self::SYNTHETIC_BASE]), 'synthetic CFF fonts are not supported');
        self::require(($this->top[self::CHARSTRING_TYPE][1][0] ?? 2) === 2, 'unsupported CFF charstring type');

        $this->charStrings = $this->index($this->start + $this->operand($this->top, self::CHARSTRINGS));
        self::require($this->charStrings->count === $glyphs, 'CFF glyph count differs from the font\'s');
        self::shortItems($this->charStrings, 'glyph');

        $this->cidKeyed = isset($this->top[self::ROS]);
        if (!$this->cidKeyed) {
            $this->fontDicts = [[]];
            $this->privateDict($this->top[self::PRIVATE_DICT][1] ?? [0, 0]);

            return;
        }
        $this->charset($glyphs);
        $fonts = $this->index($this->start + $this->operand($this->top, self::FD_ARRAY));
        self::require($fonts->count > 0 && $fonts->count <= self::MAX_FONT_DICTS, 'bad CFF font dictionaries');
        for ($i = 0; $i < $fonts->count; $i++) {
            self::require(($this->dictBytes += $fonts->length($i)) <= self::MAX_ALL_DICT_BYTES, 'CFF dictionaries too large');
            $dict = $this->dict($fonts->item($i));
            $private = $dict[self::PRIVATE_DICT][1] ?? [0, 0];
            unset($dict[self::PRIVATE_DICT]);
            $this->fontDicts[] = $dict;
            $this->privateDict($private);
        }
        $this->readFdSelect($glyphs, $fonts->count);
    }

    /** @param list<int> $location Size and offset */
    private function privateDict(array $location): void
    {
        self::require(count($location) === 2, 'bad CFF private dictionary');
        [$size, $offset] = $location;
        $position = $this->start + $offset;
        self::require($size >= 0 && $offset >= 0 && $position + $size <= $this->end, 'CFF private dictionary out of bounds');
        self::require(($this->dictBytes += $size) <= self::MAX_ALL_DICT_BYTES, 'CFF dictionaries too large');
        $dict = $this->dict(substr($this->bytes, $position, $size));
        $subrs = null;
        if (isset($dict[self::SUBRS])) {
            $subrs = $this->index($position + $this->operand($dict, self::SUBRS));
            $total = $subrs->count;
            $size = $subrs->size();
            foreach ($this->localSubrs as $other) {
                $total += $other->count ?? 0;
                $size += $other?->size() ?? 0;
            }
            // Dictionaries that share subroutines would have each of them copied.
            self::require($total <= self::MAX_LOCAL_SUBRS && $size <= $this->end - $this->start, 'CFF subroutines too large');
            self::shortItems($subrs, 'subroutine');
            unset($dict[self::SUBRS]);
        }
        $this->privateDicts[] = $dict;
        $this->localSubrs[] = $subrs;
    }

    /** A charstring, and each subroutine it calls, is copied as a string of its own to be read. */
    private static function shortItems(CffIndex $index, string $what): void
    {
        for ($i = 0; $i < $index->count; $i++) {
            self::require($index->length($i) <= self::MAX_CHARSTRING, "CFF $what too long");
        }
    }

    /** Only that the charset lies within the table; TtfFile reads it into CIDs. */
    private function charset(int $glyphs): void
    {
        $position = $this->start + $this->operand($this->top, self::CHARSET);
        self::require($position > $this->start + 2 && $position < $this->end, 'CFF charset out of bounds');
        $format = ord($this->bytes[$position++]);
        if ($format === 0) {
            self::require($position + 2 * ($glyphs - 1) <= $this->end, 'CFF charset out of bounds');

            return;
        }
        self::require($format === 1 || $format === 2, 'unknown CFF charset format');
        for ($done = 1; $done < $glyphs; $position += 2 + $format) {
            self::require($position + 2 + $format <= $this->end, 'CFF charset out of bounds');
            $left = ord($this->bytes[$position + 2]);
            $done += 1 + ($format === 2 ? $left << 8 | ord($this->bytes[$position + 3]) : $left);
        }
    }

    private function readFdSelect(int $glyphs, int $dicts): void
    {
        $position = $this->start + $this->operand($this->top, self::FD_SELECT);
        self::require($position > $this->start && $position < $this->end, 'CFF FDSelect out of bounds');
        $format = ord($this->bytes[$position++]);
        if ($format === 0) {
            self::require($position + $glyphs <= $this->end, 'CFF FDSelect out of bounds');
            $this->fdSelect = substr($this->bytes, $position, $glyphs);
        } else {
            self::require($format === 3, 'unknown CFF FDSelect format');
            $ranges = $this->u16($position);
            self::require($ranges > 0 && $position + 2 + 3 * $ranges + 2 <= $this->end, 'CFF FDSelect out of bounds');
            $position += 2;
            self::require($this->u16($position) === 0, 'bad CFF FDSelect');
            $map = '';
            for ($i = 0; $i < $ranges; $i++, $position += 3) {
                $first = $this->u16($position);
                $next = $this->u16($position + 3);
                self::require($next > $first && $next <= $glyphs && $first === strlen($map), 'bad CFF FDSelect');
                $map .= str_repeat($this->bytes[$position + 2], $next - $first);
            }
            self::require(strlen($map) === $glyphs, 'bad CFF FDSelect');
            $this->fdSelect = $map;
        }
        foreach (count_chars($this->fdSelect, 1) as $fd => $unused) {
            self::require($fd < $dicts, 'CFF FDSelect out of range');
        }
    }

    private function u16(int $position): int
    {
        self::require($position >= 0 && $position + 2 <= $this->end, 'CFF table out of bounds');

        return ord($this->bytes[$position]) << 8 | ord($this->bytes[$position + 1]);
    }

    private function index(int $position): CffIndex
    {
        self::require($position >= $this->start, 'CFF index out of bounds');

        return new CffIndex($this->bytes, $position, $this->end);
    }

    /** @param Dict $dict */
    private function operand(array $dict, int $operator): int
    {
        self::require(isset($dict[$operator][1][0]) && $dict[$operator][1][0] >= 0, 'CFF dictionary is missing an offset');

        return $dict[$operator][1][0];
    }

    /** @return Dict */
    private function dict(string $data): array
    {
        $dict = [];
        $values = [];
        $from = 0;
        for ($i = 0, $length = strlen($data); $i < $length;) {
            $b = ord($data[$i]);
            if ($b <= 21) {
                $operands = substr($data, $from, $i - $from);
                $operator = $b;
                if ($b === 12) {
                    self::require(++$i < $length, 'truncated CFF dictionary');
                    $operator = 1200 + ord($data[$i]);
                }
                $dict[$operator] = [$operands, $values];
                $values = [];
                $from = ++$i;

                continue;
            }
            // The specification allows 48 operands.
            self::require(count($values) < 48, 'too many CFF operands');
            if ($b === 30) {
                // A real number ends at the first nibble 0xF; its value is never needed here.
                do {
                    self::require(++$i < $length, 'truncated CFF dictionary');
                    $byte = ord($data[$i]);
                } while (($byte >> 4) !== 15 && ($byte & 15) !== 15);
                $values[] = 0;
                $i++;

                continue;
            }
            $size = match (true) {
                $b === 28 => 3,
                $b === 29 => 5,
                $b >= 247 && $b <= 254 => 2,
                $b >= 32 && $b <= 246 => 1,
                default => 0,
            };
            self::require($size > 0 && $i + $size <= $length, 'bad CFF dictionary');
            $values[] = match (true) {
                $b === 28 => self::signed(ord($data[$i + 1]) << 8 | ord($data[$i + 2]), 16),
                $b === 29 => self::signed(ord($data[$i + 1]) << 24 | ord($data[$i + 2]) << 16 | ord($data[$i + 3]) << 8 | ord($data[$i + 4]), 32),
                $b <= 246 => $b - 139,
                $b <= 250 => ($b - 247) * 256 + ord($data[$i + 1]) + 108,
                default => -($b - 251) * 256 - ord($data[$i + 1]) - 108,
            };
            $i += $size;
        }

        return $dict;
    }

    private static function signed(int $value, int $bits): int
    {
        return $value >= 1 << ($bits - 1) ? $value - (1 << $bits) : $value;
    }

    private static function require(bool $condition, string $problem): void
    {
        if (!$condition) {
            throw new \RuntimeException('Unsupported or damaged font: '.$problem);
        }
    }
}
