<?php

declare(strict_types=1);

namespace Papyrus\Barcode;

/**
 * QR Code, ISO/IEC 18004:2015: versions 1 to 40, one segment in numeric, alphanumeric or
 * byte mode, with ECI 26 (UTF-8) when the value is not ASCII.
 *
 * A matrix is handled as one string of "0" and "1" per row, so that masking is a XOR of
 * strings and the penalty rules are pattern searches.
 */
final class QrEncoder
{
    /**
     * Error correction codewords in each block, versions 1 to 40 (ISO/IEC 18004:2015, table 9).
     * With the block counts below, this and the module count of a version give every block size.
     */
    private const array ECC_PER_BLOCK = [
        'L' => [7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28,
            28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        'M' => [10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26,
            26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28],
        'Q' => [13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30,
            28, 30, 30, 30, 30, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        'H' => [17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28,
            30, 24, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
    ];

    /** Error correction blocks, versions 1 to 40 (ISO/IEC 18004:2015, table 9). */
    private const array BLOCKS = [
        'L' => [1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8,
            8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25],
        'M' => [1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16,
            17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49],
        'Q' => [1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20,
            23, 23, 25, 27, 29, 34, 34, 35, 38, 40, 43, 45, 48, 51, 53, 56, 59, 62, 65, 68],
        'H' => [1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25,
            25, 34, 30, 32, 35, 37, 40, 42, 45, 48, 51, 54, 57, 60, 63, 66, 70, 74, 77, 81],
    ];

    private const string ALPHANUMERIC = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ $%*+-./:';

    /** @var array<int, array{string, list<int>}> function patterns row after row, and data positions, by version */
    private static array $layouts = [];

    /** @var array<string, array{string, string}> mask of the data modules, by rows and by columns */
    private static array $masks = [];

    public readonly int $version;

    /** @var int<21, max> Modules along each side */
    public readonly int $size;

    public readonly int $mask;

    /** @var list<string> one string of "0" (light) and "1" (dark) per row */
    public readonly array $rows;

    public function __construct(string $data, QrEccLevel $level)
    {
        if ($data === '') {
            throw new \InvalidArgumentException('input must be non-empty');
        }
        // No version holds more than 7089 characters in any mode.
        if (strlen($data) > 7089) {
            throw self::tooLong($data, $level);
        }
        [$mode, $countBits, $body] = self::segment($data);
        $eci = preg_match('/[\x80-\xFF]/', $data) === 1 ? '011100011010' : '';

        $version = 0;
        $header = $capacity = 0;
        for ($v = 1; $v <= 40 && $version === 0; $v++) {
            $header = strlen($eci) + 4 + $countBits[$v <= 9 ? 0 : ($v <= 26 ? 1 : 2)];
            $capacity = 8 * self::dataCodewords($v, $level);
            if ($header + strlen($body) <= $capacity) {
                $version = $v;
            }
        }
        if ($version === 0) {
            throw self::tooLong($data, $level);
        }
        $this->version = $version;
        $this->size = max(21, 17 + 4 * $version);

        $bits = $eci.$mode.sprintf('%0*b', $header - strlen($eci) - 4, strlen($data)).$body;
        // Terminator, zeros to a whole byte, then the two pad bytes in turn.
        $bits .= str_repeat('0', min(4, $capacity - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $bits .= substr(str_repeat('1110110000010001', intdiv($capacity - strlen($bits), 16) + 1), 0, $capacity - strlen($bits));
        $codewords = implode('', array_map(static fn (string $byte): string => chr((int) bindec($byte)), str_split($bits, 8)));

        [$this->rows, $this->mask] = $this->matrix(self::interleave($codewords, $version, $level), $level);
    }

    private static function tooLong(string $data, QrEccLevel $level): \InvalidArgumentException
    {
        return new \InvalidArgumentException(sprintf('input too long (%d bytes) for error level %s', strlen($data), $level->value));
    }

    /**
     * The mode that holds the whole value in fewest bits.
     *
     * @return array{string, array{int, int, int}, string} mode indicator, width of the character
     *                                                    count for versions 1-9, 10-26 and 27-40, data bits
     */
    private static function segment(string $data): array
    {
        $length = strlen($data);
        $bits = '';
        if (preg_match('/^\d+$/D', $data) === 1) {
            foreach (str_split($data, 3) as $digits) {
                $bits .= sprintf('%0*b', 3 * strlen($digits) + 1, (int) $digits);
            }

            return ['0001', [10, 12, 14], $bits];
        }
        if (strspn($data, self::ALPHANUMERIC) === $length) {
            foreach (str_split($data, 2) as $pair) {
                $value = (int) strpos(self::ALPHANUMERIC, $pair[0]);
                $bits .= strlen($pair) === 2
                    ? sprintf('%011b', 45 * $value + (int) strpos(self::ALPHANUMERIC, $pair[1]))
                    : sprintf('%06b', $value);
            }

            return ['0010', [9, 11, 13], $bits];
        }
        foreach (str_split($data) as $byte) {
            $bits .= sprintf('%08b', ord($byte));
        }

        return ['0100', [8, 16, 16], $bits];
    }

    /** Codewords of a version: its modules outside the function patterns, in bytes. */
    private static function totalCodewords(int $version): int
    {
        $modules = (16 * $version + 128) * $version + 64;
        if ($version >= 2) {
            $align = intdiv($version, 7) + 2;
            $modules -= (25 * $align - 10) * $align - 55;
        }
        if ($version >= 7) {
            $modules -= 36;
        }

        return intdiv($modules, 8);
    }

    private static function dataCodewords(int $version, QrEccLevel $level): int
    {
        return self::totalCodewords($version)
            - self::ECC_PER_BLOCK[$level->value][$version - 1] * self::BLOCKS[$level->value][$version - 1];
    }

    /** Splits the data into blocks, adds Reed-Solomon codewords to each and interleaves them. */
    private static function interleave(string $data, int $version, QrEccLevel $level): string
    {
        $degree = self::ECC_PER_BLOCK[$level->value][$version - 1];
        $count = self::BLOCKS[$level->value][$version - 1];
        $short = intdiv(strlen($data), $count);
        // The last blocks hold one byte more.
        $firstLong = $count - strlen($data) % $count;
        $multiples = self::generatorMultiples($degree);
        $blocks = $ecc = [];
        $offset = 0;
        for ($i = 0; $i < $count; $i++) {
            $block = substr($data, $offset, $short + ($i >= $firstLong ? 1 : 0));
            $offset += strlen($block);
            $blocks[] = $block;
            $remainder = str_repeat("\0", $degree);
            for ($j = 0, $n = strlen($block); $j < $n; $j++) {
                $factor = ord($block[$j]) ^ ord($remainder[0]);
                $remainder = (substr($remainder, 1)."\0") ^ $multiples[$factor];
            }
            $ecc[] = $remainder;
        }
        $out = '';
        for ($j = 0; $j <= $short; $j++) {
            foreach ($blocks as $block) {
                $out .= $block[$j] ?? '';
            }
        }
        for ($j = 0; $j < $degree; $j++) {
            foreach ($ecc as $block) {
                $out .= $block[$j];
            }
        }

        return $out;
    }

    /**
     * The generator polynomial of a degree, without its leading 1, times each element of
     * GF(256) modulo x^8 + x^4 + x^3 + x^2 + 1.
     *
     * @return list<string>
     */
    private static function generatorMultiples(int $degree): array
    {
        static $cache = [];
        if (isset($cache[$degree])) {
            return $cache[$degree];
        }
        $exp = $log = [];
        for ($i = 0, $x = 1; $i < 255; $i++) {
            $exp[$i] = $x;
            $log[$x] = $i;
            $x = ($x << 1) ^ ($x & 0x80 ? 0x11D : 0);
        }
        $multiply = static fn (int $a, int $b): int => $a === 0 || $b === 0 ? 0 : $exp[($log[$a] + $log[$b]) % 255];
        $generator = [1];
        for ($i = 0; $i < $degree; $i++) {
            $next = [...$generator, 0];
            foreach ($generator as $j => $coefficient) {
                $next[$j + 1] ^= $multiply($coefficient, $exp[$i]);
            }
            $generator = $next;
        }
        $multiples = [];
        for ($factor = 0; $factor < 256; $factor++) {
            $row = '';
            for ($j = 1; $j <= $degree; $j++) {
                $row .= chr($multiply($generator[$j], $factor));
            }
            $multiples[] = $row;
        }

        return $cache[$degree] = $multiples;
    }

    /**
     * Places the codewords and applies the mask with the lowest penalty.
     *
     * @return array{list<string>, int} rows and mask
     */
    private function matrix(string $codewords, QrEccLevel $level): array
    {
        $size = $this->size;
        [$byRows, $positions] = self::$layouts[$this->version] ??= self::layout($this->version);
        $bits = '';
        foreach (str_split($codewords) as $byte) {
            $bits .= sprintf('%08b', ord($byte));
        }
        // Left-over modules stay light.
        for ($i = 0, $n = strlen($bits); $i < $n; $i++) {
            $byRows[$positions[$i]] = $bits[$i];
        }
        $byColumns = self::transpose($byRows, $size);

        $best = '';
        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            [$rowMask, $columnMask] = self::$masks[$this->version.':'.$mask] ??= $this->maskStrings($mask);
            $masked = $byRows ^ $rowMask;
            $turned = $byColumns ^ $columnMask;
            foreach (self::formatModules($size, $level, $mask) as [$x, $y, $bit]) {
                $masked[$y * $size + $x] = $bit;
                $turned[$x * $size + $y] = $bit;
            }
            $penalty = self::penalty($masked, $turned, $size);
            if ($penalty < $bestPenalty) {
                [$best, $bestMask, $bestPenalty] = [$masked, $mask, $penalty];
            }
        }

        return [str_split($best, $size), $bestMask];
    }

    private static function transpose(string $flat, int $size): string
    {
        $out = $flat;
        for ($i = 0, $n = $size * $size; $i < $n; $i++) {
            $out[($i % $size) * $size + intdiv($i, $size)] = $flat[$i];
        }

        return $out;
    }

    /** @return array{string, string} "\1" where the mask inverts a data module, else "\0" */
    private function maskStrings(int $mask): array
    {
        $size = $this->size;
        $flat = str_repeat("\0", $size * $size);
        foreach (self::$layouts[$this->version][1] as $position) {
            $x = $position % $size;
            $y = intdiv($position, $size);
            $invert = match ($mask) {
                0 => ($x + $y) % 2,
                1 => $y % 2,
                2 => $x % 3,
                3 => ($x + $y) % 3,
                4 => (intdiv($y, 2) + intdiv($x, 3)) % 2,
                5 => ($x * $y) % 2 + ($x * $y) % 3,
                6 => (($x * $y) % 2 + ($x * $y) % 3) % 2,
                default => (($x + $y) % 2 + ($x * $y) % 3) % 2,
            } === 0;
            if ($invert) {
                $flat[$position] = "\1";
            }
        }

        return [$flat, self::transpose($flat, $size)];
    }

    /**
     * The four penalty rules of clause 7.8.3, with the quiet zone counted as light.
     *
     * @param  int<21, max>  $size
     */
    private static function penalty(string $byRows, string $byColumns, int $size): int
    {
        $penalty = 0;
        $lines = [...str_split($byRows, $size), ...str_split($byColumns, $size)];
        $text = '0000'.implode("0000\n0000", $lines).'0000';
        // Runs of 5 or more of one colour, not counting the quiet zone added above.
        preg_match_all('/0{5,}|1{5,}/', implode("\n", $lines), $runs);
        foreach ($runs[0] as $run) {
            $penalty += strlen($run) - 2;
        }
        // 1:1:3:1:1 with four light modules before or after.
        $penalty += 40 * (int) preg_match_all('/(?<=0000)(?=1011101)|(?<!0000)(?=10111010000)/', $text);
        // 2x2 blocks of one colour.
        for ($y = 1; $y < $size; $y++) {
            $above = $lines[$y - 1];
            $below = $lines[$y];
            $between = $above ^ $below;
            $differs = substr($between, 0, -1) | substr($between, 1) | (substr($above, 0, -1) ^ substr($above, 1));
            $penalty += 3 * substr_count($differs, "\0");
        }
        $dark = substr_count($byRows, '1');
        $modules = $size * $size;

        return $penalty + 10 * intdiv(abs(20 * $dark - 10 * $modules), $modules);
    }

    /**
     * The two copies of the format information: 5 bits of level and mask with a BCH(15,5) code.
     *
     * @return list<array{int, int, string}> x, y and the module
     */
    private static function formatModules(int $size, QrEccLevel $level, int $mask): array
    {
        $data = ($level->formatBits() << 3) | $mask;
        $format = (($data << 10) | self::remainder($data, 0x537, 10)) ^ 0x5412;
        $modules = [];
        for ($i = 0; $i < 15; $i++) {
            $bit = ($format >> $i) & 1 ? '1' : '0';
            // Around the top left finder, then split between the other two.
            $modules[] = match (true) {
                $i < 6 => [8, $i, $bit],
                $i < 8 => [8, $i + 1, $bit],
                $i === 8 => [7, 8, $bit],
                default => [14 - $i, 8, $bit],
            };
            $modules[] = $i < 8 ? [$size - 1 - $i, 8, $bit] : [8, $size - 15 + $i, $bit];
        }

        return $modules;
    }

    private static function remainder(int $data, int $generator, int $degree): int
    {
        $value = $data << $degree;
        for ($bit = 17; $bit >= $degree; $bit--) {
            if ($value & (1 << $bit)) {
                $value ^= $generator << ($bit - $degree);
            }
        }

        return $value;
    }

    /**
     * Rows of the given side coordinates of the alignment patterns (annex E).
     *
     * @return list<int>
     */
    private static function alignmentPositions(int $version): array
    {
        if ($version === 1) {
            return [];
        }
        $count = intdiv($version, 7) + 2;
        $step = $version === 32 ? 26 : 2 * (int) ceil((4 * $version + 4) / (2 * $count - 2));
        $positions = [6];
        for ($i = $count - 2; $i >= 0; $i--) {
            $positions[] = 4 * $version + 10 - $i * $step;
        }

        return $positions;
    }

    /**
     * The function patterns of a version, and where its data bits go, in order.
     *
     * @return array{string, list<int>} modules row after row, and positions as y * size + x
     */
    private static function layout(int $version): array
    {
        $size = 17 + 4 * $version;
        $modules = str_repeat('0', $size * $size);
        $used = array_fill(0, $size * $size, false);
        $set = static function (int $x, int $y, bool $dark) use (&$modules, &$used, $size): void {
            $modules[$y * $size + $x] = $dark ? '1' : '0';
            $used[$y * $size + $x] = true;
        };

        // Timing patterns first: finders and alignment patterns cover parts of them.
        for ($i = 0; $i < $size; $i++) {
            $set($i, 6, $i % 2 === 0);
            $set(6, $i, $i % 2 === 0);
        }
        // Finders with their light separators.
        foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    [$x, $y] = [$cx + $dx, $cy + $dy];
                    if ($x >= 0 && $y >= 0 && $x < $size && $y < $size) {
                        $ring = max(abs($dx), abs($dy));
                        $set($x, $y, $ring !== 2 && $ring !== 4);
                    }
                }
            }
        }
        $positions = self::alignmentPositions($version);
        $last = count($positions) - 1;
        foreach ($positions as $i => $cx) {
            foreach ($positions as $j => $cy) {
                if (($i === 0 && ($j === 0 || $j === $last)) || ($i === $last && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $set($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        // Room for the format information, which depends on the mask.
        foreach (self::formatModules($size, QrEccLevel::M, 0) as [$x, $y]) {
            $set($x, $y, false);
        }
        $set(8, $size - 8, true);
        if ($version >= 7) {
            // Version information: 6 bits with a BCH(18,6) code, twice.
            $information = ($version << 12) | self::remainder($version, 0x1F25, 12);
            for ($i = 0; $i < 18; $i++) {
                $dark = (bool) (($information >> $i) & 1);
                $set($size - 11 + $i % 3, intdiv($i, 3), $dark);
                $set(intdiv($i, 3), $size - 11 + $i % 3, $dark);
            }
        }

        // Data runs up and down in columns two modules wide, from the right.
        $data = [];
        $upward = true;
        for ($right = $size - 1; $right > 0; $right -= 2) {
            if ($right === 6) {
                $right--;
            }
            for ($i = 0; $i < $size; $i++) {
                $y = $upward ? $size - 1 - $i : $i;
                foreach ([$right, $right - 1] as $x) {
                    if (! $used[$y * $size + $x]) {
                        $data[] = $y * $size + $x;
                    }
                }
            }
            $upward = ! $upward;
        }

        return [$modules, $data];
    }
}
