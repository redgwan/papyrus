<?php

declare(strict_types=1);

namespace Papyrus\Pdf\Engine\Font\Ttf;

use Papyrus\Budget;

/**
 * Makes a `CFF ` table that holds only the glyphs a document uses, and only the subroutines
 * those glyphs call (Adobe Technical Notes #5176 and #5177).
 *
 * The result is always CID-keyed, with a charset that gives each kept glyph the CID it is
 * already written under, so content streams, /W and ToUnicode need not change. Unused
 * subroutines stay in their INDEX as empty entries, so that the numbering of the others,
 * and with it the charstrings, can be copied as they are. Empty entries repeat an offset,
 * which compresses to almost nothing, unlike the rising offsets of placeholders.
 *
 * @internal
 */
final class CffSubsetter
{
    /** Charstring tokens looked at before every subroutine is kept instead */
    private const MAX_STEPS = 30_000_000;

    private const MAX_DEPTH = 10;

    /** How much memory putting a table into the PDF takes, in tables */
    private const COPIES = 4;

    /** Predefined strings; SIDs below this need no entry */
    private const STANDARD_STRINGS = 391;

    /** Top DICT operators whose operands are strings */
    private const STRING_OPERATORS = [0 => 1, 1 => 1, 2 => 1, 3 => 1, 4 => 1, 1200 => 1, 1221 => 1, 1222 => 1, 1238 => 1];

    /** Tokens between two looks at the time and memory */
    private const CHECK_STEPS = 100_000;

    private int $steps = 0;

    private int $nextCheck = self::CHECK_STEPS;

    /** @var array<int, true> Subroutines being walked, local ones as negative numbers */
    private array $calls = [];

    /** @var array<int, true> Global subroutines in use */
    private array $global = [];

    /** @var array<int, array<int, true>> Local subroutines in use, by font dictionary */
    private array $local = [];

    /** @var list<int|float|null> Stack of the charstring being walked */
    private array $stack = [];

    private int $stems = 0;

    /**
     * @param  list<int>  $glyphIds  Glyphs to keep besides .notdef
     * @return string|null The table, or null if the font must be embedded whole
     */
    public function subset(TtfFile $font, array $glyphIds): ?string
    {
        $info = $font->tableInfo('CFF ') ?? throw new \LogicException('Not a CFF-based font.');
        $cff = CffFont::read($font->bytes(), $info['offset'], $info['length'], $font->numGlyphs());

        // CID => glyph, .notdef first; a CID the font gives twice reads as the first glyph.
        $glyphs = [0 => 0];
        foreach ($glyphIds as $gid) {
            $cid = $font->cidForGlyph($gid);
            if ($gid > 0 && $gid < $font->numGlyphs() && $cid > 0 && $cid <= 0xFFFF) {
                $glyphs[$cid] ??= $gid;
            }
        }
        ksort($glyphs);

        $keepAll = false;
        foreach ($glyphs as $gid) {
            Budget::check();
            $fd = $cff->fontDictOf($gid);
            $this->stack = [];
            $this->stems = 0;
            $this->calls = [];
            $result = $this->walk($cff, $fd, $cff->charStrings->item($gid), 0);
            // "seac" builds a glyph of two others, which a CID-keyed font cannot.
            if ($result === 'seac') {
                return null;
            }
            $keepAll = $keepAll || $result === null;
        }

        // The table is put together from copies, then compressed and written into the file.
        Budget::need(self::COPIES * $this->size($cff, $glyphs, $keepAll));

        return $this->write($cff, $glyphs, $keepAll);
    }

    /**
     * Roughly how long the new table will be.
     *
     * @param array<int, int> $glyphs
     */
    private function size(CffFont $cff, array $glyphs, bool $keepAll): int
    {
        $size = 65_536 + $cff->strings->size();
        foreach ($glyphs as $gid) {
            $size += $cff->charStrings->length($gid);
        }
        if ($keepAll) {
            $size += $cff->globalSubrs->size();
            foreach ($cff->localSubrs as $subrs) {
                $size += $subrs?->size() ?? 0;
            }

            return $size;
        }
        foreach (array_keys($this->global) as $number) {
            $size += $cff->globalSubrs->length($number);
        }
        foreach ($this->local as $fd => $numbers) {
            foreach (array_keys($numbers) as $number) {
                $size += $cff->localSubrs[$fd]?->length($number) ?? 0;
            }
        }

        return $size;
    }

