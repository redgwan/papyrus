<?php

declare(strict_types=1);

namespace Papyrus\Asset;

/**
 * The orientation that a camera noted in a picture, and nothing else of its EXIF data: 1 to 8, as
 * the tag counts, and 1 when there is none or the data is damaged. Which data counts follows
 * Chromium.
 *
 * Only the first directory is read and no pointer in it is followed, so data cannot loop.
 */
final class Exif
{
    private const int ORIENTATION_TAG = 0x0112;
    private const int TYPE_SHORT = 3;
    /** Real files have a few dozen segments or chunks before their pixels. */
    private const int MAX_PARTS = 4096;

    /** From the first APP1 segment that holds EXIF data, wherever it stands before the scan. */
    public static function ofJpeg(string $bytes): int
    {
        $length = strlen($bytes);
        $at = 2;
        for ($part = 0; $part < self::MAX_PARTS && $at + 4 <= $length && $bytes[$at] === "\xFF"; $part++) {
            $marker = ord($bytes[$at + 1]);
            // A marker may be padded with further 0xFF bytes.
            if ($marker === 0xFF) {
                $at++;
                continue;
            }
            if ($marker === 0xD8 || $marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                $at += 2;
                continue;
            }
            $size = ord($bytes[$at + 2]) << 8 | ord($bytes[$at + 3]);
            // The scan and the end of the picture end the search.
            if ($marker === 0xDA || $marker === 0xD9 || $size < 2 || $at + 2 + $size > $length) {
                break;
            }
            // Chromium takes any byte after "Exif\0", and passes over a segment with nothing behind it.
            if ($marker === 0xE1 && $size > 8 && substr_compare($bytes, "Exif\0", $at + 4, 5) === 0) {
                return self::ofTiff($bytes, $at + 10, $size - 8);
            }
            $at += 2 + $size;
        }

        return 1;
    }

    /** From an eXIf chunk before the pixels. One with a wrong checksum does not count. */
    public static function ofPng(string $bytes): int
    {
        $length = strlen($bytes);
        $at = 8;
        for ($part = 0; $part < self::MAX_PARTS && $at + 12 <= $length; $part++) {
            $size = self::number($bytes, $at, 4, false);
            $type = substr($bytes, $at + 4, 4);
            if ($type === 'IDAT' || $type === 'IEND' || $size > $length - $at - 12) {
                break;
            }
            if ($type === 'eXIf' && crc32(substr($bytes, $at + 4, $size + 4)) === self::number($bytes, $at + 8 + $size, 4, false)) {
                return self::ofTiff($bytes, $at + 8, $size);
            }
            $at += 12 + $size;
        }

        return 1;
    }

    /** $start and $size give the TIFF structure inside $bytes; its offsets count from $start. */
    private static function ofTiff(string $bytes, int $start, int $size): int
    {
        if ($size < 8) {
            return 1;
        }
        $order = substr($bytes, $start, 2);
        if ($order !== 'II' && $order !== 'MM') {
            return 1;
        }
        $little = $order === 'II';
        if (self::number($bytes, $start + 2, 2, $little) !== 42) {
            return 1;
        }
        $directory = self::number($bytes, $start + 4, 4, $little);
        if ($directory < 8 || $directory > $size - 2) {
            return 1;
        }
        // As in Chromium, a count that the data cannot hold leaves the whole entries that are there.
        $entries = min(self::number($bytes, $start + $directory, 2, $little), intdiv($size - $directory - 2, 12));
        for ($i = 0; $i < $entries; $i++) {
            $entry = $start + $directory + 2 + 12 * $i;
            if (self::number($bytes, $entry, 2, $little) === self::ORIENTATION_TAG
                && self::number($bytes, $entry + 2, 2, $little) === self::TYPE_SHORT
                && self::number($bytes, $entry + 4, 4, $little) === 1
            ) {
                $value = self::number($bytes, $entry + 8, 2, $little);
                if ($value >= 1 && $value <= 8) {
                    return $value;
                }
            }
        }

        return 1;
    }

    /** An unsigned number of 2 or 4 bytes; the caller has checked that they are there. */
    private static function number(string $bytes, int $at, int $count, bool $little): int
    {
        $value = 0;
        for ($i = 0; $i < $count; $i++) {
            $value = $value << 8 | ord($bytes[$at + ($little ? $count - 1 - $i : $i)]);
        }

        return $value;
    }
}
