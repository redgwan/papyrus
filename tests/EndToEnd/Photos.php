<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

/**
 * Small pictures for the tests of EXIF orientation and CMYK, made with Pillow from flat colours.
 * The only EXIF tag in any of them is the orientation, added here.
 */
final class Photos
{
    /** 48 x 32, in quarters: red and green above blue and yellow */
    private const string RGB = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAMCAgMCAgMDAwMEAwMEBQgFBQQEBQoHBwYIDAoMDAsKCwsNDhIQDQ4RDgsLEBYQERMUFRUVDA8XGBYUGBIUFRT/2wBDAQMEBAUEBQkFBQkUDQsNFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBT/wAARCAAgADADAREAAhEBAxEB/8QAFwABAQEBAAAAAAAAAAAAAAAAAAcJCP/EABQQAQAAAAAAAAAAAAAAAAAAAAD/xAAZAQEAAwEBAAAAAAAAAAAAAAAABggJCgf/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIRAxEAPwDlp440lAAUpFWE4ACapU3YAAUpFWE4ADkdtksGAA22c3qyAADEl0hK3gANtnN6sgAA/9k=';

    /** The same size in CMYK as Pillow writes it: cyan and red above a dark grey and white */
    public const string CMYK_ADOBE = '/9j/7gAOQWRvYmUAZAAAAAAA/9sAQwADAgIDAgIDAwMDBAMDBAUIBQUEBAUKBwcGCAwKDAwLCgsLDQ4SEA0OEQ4LCxAWEBETFBUVFQwPFxgWFBgSFBUU/8AAFAgAIAAwBEMRAE0RAFkRAEsRAP/EABgAAQADAQAAAAAAAAAAAAAAAAAICQoH/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAA4EQwBNAFkASwAAPwCqpamtTWpgAA1UM9LPSAAAyrtCzQsAAA1UM9LPSAAA4ot2WgKbwAAdrSgTWXIAAA4oi+hSpvAAB2tKBNZcgAAD/9k=';

    /** The same without the Adobe marker */
    public const string CMYK_BARE = '/9j/2wBDAAMCAgMCAgMDAwMEAwMEBQgFBQQEBQoHBwYIDAoMDAsKCwsNDhIQDQ4RDgsLEBYQERMUFRUVDA8XGBYUGBIUFRT/wAAUCAAgADAEQxEATREAWREASxEA/8QAGAABAAMBAAAAAAAAAAAAAAAAAAgJCgf/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADgRDAE0AWQBLAAA/AKqlqa1NamAADVQz0s9IAADKu0LNCwAADVQz0s9IAADii3ZaApvAAB2tKBNZcgAADiiL6FKm8AAHa0oE1lyAAAP/2Q==';

    /** The same colours stored as YCCK, which the Adobe marker says */
    public const string YCCK = '/9j/7gAOQWRvYmUAZAAAAAAC/9sAQwADAgIDAgIDAwMDBAMDBAUIBQUEBAUKBwcGCAwKDAwLCgsLDQ4SEA0OEQ4LCxAWEBETFBUVFQwPFxgWFBgSFBUU/8AAFAgAIAAwBEMRAE0RAFkRAEsRAP/EABkAAQEBAQEBAAAAAAAAAAAAAAAIBgkKB//EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAOBEMATQBZAEsAAD8AnR8MdU3VMAAFVrOeaEAABKiMXpeAAAVWs55oQAAEPsOutxvAABNTONA7IAAApVo2fcbwAATUzjQOyAAAP//Z';

    public static function jpeg(int $orientation = 0, bool $bigEndian = false): string
    {
        $jpeg = (string) base64_decode(self::RGB, true);
        if ($orientation === 0) {
            return $jpeg;
        }

        return self::withApp1($jpeg, "Exif\0\0".self::tiff($orientation, $bigEndian));
    }

    /** A TIFF structure whose first directory holds the orientation alone. */
    public static function tiff(int $orientation, bool $bigEndian = false): string
    {
        [$short, $long, $order] = $bigEndian ? ['n', 'N', 'MM'] : ['v', 'V', 'II'];

        return $order.pack($short, 42).pack($long, 8).pack($short, 1)
            .pack($short, 0x0112).pack($short, 3).pack($long, 1).pack($short, $orientation)."\0\0".pack($long, 0);
    }

    /** $data as an APP1 segment right after the start of a JPEG. */
    public static function withApp1(string $jpeg, string $data): string
    {
        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($data) + 2).$data.substr($jpeg, 2);
    }

    /** A 48 x 32 PNG of one colour with an eXIf chunk before or after its pixels. */
    public static function png(int $orientation, bool $late = false): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $exif = $chunk('eXIf', self::tiff($orientation));
        $pixels = $chunk('IDAT', (string) gzcompress(str_repeat("\0".str_repeat("\xC0\x20\x20", 48), 32)));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NN', 48, 32)."\x08\x02\0\0\0")
            .($late ? $pixels.$exif : $exif.$pixels).$chunk('IEND', '');
    }

    public static function uri(string $bytes): string
    {
        return 'data:image/'.(str_starts_with($bytes, "\x89PNG") ? 'png' : 'jpeg').';base64,'.base64_encode($bytes);
    }
}
