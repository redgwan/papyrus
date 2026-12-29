<?php

declare(strict_types=1);

namespace Papyrus\Import;

use Papyrus\Budget;
use Papyrus\PapyrusException;

/**
 * Unpacks streams, never to more than Limits::$maxImportStreamBytes. The decoders are adapted
 * from the Filters class of php-pdf 1.30.2 (MIT, see THIRD_PARTY_NOTICES.md).
 *
 * @internal
 */
final class Filters
{
    /** Image formats that are copied as they are */
    public const array IMAGE = ['DCTDecode', 'DCT', 'JPXDecode', 'CCITTFaxDecode', 'CCF', 'JBIG2Decode'];

    public const array DECODABLE = ['FlateDecode', 'Fl', 'LZWDecode', 'LZW', 'ASCII85Decode', 'A85', 'ASCIIHexDecode', 'AHx', 'RunLengthDecode', 'RL'];

    /** More than real files use; each one unpacks the whole stream again */
    public const int MAX_CHAIN = 4;

    private const int MAX_ROW = 1 << 20;

    public function __construct(private readonly Meter $meter)
    {
    }

    /**
     * @param  list<string>  $filters
     * @param  list<PdfDict|null>  $parameters  Direct values only, one per filter
     * @param  bool  $keep  false only checks the size: the result of the last filter may then be empty
     */
    public function decode(string $data, array $filters, array $parameters, bool $keep = true): string
    {
        if (count($filters) > self::MAX_CHAIN) {
            throw new PapyrusException('The imported PDF has a stream with too many filters.');
        }
        foreach ($filters as $i => $filter) {
            if (in_array($filter, self::IMAGE, true)) {
                break;
            }
            Budget::check();
            $parameter = $parameters[$i] ?? null;
            $last = $i === count($filters) - 1;
            $data = match ($filter) {
                'FlateDecode', 'Fl' => $this->predict($this->flate($data, $keep || ! $last), $parameter),
                'LZWDecode', 'LZW' => $this->predict($this->lzw($data, ($parameter?->get('EarlyChange') ?? 1) === 0 ? 0 : 1), $parameter),
                'ASCII85Decode', 'A85' => $this->ascii85($data),
                'ASCIIHexDecode', 'AHx' => $this->asciiHex($data),
                'RunLengthDecode', 'RL' => $this->runLength($data),
                default => throw new PapyrusException('The imported PDF uses a stream filter that is not supported.'),
            };
        }

        return $data;
    }

    private const string TOO_LARGE = 'A stream of the imported PDF is too large when unpacked (Limits::$maxImportStreamBytes).';

    private function buffer(): Buffer
    {
        return new Buffer($this->meter->limits->maxImportStreamBytes, self::TOO_LARGE);
    }

    private function finish(Buffer $out): string
    {
        $this->meter->decoded($out->size());

        return $out->take();
    }

    private function flate(string $data, bool $keep): string
    {
        if ($data === '') {
            return '';
        }
        // Some writers leave out the zlib header.
        $zlib = strlen($data) > 1 && (ord($data[0]) & 0x0F) === 8 && ((ord($data[0]) << 8) + ord($data[1])) % 31 === 0;
        $context = inflate_init($zlib ? ZLIB_ENCODING_DEFLATE : ZLIB_ENCODING_RAW);
        if ($context === false) {
            throw new PapyrusException('zlib cannot be started.');
        }
        $out = $this->buffer();
        $size = 0;
        set_error_handler(static fn (): bool => true);
        try {
            // Deflate packs at most about 1000 to 1, so a step gives at most a few megabytes.
            for ($at = 0, $length = strlen($data); $at < $length; $at += 4096) {
                $piece = inflate_add($context, substr($data, $at, 4096), ZLIB_SYNC_FLUSH);
                if ($piece === false) {
                    throw new PapyrusException('The imported PDF has a damaged compressed stream.');
                }
                $size += strlen($piece);
                if ($size > $this->meter->limits->maxImportStreamBytes) {
                    throw new PapyrusException(self::TOO_LARGE);
                }
                $this->meter->decoded(strlen($piece));
                if ($keep) {
                    $out->add($piece);
                }
                Budget::check();
                if (inflate_get_status($context) === ZLIB_STREAM_END) {
                    break;
                }
            }
        } finally {
            restore_error_handler();
        }

        return $out->take();
    }

    private function asciiHex(string $data): string
    {
        $out = $this->buffer();
        $odd = '';
        // A block at a time, so that the digits are never copied whole.
        for ($at = 0, $end = strcspn($data, '>'); $at < $end; $at += 65536) {
            Budget::check();
            $digits = $odd.str_replace(["\x00", "\t", "\n", "\f", "\r", ' '], '', substr($data, $at, min(65536, $end - $at)));
            if ($digits !== '' && ! ctype_xdigit($digits)) {
                throw new PapyrusException('The imported PDF has a damaged ASCIIHex stream.');
            }
            $odd = strlen($digits) % 2 === 1 ? substr($digits, -1) : '';
            $out->add((string) hex2bin(substr($digits, 0, strlen($digits) - strlen($odd))));
        }
        if ($odd !== '') {
            $out->add((string) hex2bin($odd.'0'));
        }

        return $this->finish($out);
    }

