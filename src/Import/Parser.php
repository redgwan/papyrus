<?php

declare(strict_types=1);

namespace Papyrus\Import;

use Papyrus\Budget;
use Papyrus\PapyrusException;

/**
 * Reads PDF objects from a string (ISO 32000-1, 7.2 and 7.3). Adapted from the Lexer and
 * ObjectParser of php-pdf 1.30.2 (MIT, see THIRD_PARTY_NOTICES.md), with limits on nesting
 * and on the number of values.
 *
 * @internal
 */
final class Parser
{
    private const string SPACE = "\x00\t\n\f\r ";

    /** Bytes that end a name, number or keyword */
    private const string END = "\x00\t\n\f\r ()<>[]{}/%";

    private const int MAX_DEPTH = 64;

    private const int MAX_KEYS = 65_536;

    /** Longer than any string of a real file; larger data is kept in streams */
    private const int MAX_STRING = 1 << 20;

    private int $length;

    public function __construct(private readonly string $data, private int $position, private readonly Meter $meter)
    {
        $this->length = strlen($data);
        $this->position = max(0, min($position, $this->length));
    }

    public function position(): int
    {
        return $this->position;
    }

    public function skip(): void
    {
        $from = $this->position;
        for ($lines = 1; ; $lines++) {
            if (($lines & 1023) === 0) {
                Budget::check();
            }
            $this->position += strspn($this->data, self::SPACE, $this->position);
            if (($this->data[$this->position] ?? '') !== '%') {
                break;
            }
            $this->position += strcspn($this->data, "\r\n", $this->position);
        }
        // Long runs of nothing, read again and again, cost time too.
        if ($this->position - $from > 64) {
            $this->meter->lexed($this->position - $from);
        }
    }

    /** The next run of regular characters: a number or a keyword. Empty at a delimiter or the end. */
    public function word(): string
    {
        $this->skip();
        $length = strcspn($this->data, self::END, $this->position);
        // No number or keyword is longer than this.
        if ($length > 64) {
            throw self::broken();
        }
        $word = substr($this->data, $this->position, $length);
        $this->position += $length;
        $this->meter->lexed($length + 1);

        return $word;
    }

    public function integer(): int
    {
        $word = $this->word();
        if ($word === '' || strlen($word) > 15 || ! ctype_digit($word)) {
            throw self::broken();
        }

        return (int) $word;
    }

    public function value(int $depth = 0): mixed
    {
        $start = $this->position;
        $this->skip();
        $this->meter->value();
        $first = $this->data[$this->position] ?? '';
        if ($first === '/') {
            $value = new PdfName($this->name());
        } elseif ($first === '(') {
            $value = new PdfString($this->literal());
        } elseif ($first === '<') {
            if (($this->data[$this->position + 1] ?? '') === '<') {
                return $this->dictionary($depth + 1);
            }
            $value = new PdfString($this->hex());
        } elseif ($first === '[') {
            return $this->list($depth + 1);
        } else {
            return $this->simple();
        }
        $this->meter->lexed($this->position - $start);
        // The count of values says nothing about the size of long strings.
        if ($value instanceof PdfString && strlen($value->bytes) > 4096) {
            Budget::need(2 * strlen($value->bytes));
        }

        return $value;
    }

    private function simple(): mixed
    {
        $word = $this->word();
        if ($word === 'true' || $word === 'false') {
            return $word === 'true';
        }
        if ($word === 'null') {
            return null;
        }
        if (preg_match('/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)$/D', $word) !== 1) {
            throw self::broken();
        }
        if (str_contains($word, '.') || strlen($word) > 15) {
            $number = (float) $word;

            return is_finite($number) ? $number : throw self::broken();
        }
        $number = (int) $word;
        // "12 0 R" is a reference.
        if ($number >= 0 && preg_match('/\G[\x00\t\n\f\r ]++\d{1,5}[\x00\t\n\f\r ]++R(?![^\x00\t\n\f\r ()<>\[\]{}\/%])/', $this->data, $match, 0, $this->position) === 1) {
            $this->position += strlen($match[0]);

            return new PdfRef($number);
        }

        return $number;
    }

