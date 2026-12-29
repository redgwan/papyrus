<?php

declare(strict_types=1);

namespace Papyrus\Barcode;

/** EAN-13, ISO/IEC 15420. */
final class Ean13Encoder
{
    /** Odd parity patterns of the left half; the others are derived from them. */
    private const array L = [
        '0001101', '0011001', '0010011', '0111101', '0100011',
        '0110001', '0101111', '0111011', '0110111', '0001011',
    ];

    /** Which of the six left digits have even parity, chosen by the first digit. */
    private const array PARITY = [
        'LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG',
        'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL',
    ];

    /** All thirteen digits */
    public readonly string $digits;

    /** "1" for each bar module and "0" for each space module, quiet zones excluded */
    public readonly string $modules;

    /** @param string $value 12 digits, or 13 with a correct check digit */
    public function __construct(string $value)
    {
        if (preg_match('/^\d{12,13}$/D', $value) !== 1) {
            throw new \InvalidArgumentException('EAN-13 takes 12 digits, or 13 with a correct check digit');
        }
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $value[$i] * ($i % 2 === 0 ? 1 : 3);
        }
        $check = (10 - $sum % 10) % 10;
        if (strlen($value) === 13 && (int) $value[12] !== $check) {
            throw new \InvalidArgumentException("EAN-13 checksum mismatch: expected $check, got {$value[12]}");
        }
        $this->digits = substr($value, 0, 12).$check;

        $parity = self::PARITY[(int) $this->digits[0]];
        $modules = '101';
        for ($i = 1; $i <= 6; $i++) {
            $left = self::L[(int) $this->digits[$i]];
            // An even parity pattern is the odd one inverted and reversed.
            $modules .= $parity[$i - 1] === 'L' ? $left : strrev(strtr($left, '01', '10'));
        }
        $modules .= '01010';
        for ($i = 7; $i <= 12; $i++) {
            $modules .= strtr(self::L[(int) $this->digits[$i]], '01', '10');
        }
        $this->modules = $modules.'101';
    }
}
