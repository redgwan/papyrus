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

    /** Quiet zones in modules; the standards ask for at least 10 for linear codes and 4 for QR. */
    private const int LINEAR_QUIET = 10;

    private const int QR_QUIET = 4;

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
        // Readers take bytes of a QR code as ISO 8859-1 unless ECI 26 says UTF-8.
        $utf8 = preg_match('/[^\x00-\x7F]/', $value) === 1;
        try {
            $code = new QrEncoder($value, $level, eciDesignator: $utf8 ? 26 : null);
        } catch (\InvalidArgumentException $e) {
            throw new \InvalidArgumentException('QR '.$e->getMessage(), 0, $e);
        }

        return self::fromRows($code->modules(), self::QR_QUIET, self::QR_QUIET, true, self::QR_SIZE, self::QR_SIZE);
    }

    private static function code128(string $value): Symbol
    {
        if ($value === '') {
            throw new \InvalidArgumentException('Code 128 needs a value');
        }
        if (preg_match('/[^\x20-\x7E]/', $value) === 1) {
            throw new \InvalidArgumentException('Code 128 takes printable ASCII only');
        }

        return self::linear((new Code128Encoder($value))->modules());
    }

    private static function ean13(string $value): Symbol
    {
        if (preg_match('/^\d{12,13}$/D', $value) !== 1) {
            throw new \InvalidArgumentException('EAN-13 takes 12 digits, or 13 with a correct check digit');
        }

        return self::linear((new Ean13Encoder($value))->modules());
    }

    /** @param list<bool> $modules */
    private static function linear(array $modules): Symbol
    {
        return self::fromRows(
            [$modules],
            self::LINEAR_QUIET,
            0,
            false,
            (count($modules) + 2 * self::LINEAR_QUIET) * self::LINEAR_MODULE,
            self::LINEAR_HEIGHT,
        );
    }

    /**
     * Merges dark modules into runs: first along each row, then down the rows where
     * a run has the same start and width. A run is then one rectangle, not one per module.
     *
     * @param  array<int, array<int, bool>>  $rows
     */
    private static function fromRows(array $rows, int $quietX, int $quietY, bool $square, float $naturalWidth, float $naturalHeight): Symbol
    {
        $runs = [];
        $open = [];
        foreach ($rows as $y => $row) {
            $next = [];
            $count = count($row);
            $x = 0;
            while ($x < $count) {
                if (! $row[$x]) {
                    $x++;

                    continue;
                }
                $start = $x;
                while ($x < $count && $row[$x]) {
                    $x++;
                }
                $key = $start.':'.($x - $start);
                if (isset($open[$key])) {
                    $index = $open[$key];
                    $runs[$index][3]++;
                } else {
                    $index = count($runs);
                    $runs[] = [$start + $quietX, $y + $quietY, $x - $start, 1];
                }
                $next[$key] = $index;
            }
            $open = $next;
        }

        $columns = count($rows[0] ?? []);

        return new Symbol(
            columns: $columns + 2 * $quietX,
            rows: count($rows) + 2 * $quietY,
            runs: $runs,
            square: $square,
            naturalWidth: $naturalWidth,
            naturalHeight: $naturalHeight,
            cells: count($rows) * $columns,
        );
    }
}
