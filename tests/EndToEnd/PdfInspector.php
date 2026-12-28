<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

/** Reads back what a test needs from a PDF, with poppler where it is installed. */
final class PdfInspector
{
    public static function has(string $binary): bool
    {
        static $found = [];

        return $found[$binary] ??= trim((string) shell_exec('command -v '.escapeshellarg($binary))) !== '';
    }

    /**
     * The words of each page in paint order, with boxes in points from the top left corner.
     *
     * @return list<array{width: float, height: float, words: list<array{text: string, x0: float, y0: float, x1: float, y1: float}>}>
     */
    public static function pages(string $pdf): array
    {
        $xml = self::run('pdftotext -raw -bbox', $pdf, '-');
        preg_match_all('~<page width="([\d.]+)" height="([\d.]+)">(.*?)</page>~s', $xml, $pages, PREG_SET_ORDER);

        return array_map(static function (array $page): array {
            preg_match_all('~<word xMin="([\d.-]+)" yMin="([\d.-]+)" xMax="([\d.-]+)" yMax="([\d.-]+)">(.*?)</word>~s', $page[3], $words, PREG_SET_ORDER);

            return [
                'width' => (float) $page[1],
                'height' => (float) $page[2],
                'words' => array_map(static fn (array $w): array => [
                    'text' => html_entity_decode($w[5], ENT_QUOTES | ENT_XML1, 'UTF-8'),
                    'x0' => (float) $w[1], 'y0' => (float) $w[2], 'x1' => (float) $w[3], 'y1' => (float) $w[4],
                ], $words),
            ];
        }, $pages);
    }

    /** @return string the exit status and messages of "qpdf --check", empty when the file is sound */
    public static function check(string $pdf): string
    {
        $file = self::file($pdf);
        exec('qpdf --check '.escapeshellarg($file).' 2>&1', $output, $status);
        unlink($file);

        return $status === 0 ? '' : "$status: ".implode("\n", $output);
    }

    /** @return array<int, array{dict: string, stream: string|null}> by object number; streams are uncompressed */
    public static function objects(string $pdf): array
    {
        $objects = [];
        $offset = 0;
        while (preg_match('/^(\d+) 0 obj\n/m', $pdf, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $start = $match[0][1] + strlen($match[0][0]);
            $end = (int) strpos($pdf, "\nendobj", $start);
            $body = substr($pdf, $start, $end - $start);
            $stream = null;
            $at = strpos($body, "\nstream\n");
            if ($at !== false && preg_match('~/Length (\d+)~', substr($body, 0, $at), $length) === 1) {
                $stream = substr($pdf, $start + $at + 8, (int) $length[1]);
                $body = substr($body, 0, $at);
                $end = $start + $at + 8 + (int) $length[1];
                if (str_contains($body, '/FlateDecode')) {
                    $stream = (string) gzuncompress($stream);
                }
            }
            $objects[(int) $match[1][0]] = ['dict' => $body, 'stream' => $stream];
            $offset = $end;
        }

        return $objects;
    }

    /** @return list<array{box: string, content: string}> media box and drawing operators of each page */
    public static function contents(string $pdf): array
    {
        $objects = self::objects($pdf);
        $pages = [];
        foreach (self::pageNumbers($objects) as $number) {
            $dict = $objects[$number]['dict'];
            preg_match('~/MediaBox \[([^\]]*)\]~', $dict, $box);
            preg_match('~/Contents (\d+) 0 R~', $dict, $contents);
            $pages[] = ['box' => $box[1] ?? '', 'content' => $objects[(int) ($contents[1] ?? 0)]['stream'] ?? ''];
        }

        return $pages;
    }

    /** @return array{uris: list<string>, targets: list<string>} link annotations, internal ones by destination name */
    public static function links(string $pdf): array
    {
        $uris = $targets = [];
        foreach (self::objects($pdf) as ['dict' => $dict]) {
            if (! str_contains($dict, '/Subtype /Link')) {
                continue;
            }
            if (preg_match('~/URI \(((?:\\\\.|[^\\\\)])*)\)~', $dict, $uri) === 1) {
                $uris[] = stripslashes($uri[1]);
            } elseif (preg_match('~/Dest \(((?:\\\\.|[^\\\\)])*)\)~', $dict, $dest) === 1) {
                $targets[] = stripslashes($dest[1]);
            }
        }

        return ['uris' => $uris, 'targets' => $targets];
    }

    /** @return list<string> the names a link may lead to */
    public static function destinations(string $pdf): array
    {
        foreach (self::objects($pdf) as ['dict' => $dict]) {
            if (str_starts_with($dict, '<< /Names [')) {
                preg_match_all('~\(((?:\\\\.|[^\\\\)])*)\) \[~', $dict, $names);

                return array_map(stripslashes(...), $names[1]);
            }
        }

        return [];
    }

    /** @return list<string> bookmark titles, depth first */
    public static function outline(string $pdf): array
    {
        $objects = self::objects($pdf);
        $walk = static function (int $number) use (&$walk, $objects): array {
            $titles = [];
            while ($number !== 0) {
                $dict = $objects[$number]['dict'];
                if (preg_match('~/Title <FEFF([0-9A-F]*)>~i', $dict, $hex) === 1) {
                    $titles[] = mb_convert_encoding((string) hex2bin($hex[1]), 'UTF-8', 'UTF-16BE');
                } else {
                    preg_match('~/Title \(((?:\\\\.|[^\\\\)])*)\)~', $dict, $plain);
                    $titles[] = stripslashes($plain[1] ?? '');
                }
                if (preg_match('~/First (\d+) 0 R~', $dict, $first) === 1) {
                    array_push($titles, ...$walk((int) $first[1]));
                }
                $number = preg_match('~/Next (\d+) 0 R~', $dict, $next) === 1 ? (int) $next[1] : 0;
            }

            return $titles;
        };
        foreach ($objects as ['dict' => $dict]) {
            if (str_contains($dict, '/Type /Outlines') && preg_match('~/First (\d+) 0 R~', $dict, $first) === 1) {
                return $walk((int) $first[1]);
            }
        }

        return [];
    }

    /**
     * @param  array<int, array{dict: string, stream: string|null}>  $objects
     * @return list<int>
     */
    private static function pageNumbers(array $objects): array
    {
        foreach ($objects as ['dict' => $dict]) {
            if (str_contains($dict, '/Type /Pages') && preg_match('~/Kids \[([^\]]*)\]~', $dict, $kids) === 1) {
                preg_match_all('~(\d+) 0 R~', $kids[1], $numbers);

                return array_map(intval(...), $numbers[1]);
            }
        }

        return [];
    }

    private static function file(string $pdf): string
    {
        // Some systems let PDF tools open only files named .pdf.
        $file = sys_get_temp_dir().'/papyrus-'.bin2hex(random_bytes(8)).'.pdf';
        file_put_contents($file, $pdf);

        return $file;
    }

    private static function run(string $command, string $pdf, string $after): string
    {
        $file = self::file($pdf);
        $output = (string) shell_exec($command.' '.escapeshellarg($file).' '.$after);
        unlink($file);

        return $output;
    }
}
