<?php

declare(strict_types=1);

namespace Papyrus\Import;

/**
 * The size that JPEG and JPEG 2000 data declare for themselves. A reader sets memory aside
 * by these, whatever the PDF's dictionary says.
 *
 * @internal
 */
final class ImageHeader
{
    /** @return array{int, int}|null width and height; null if they cannot be found */
    public static function size(string $data, string $filter): ?array
    {
        return $filter === 'DCTDecode' ? self::jpeg($data) : self::jpx($data);
    }

    /** @return array{int, int}|null */
    private static function jpeg(string $data): ?array
    {
        $at = strpos(substr($data, 0, 1024), "\xFF\xD8");
        if ($at === false) {
            return null;
        }
        $length = strlen($data);
        $at += 2;
        // Readers skip what is between segments, up to the next marker.
        while (($at = strpos($data, "\xFF", $at)) !== false) {
            $at += strspn($data, "\xFF", $at);
            if ($at >= $length) {
                break;
            }
            $marker = ord($data[$at++]);
            if ($marker === 0x00 || $marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD8)) {
                continue;
            }
            if ($marker === 0xD9 || $marker === 0xDA || $at + 2 > $length) {
                break;
            }
            if ($marker >= 0xC0 && $marker <= 0xCF && ! in_array($marker, [0xC4, 0xC8, 0xCC], true)) {
                return $at + 7 > $length ? null : [self::number($data, $at + 5, 2), self::number($data, $at + 3, 2)];
            }
            $at += max(2, self::number($data, $at, 2));
            if ($at >= $length) {
                break;
            }
        }

        return null;
    }

    /**
     * A bare code stream, or the one in the jp2c box of a JP2 file.
     *
     * @return array{int, int}|null
     */
    private static function jpx(string $data): ?array
    {
        $length = strlen($data);
        $at = 0;
        if (! str_starts_with($data, "\xFF\x4F")) {
            for ($boxes = 0; ; $boxes++) {
                if ($boxes > 1000 || $at + 8 > $length) {
                    return null;
                }
                $size = self::number($data, $at, 4);
                $header = 8;
                if ($size === 1) {
                    [$size, $header] = $at + 16 > $length ? [0, 8] : [self::number($data, $at + 8, 8), 16];
                }
                if (substr($data, $at + 4, 4) === 'jp2c') {
                    $at += $header;
                    break;
                }
                if ($size < $header || $size > $length) {
                    return null;
                }
                $at += $size;
            }
        }
        // SOC, then SIZ: length, capabilities, the far corner and the near one.
        if (substr($data, $at, 4) !== "\xFF\x4F\xFF\x51" || $at + 24 > $length) {
            return null;
        }

        return [
            self::number($data, $at + 8, 4) - self::number($data, $at + 16, 4),
            self::number($data, $at + 12, 4) - self::number($data, $at + 20, 4),
        ];
    }

    private static function number(string $data, int $at, int $bytes): int
    {
        $number = 0;
        for ($i = 0; $i < $bytes; $i++) {
            $number = ($number << 8) | ord($data[$at + $i]);
        }

        return $number;
    }
}