    /**
     * Notes the subroutines a charstring calls.
     *
     * @return 'ok'|'end'|'seac'|null null when it cannot be followed
     */
    private function walk(CffFont $cff, int $fd, string $code, int $depth): ?string
    {
        for ($i = 0, $length = strlen($code); $i < $length;) {
            if (++$this->steps >= $this->nextCheck) {
                if ($this->steps > self::MAX_STEPS) {
                    return null;
                }
                Budget::check();
                $this->nextCheck = min($this->steps + self::CHECK_STEPS, self::MAX_STEPS + 1);
            }
            $b = ord($code[$i++]);
            if ($b >= 32 || $b === 28) {
                $size = $b === 28 ? 2 : ($b <= 246 ? 0 : ($b <= 254 ? 1 : 4));
                if ($i + $size > $length || count($this->stack) >= 513) {
                    return null;
                }
                $this->stack[] = match (true) {
                    $b === 28 => (($v = ord($code[$i]) << 8 | ord($code[$i + 1])) >= 0x8000 ? $v - 0x10000 : $v),
                    $b <= 246 => $b - 139,
                    $b <= 250 => ($b - 247) * 256 + ord($code[$i]) + 108,
                    $b <= 254 => -($b - 251) * 256 - ord($code[$i]) - 108,
                    // A 16.16 fraction, which is never a subroutine number
                    default => null,
                };
                $i += $size;

                continue;
            }
            switch ($b) {
                case 1: case 3: case 18: case 23: // stems
                    $this->stems += intdiv(count($this->stack), 2);
                    $this->stack = [];
                    break;
                case 19: case 20: // hintmask, cntrmask, with implied vertical stems
                    $this->stems += intdiv(count($this->stack), 2);
                    $this->stack = [];
                    $i += intdiv($this->stems + 7, 8);
                    break;
                case 10: case 29: // callsubr, callgsubr
                    $subrs = $b === 29 ? $cff->globalSubrs : $cff->localSubrs[$fd];
                    $number = array_pop($this->stack);
                    if ($subrs === null || !is_int($number) || $depth >= self::MAX_DEPTH) {
                        return null;
                    }
                    $number += $subrs->count < 1240 ? 107 : ($subrs->count < 33900 ? 1131 : 32768);
                    if ($number < 0 || $number >= $subrs->count) {
                        return null;
                    }
                    if ($b === 29) {
                        $this->global[$number] = true;
                    } else {
                        $this->local[$fd][$number] = true;
                    }
                    // A subroutine that calls itself never ends.
                    $call = $b === 29 ? $number : -1 - $number;
                    if (isset($this->calls[$call])) {
                        return null;
                    }
                    // A long subroutine costs its copy, however soon it returns.
                    $this->steps += $subrs->length($number) >> 8;
                    $this->calls[$call] = true;
                    $result = $this->walk($cff, $fd, $subrs->item($number), $depth + 1);
                    unset($this->calls[$call]);
                    if ($result !== 'ok') {
                        return $result;
                    }
                    break;
                case 11: // return
                    return 'ok';
                case 14: // endchar
                    return count($this->stack) >= 4 ? 'seac' : 'end';
                case 12:
                    // The flex operators only draw; arithmetic would leave unknown numbers.
                    $operator = $i < $length ? ord($code[$i++]) : 0;
                    if ($operator < 34 || $operator > 37) {
                        return null;
                    }
                    $this->stack = [];
                    break;
                default:
                    $this->stack = [];
            }
        }

        return 'ok';
    }

