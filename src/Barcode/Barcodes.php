<?php

declare(strict_types=1);

namespace Papyrus\Barcode;

/**
 * The three codes that <barcode> draws, from the value and the type that the markup gives.
 * Input that the encoders refuse becomes an InvalidArgumentException with the reason.
 */
final class Barcodes
{
    /** CSS pixels per module of a linear code: the GS1 nominal width of EAN-13 is about 37 mm. */
    private const float LINEAR_MODULE = 1.25;

    private const float LINEAR_HEIGHT = 60.0;

    private const float QR_SIZE = 120.0;

    /** A large QR code grows, so that a module stays about 0.4 mm. */
    private const float QR_MODULE = 1.5;

    /** Quiet zones in modules, as the standards ask. */
    private const int QR_QUIET = 4;

    private const int CODE128_QUIET = 10;

    private const int EAN13_QUIET_LEFT = 11;

    private const int EAN13_QUIET_RIGHT = 7;

    public static function make(string $type, string $value, string $errorLevel): Symbol
    {
        return match ($type) {
            'qr' => self::qr($value, $errorLevel),
            'code128' => self::code128($value),
            'ean13' => self::ean13($value),
            default => throw new \InvalidArgumentException(sprintf(
                'unknown type "%s"; use qr, code128 or ean13',
                substr($type, 0, 32),
            )),
        };
    }

    private static function qr(string $value, string $errorLevel): Symbol
    {
        $level = QrEccLevel::tryFrom(strtoupper(trim($errorLevel)));
        if ($level === null) {
            throw new \InvalidArgumentException('QR error must be L, M, Q or H');
        }
        try {
            $code = new QrEncoder($value, $level);
        } catch (\InvalidArgumentException $e) {
            throw new \InvalidArgumentException('QR '.$e->getMessage(), 0, $e);
        }
        $side = max(self::QR_SIZE, ($code->size + 2 * self::QR_QUIET) * self::QR_MODULE);

        return new Symbol($code->rows, self::QR_QUIET, self::QR_QUIET, self::QR_QUIET, true, $side, $side);
    }

    private static function code128(string $value): Symbol
    {
        if ($value === '') {
            throw new \InvalidArgumentException('Code 128 needs a value');
        }

        return self::linear(Code128Encoder::modules($value), self::CODE128_QUIET, self::CODE128_QUIET, $value);
    }

    private static function ean13(string $value): Symbol
    {
        $code = new Ean13Encoder($value);
        $label = $code->digits[0].' '.substr($code->digits, 1, 6).' '.substr($code->digits, 7);

        return self::linear($code->modules, self::EAN13_QUIET_LEFT, self::EAN13_QUIET_RIGHT, $label);
    }

    private static function linear(string $modules, int $quietLeft, int $quietRight, string $label): Symbol
    {
        return new Symbol(
            [$modules],
            $quietLeft,
            $quietRight,
            0,
            false,
            (strlen($modules) + $quietLeft + $quietRight) * self::LINEAR_MODULE,
            self::LINEAR_HEIGHT,
            $label,
        );
    }
}