    private function name(): string
    {
        $this->position++;
        $length = strcspn($this->data, self::END, $this->position);
        if ($length > 1024) {
            throw self::broken();
        }
        $name = substr($this->data, $this->position, $length);
        $this->position += $length;

        return str_contains($name, '#')
            ? (string) preg_replace_callback('/#([0-9A-Fa-f]{2})/', static fn (array $m): string => chr((int) hexdec($m[1])), $name)
            : $name;
    }

    private function literal(): string
    {
        $this->position++;
        $out = '';
        $depth = 1;
        $steps = 0;
        while (true) {
            $plain = strcspn($this->data, "()\\\r", $this->position);
            if (strlen($out) + $plain > self::MAX_STRING) {
                throw self::broken();
            }
            $out .= substr($this->data, $this->position, $plain);
            $this->position += $plain;
            if ($this->position >= $this->length) {
                throw self::broken();
            }
            if ((++$steps & 4095) === 0) {
                Budget::check();
            }
            $c = $this->data[$this->position++];
            if ($c === '(') {
                $depth++;
                $out .= $c;
            } elseif ($c === ')') {
                if (--$depth === 0) {
                    return $out;
                }
                $out .= $c;
            } elseif ($c === "\r") {
                // An end of line in a string is read as a line feed.
                $out .= "\n";
                if (($this->data[$this->position] ?? '') === "\n") {
                    $this->position++;
                }
            } else {
                $out .= $this->escape();
            }
        }
    }

    private function escape(): string
    {
        $c = $this->data[$this->position] ?? '';
        if ($c === '') {
            return '';
        }
        $octal = strspn($this->data, '01234567', $this->position, 3);
        if ($octal > 0) {
            $code = (int) octdec(substr($this->data, $this->position, $octal));
            $this->position += $octal;

            return chr($code & 0xFF);
        }
        $this->position++;
        if ($c === "\r" || $c === "\n") {
            if ($c === "\r" && ($this->data[$this->position] ?? '') === "\n") {
                $this->position++;
            }

            return '';
        }

        return match ($c) {
            'n' => "\n",
            'r' => "\r",
            't' => "\t",
            'b' => "\x08",
            'f' => "\x0C",
            default => $c,
        };
    }

    private function hex(): string
    {
        $this->position++;
        $end = strpos($this->data, '>', $this->position);
        // Twice the digits, and as much again for spaces between them.
        if ($end === false || $end - $this->position > 4 * self::MAX_STRING) {
            throw self::broken();
        }
        $hex = str_replace(["\x00", "\t", "\n", "\f", "\r", ' '], '', substr($this->data, $this->position, $end - $this->position));
        $this->position = $end + 1;
        if (strlen($hex) > 2 * self::MAX_STRING || ($hex !== '' && ! ctype_xdigit($hex))) {
            throw self::broken();
        }

        return (string) hex2bin(strlen($hex) % 2 === 1 ? $hex.'0' : $hex);
    }

    /** @return list<mixed> */
    private function list(int $depth): array
    {
        if ($depth > self::MAX_DEPTH) {
            throw self::broken();
        }
        $this->position++;
        $items = [];
        while (true) {
            $this->skip();
            if (($this->data[$this->position] ?? '') === ']') {
                $this->position++;

                return $items;
            }
            $items[] = $this->value($depth);
        }
    }

    private function dictionary(int $depth): PdfDict
    {
        if ($depth > self::MAX_DEPTH) {
            throw self::broken();
        }
        $this->position += 2;
        $items = [];
        while (true) {
            $this->skip();
            $c = $this->data[$this->position] ?? '';
            if ($c === '>' && ($this->data[$this->position + 1] ?? '') === '>') {
                $this->position += 2;

                return new PdfDict($items);
            }
            if ($c !== '/') {
                throw self::broken();
            }
            $key = $this->name();
            // A larger hash table could grow past the memory margin in one step.
            if (count($items) >= self::MAX_KEYS) {
                throw self::broken();
            }
            $this->meter->lexed(strlen($key) + 1);
            $value = $this->value($depth);
            // A null entry is the same as none.
            if ($value !== null) {
                $items[$key] = $value;
            }
        }
    }

    private static function broken(): PapyrusException
    {
        return new PapyrusException('The imported PDF is damaged: it holds a value that cannot be read.');
    }
}