    private function ascii85(string $data): string
    {
        $out = $this->buffer();
        $tuple = 0;
        $count = 0;
        for ($i = 0, $length = strlen($data); $i < $length; $i++) {
            if (($i & 16383) === 0) {
                Budget::check();
            }
            $c = $data[$i];
            if ($c === '~') {
                break;
            }
            if ($c === 'z' && $count === 0) {
                $out->add("\0\0\0\0");

                continue;
            }
            $digit = ord($c) - 33;
            if ($digit < 0 || $digit > 84) {
                continue;
            }
            $tuple = $tuple * 85 + $digit;
            if (++$count === 5) {
                $out->add(pack('N', $tuple & 0xFFFFFFFF));
                $tuple = $count = 0;
            }
        }
        if ($count > 1) {
            for ($i = $count; $i < 5; $i++) {
                $tuple = $tuple * 85 + 84;
            }
            $out->add(substr(pack('N', $tuple & 0xFFFFFFFF), 0, $count - 1));
        }

        return $this->finish($out);
    }

    private function runLength(string $data): string
    {
        $out = $this->buffer();
        for ($i = 0, $steps = 0, $length = strlen($data); $i < $length; $steps++) {
            if (($steps & 4095) === 0) {
                Budget::check();
            }
            $run = ord($data[$i++]);
            if ($run === 128) {
                break;
            }
            if ($run < 128) {
                $out->add(substr($data, $i, $run + 1));
                $i += $run + 1;
            } elseif ($i < $length) {
                $out->add(str_repeat($data[$i++], 257 - $run));
            }
        }

        return $this->finish($out);
    }

    private function lzw(string $data, int $early): string
    {
        $out = $this->buffer();
        $bits = 0;
        $count = 0;
        $width = 9;
        $table = [];
        $next = 258;
        $previous = null;
        for ($i = 0, $steps = 0, $length = strlen($data); ; $steps++) {
            while ($count < $width && $i < $length) {
                $bits = (($bits << 8) | ord($data[$i++])) & 0xFFFFFF;
                $count += 8;
            }
            if ($count < $width) {
                break;
            }
            $count -= $width;
            $code = ($bits >> $count) & ((1 << $width) - 1);
            if ($code === 257) {
                break;
            }
            if ($code === 256) {
                [$table, $width, $next, $previous] = [[], 9, 258, null];

                continue;
            }
            if ($code < 256) {
                $entry = chr($code);
            } elseif (isset($table[$code])) {
                $entry = $table[$code];
            } elseif ($code === $next && $previous !== null) {
                $entry = $previous.$previous[0];
            } else {
                throw new PapyrusException('The imported PDF has a damaged LZW stream.');
            }
            $out->add($entry);
            // The table is full at 4096 codes; a stream that never clears it adds no more.
            if ($previous !== null && $next < 4096) {
                $table[$next++] = $previous.$entry[0];
                // Entries can grow by one byte each, about 8 MB in all.
                if (($next & 255) === 0) {
                    Budget::check();
                }
            }
            $previous = $entry;
            if ($next + $early >= (1 << $width) && $width < 12) {
                $width++;
            }
            if (($steps & 1023) === 0) {
                Budget::check();
            }
        }

        return $this->finish($out);
    }

    /** Undoes the PNG and TIFF predictors (7.4.4.4). */
    private function predict(string $data, ?PdfDict $parameters): string
    {
        $predictor = $parameters?->get('Predictor') ?? 1;
        if ($parameters === null || $predictor === 1 || $data === '') {
            return $data;
        }
        $colors = $parameters->get('Colors') ?? 1;
        $depth = $parameters->get('BitsPerComponent') ?? 8;
        $columns = $parameters->get('Columns') ?? 1;
        if (! is_int($predictor) || ! is_int($colors) || ! in_array($depth, [1, 2, 4, 8, 16], true) || ! is_int($columns)
            || $colors < 1 || $colors > 32 || $columns < 1 || $columns > self::MAX_ROW
            || ($row = intdiv($columns * $colors * $depth + 7, 8)) > self::MAX_ROW
            || ($predictor !== 2 && $predictor < 10) || $predictor > 15 || ($predictor === 2 && $depth !== 8)) {
            throw new PapyrusException('The imported PDF has a stream with unsupported predictor settings.');
        }
        $length = strlen($data);
        Budget::need(2 * $length);
        if ($predictor === 2) {
            for ($start = 0; $start < $length; $start += $row) {
                Budget::check();
                for ($i = $start + $colors, $end = min($length, $start + $row); $i < $end; $i++) {
                    $data[$i] = chr((ord($data[$i]) + ord($data[$i - $colors])) & 0xFF);
                }
            }

            return $data;
        }
        $step = max(1, intdiv($colors * $depth + 7, 8));
        $out = $this->buffer();
        $above = str_repeat("\0", min($row, $length));
        for ($at = 0; $at + 1 < $length; $at += $row + 1) {
            Budget::check();
            $type = ord($data[$at]);
            $line = substr($data, $at + 1, $row);
            for ($i = 0, $end = strlen($line); $i < $end; $i++) {
                $a = $i >= $step ? ord($line[$i - $step]) : 0;
                $b = ord($above[$i] ?? "\0");
                $c = $i >= $step ? ord($above[$i - $step] ?? "\0") : 0;
                $add = match ($type) {
                    0 => 0,
                    1 => $a,
                    2 => $b,
                    3 => ($a + $b) >> 1,
                    4 => self::paeth($a, $b, $c),
                    default => throw new PapyrusException('The imported PDF has a damaged predicted stream.'),
                };
                $line[$i] = chr((ord($line[$i]) + $add) & 0xFF);
            }
            $out->add($line);
            $above = $line;
        }

        return $out->take();
    }

    private static function paeth(int $a, int $b, int $c): int
    {
        $pa = abs($b - $c);
        $pb = abs($a - $c);
        $pc = abs($a + $b - 2 * $c);

        return $pa <= $pb && $pa <= $pc ? $a : ($pb <= $pc ? $b : $c);
    }
}
