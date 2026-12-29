<?php

declare(strict_types=1);

namespace Papyrus\Barcode;

/**
 * Code 128, ISO/IEC 15417, for printable ASCII: code set B, with code set C for runs of
 * digits where that makes the symbol shorter.
 */
final class Code128Encoder
{
    /** Widths of bar, space, bar, space, bar, space for each symbol value, then the stop pattern. */
    private const array PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312',
        '132212', '221213', '221312', '231212', '112232', '122132', '122231', '113222',
        '123122', '123221', '223211', '221132', '221231', '213212', '223112', '312131',
        '311222', '321122', '321221', '312212', '322112', '322211', '212123', '212321',
        '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121',
        '313121', '211331', '231131', '213113', '213311', '213131', '311123', '311321',
        '331121', '312113', '312311', '332111', '314111', '221411', '431111', '111224',
        '111422', '121124', '121421', '141122', '141221', '112214', '112412', '122114',
        '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112',
        '421211', '212141', '214121', '412121', '111143', '111341', '131141', '114113',
        '114311', '411113', '411311', '113141', '114131', '311141', '411131', '211412',
        '211214', '211232', '2331112',
    ];

    private const int CODE_C = 99;

    private const int CODE_B = 100;

    private const int START_B = 104;

    private const int START_C = 105;

    private const int STOP = 106;

    /** @return string "1" for each bar module and "0" for each space module, quiet zones excluded */
    public static function modules(string $data): string
    {
        if ($data === '' || preg_match('/[^\x20-\x7E]/', $data) === 1) {
            throw new \InvalidArgumentException('Code 128 takes printable ASCII only');
        }
        $codes = self::codes($data);
        $sum = $codes[0];
        foreach ($codes as $position => $code) {
            $sum += $position * $code;
        }
        $codes[] = $sum % 103;
        $codes[] = self::STOP;

        $modules = '';
        foreach ($codes as $code) {
            foreach (str_split(self::PATTERNS[$code]) as $i => $width) {
                $modules .= str_repeat($i % 2 === 0 ? '1' : '0', (int) $width);
            }
        }

        return $modules;
    }

    /** @return non-empty-list<int> the start symbol and the data symbols */
    private static function codes(string $data): array
    {
        preg_match_all('/\d+|\D+/', $data, $matches);
        $runs = $matches[0];
        $codes = [];
        $inC = false;
        foreach ($runs as $i => $run) {
            $length = strlen($run);
            $first = $i === 0;
            $last = $i === count($runs) - 1;
            // A switch costs a symbol, so short runs of digits stay in set B.
            $pairs = ctype_digit($run) && ($length >= 6
                || ($length >= 4 && ($first || $last))
                || ($length === 2 && $first && $last));
            // An odd digit goes to set B: after the pairs at the start, before them elsewhere.
            $head = $pairs && ! $first ? $length % 2 : $length;
            if ($pairs && $first) {
                $head = 0;
            }
            if ($head > 0) {
                if ($codes === [] || $inC) {
                    $codes[] = $codes === [] ? self::START_B : self::CODE_B;
                    $inC = false;
                }
                foreach (str_split(substr($run, 0, $head)) as $character) {
                    $codes[] = ord($character) - 32;
                }
            }
            if (! $pairs) {
                continue;
            }
            $even = substr($run, $head, $length - $head - ($first ? $length % 2 : 0));
            if ($even !== '') {
                $codes[] = $codes === [] ? self::START_C : self::CODE_C;
                $inC = true;
                foreach (str_split($even, 2) as $pair) {
                    $codes[] = (int) $pair;
                }
            }
            if ($first && $length % 2 === 1) {
                $codes[] = self::CODE_B;
                $codes[] = ord($run[$length - 1]) - 32;
                $inC = false;
            }
        }
        assert($codes !== []);

        return $codes;
    }
}