    /** @param array<int, int> $glyphs CID => glyph, in order */
    private function write(CffFont $cff, array $glyphs, bool $keepAll): string
    {
        $dicts = [];
        foreach ($glyphs as $gid) {
            $dicts[$cff->fontDictOf($gid)] = true;
        }
        ksort($dicts);
        $number = array_flip(array_keys($dicts));

        $strings = [];
        $sid = static function (int $old) use ($cff, &$strings): int {
            if ($old < self::STANDARD_STRINGS) {
                return max(0, $old);
            }
            $i = $old - self::STANDARD_STRINGS;
            $text = $i < $cff->strings->count ? $cff->strings->item($i) : '';

            return self::STANDARD_STRINGS + ($strings[$text] ??= count($strings));
        };
        $own = static function (string $text) use (&$strings): int {
            return self::STANDARD_STRINGS + ($strings[$text] ??= count($strings));
        };

        $kept = $cff->top;
        unset(
            $kept[CffFont::CHARSET], $kept[CffFont::ENCODING], $kept[CffFont::CHARSTRINGS], $kept[CffFont::PRIVATE_DICT],
            $kept[CffFont::FD_ARRAY], $kept[CffFont::FD_SELECT], $kept[CffFont::ROS], $kept[13], $kept[14], $kept[1234],
        );
        $top = isset($cff->top[CffFont::ROS])
            ? self::integer($sid($cff->top[CffFont::ROS][1][0] ?? 0)).self::integer($sid($cff->top[CffFont::ROS][1][1] ?? 0))
                .self::integer($cff->top[CffFont::ROS][1][2] ?? 0)
            : self::integer($own('Adobe')).self::integer($own('Identity')).self::integer(0);
        $top .= "\x0C\x1E";
        foreach ($kept as $operator => [$operands, $values]) {
            if (isset(self::STRING_OPERATORS[$operator])) {
                $operands = self::integer($sid($values[0] ?? 0));
            }
            $top .= $operands.self::operator($operator);
        }
        $top .= self::integer((int) array_key_last($glyphs) + 1)."\x0C\x22";

        $fontDicts = [];
        foreach (array_keys($dicts) as $fd) {
            $body = '';
            foreach ($cff->fontDicts[$fd] as $operator => [$operands, $values]) {
                $body .= (isset(self::STRING_OPERATORS[$operator]) ? self::integer($sid($values[0] ?? 0)) : $operands).self::operator($operator);
            }
            $fontDicts[] = $body;
        }

        $private = [];
        $subrs = [];
        foreach (array_keys($dicts) as $fd) {
            $body = '';
            foreach ($cff->privateDicts[$fd] as $operator => [$operands]) {
                $body .= $operands.self::operator($operator);
            }
            $local = $cff->localSubrs[$fd];
            if ($local !== null && $local->count > 0) {
                // The Subrs offset, relative to the Private DICT, which it directly follows.
                $body .= self::integer(strlen($body) + 6).chr(CffFont::SUBRS);
                $subrs[] = self::subroutines($local, $this->local[$fd] ?? [], $keepAll);
            } else {
                $subrs[] = '';
            }
            $private[] = $body;
        }

        $charStrings = [];
        $charset = "\x00";
        $select = [];
        foreach ($glyphs as $cid => $gid) {
            if ($cid > 0) {
                $charset .= pack('n', $cid);
            }
            $charStrings[] = $cff->charStrings->item($gid);
            $select[] = $number[$cff->fontDictOf($gid)];
        }
        $ranges = '';
        $count = 0;
        $previous = -1;
        foreach ($select as $glyph => $fd) {
            if ($fd !== $previous) {
                $ranges .= pack('nC', $glyph, $fd);
                $previous = $fd;
                $count++;
            }
        }
        $fdSelect = "\x03".pack('n', $count).$ranges.pack('n', count($select));

        $header = "\x01\x00\x04\x04";
        $name = self::index([$cff->name]);
        $stringIndex = self::index(array_map(strval(...), array_keys($strings)));
        $global = self::subroutines($cff->globalSubrs, $this->global, $keepAll);
        $charStringIndex = self::index($charStrings);

        // Offsets are written five bytes each, so their values do not change any size.
        $topWith = static fn (int $charsetAt, int $selectAt, int $charStringsAt, int $arrayAt): string => self::index([
            $top.self::integer($charsetAt).chr(CffFont::CHARSET).self::integer($arrayAt)."\x0C\x24"
                .self::integer($selectAt)."\x0C\x25".self::integer($charStringsAt).chr(CffFont::CHARSTRINGS),
        ]);
        $arrayWith = static function (array $at) use ($fontDicts, $private): string {
            $items = [];
            foreach ($fontDicts as $i => $body) {
                $items[] = $body.self::integer(strlen($private[$i])).self::integer($at[$i]).chr(CffFont::PRIVATE_DICT);
            }

            return self::index($items);
        };

        $charsetAt = strlen($header) + strlen($name) + strlen($topWith(0, 0, 0, 0)) + strlen($stringIndex) + strlen($global);
        $selectAt = $charsetAt + strlen($charset);
        $charStringsAt = $selectAt + strlen($fdSelect);
        $arrayAt = $charStringsAt + strlen($charStringIndex);
        $offsets = array_fill(0, count($private), 0);
        $at = $arrayAt + strlen($arrayWith($offsets));
        foreach ($private as $i => $body) {
            $offsets[$i] = $at;
            $at += strlen($body) + strlen($subrs[$i]);
        }

        $result = $header.$name.$topWith($charsetAt, $selectAt, $charStringsAt, $arrayAt).$stringIndex.$global
            .$charset.$fdSelect.$charStringIndex.$arrayWith($offsets);
        foreach ($private as $i => $body) {
            $result .= $body.$subrs[$i];
        }

        return $result;
    }

    /** @param array<int, true> $used */
    private static function subroutines(CffIndex $subrs, array $used, bool $keepAll): string
    {
        // As it is, so that a hostile font's large subroutines are copied once.
        if ($keepAll) {
            return $subrs->raw();
        }
        $items = [];
        for ($i = 0; $i < $subrs->count; $i++) {
            $items[] = isset($used[$i]) ? $subrs->item($i) : '';
        }
        // FreeType refuses an INDEX with entries but no bytes.
        if ($items !== [] && implode('', $items) === '') {
            $items[0] = "\x0B";
        }

        return self::index($items);
    }

    /** @param array<string> $items */
    private static function index(array $items): string
    {
        if ($items === []) {
            return "\x00\x00";
        }
        $size = 1;
        foreach ($items as $item) {
            $size += strlen($item);
        }
        $width = $size <= 0xFF ? 1 : ($size <= 0xFFFF ? 2 : ($size <= 0xFFFFFF ? 3 : 4));
        $offsets = '';
        $offset = 1;
        $offsets .= substr(pack('N', $offset), 4 - $width);
        foreach ($items as $item) {
            $offset += strlen($item);
            $offsets .= substr(pack('N', $offset), 4 - $width);
        }

        return pack('nC', count($items), $width).$offsets.implode('', $items);
    }

    private static function integer(int $value): string
    {
        return "\x1D".pack('N', $value);
    }

    private static function operator(int $operator): string
    {
        return $operator < 1200 ? pack('C', $operator) : pack('CC', 12, $operator - 1200);
    }
}
