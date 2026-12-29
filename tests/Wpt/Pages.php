<?php

declare(strict_types=1);

namespace Papyrus\Tests\Wpt;

/**
 * The pages of a PDF as raw RGB, three pixels per CSS pixel. Drawn with pdftoppm; it needs no gd,
 * unlike tests/Visual, and compares two renders of one engine rather than a stored picture.
 */
final class Pages
{
    /** Enough for any test chosen; more would only cost time */
    private const int MAX_PAGES = 20;

    /** Three times the resolution of CSS, so that the artefacts of the drawing stay below a CSS pixel */
    public const int SCALE = 3;

    /** An image and a fill of one colour may be drawn this far apart */
    private const int SAME_COLOUR = 2;

    public static function available(): bool
    {
        return trim((string) shell_exec('command -v pdftoppm 2>/dev/null')) !== '';
    }

    /** @return list<string> PPM files as bytes */
    public static function draw(string $pdf): array
    {
        $folder = sys_get_temp_dir().'/papyrus-wpt-'.bin2hex(random_bytes(8));
        if (! mkdir($folder, 0700)) {
            throw new \RuntimeException("Cannot create $folder");
        }
        try {
            file_put_contents("$folder/a.pdf", $pdf);
            // Without smoothing of shapes, two rectangles that touch draw like one.
            $process = proc_open(
                ['pdftoppm', '-r', (string) (96 * self::SCALE), '-aaVector', 'no', '-l', (string) self::MAX_PAGES, "$folder/a.pdf", "$folder/page"],
                [2 => ['pipe', 'w']],
                $pipes,
            );
            if ($process === false) {
                throw new \RuntimeException('Cannot run pdftoppm');
            }
            $errors = (string) stream_get_contents($pipes[2]);
            if (proc_close($process) !== 0) {
                throw new \RuntimeException("pdftoppm failed: $errors");
            }
            $files = glob("$folder/page*.ppm") ?: [];
            sort($files, SORT_NATURAL);

            return array_map(static fn (string $file): string => (string) file_get_contents($file), $files);
        } finally {
            array_map(unlink(...), glob("$folder/*") ?: []);
            rmdir($folder);
        }
    }

    /** @param list<string> $pages */
    public static function blank(array $pages): bool
    {
        return array_all($pages, static function (string $page): bool {
            $pixels = self::pixels($page);

            return strspn($pixels, "\xFF") === strlen($pixels);
        });
    }

    /**
     * The places where the pages differ over a whole CSS pixel, a block of SCALE x SCALE pixels
     * drawn. Thinner differences are pdftoppm's own: it rounds an image outwards and a filled
     * shape at the same place to the nearest pixel.
     *
     * @param  list<string>  $first
     * @param  list<string>  $second
     * @return array{int, int} The largest difference of a channel there and the number of such blocks
     */
    public static function difference(array $first, array $second): array
    {
        if (count($first) !== count($second)) {
            return [255, PHP_INT_MAX];
        }
        $largest = $count = 0;
        foreach ($first as $number => $page) {
            $other = $second[$number];
            if ($page === $other) {
                continue;
            }
            [$width, $height, $a] = self::parse($page);
            [$otherWidth, $otherHeight, $b] = self::parse($other);
            if ($width !== $otherWidth || $height !== $otherHeight) {
                return [255, PHP_INT_MAX];
            }
            $row = 3 * $width;
            /** @var list<array{string, int}> $above Which pixels differ in the rows just above, and by how much */
            $above = [];
            for ($y = 0; $y < $height; $y++) {
                $one = substr($a, $y * $row, $row);
                $two = substr($b, $y * $row, $row);
                if ($one === $two) {
                    $above = [];

                    continue;
                }
                $mask = str_repeat("\0", $width);
                $most = 0;
                preg_match_all('/[^\x00]/', $one ^ $two, $matches, PREG_OFFSET_CAPTURE);
                foreach ($matches[0] as [, $offset]) {
                    $difference = abs(ord($one[$offset]) - ord($two[$offset]));
                    if ($difference > self::SAME_COLOUR) {
                        $mask[intdiv($offset, 3)] = "\1";
                        $most = max($most, $difference);
                    }
                }
                $above[] = [$mask, $most];
                if (count($above) < self::SCALE) {
                    continue;
                }
                $block = array_reduce($above, static fn (string $all, array $line): string => $all & $line[0], $mask);
                $found = preg_match_all('/(?=\x01{'.self::SCALE.'})/', $block);
                if ($found > 0) {
                    $count += $found;
                    $largest = max($largest, ...array_column($above, 1));
                }
                array_shift($above);
            }
        }

        return [$largest, $count];
    }

    /** @return array{int, int, string} Width, height and RGB bytes */
    private static function parse(string $ppm): array
    {
        if (preg_match('/^P6\s+(\d+)\s+(\d+)\s+\d+\s/', $ppm, $header) !== 1) {
            throw new \RuntimeException('pdftoppm wrote no PPM picture');
        }

        return [(int) $header[1], (int) $header[2], substr($ppm, strlen($header[0]))];
    }

    private static function pixels(string $ppm): string
    {
        return self::parse($ppm)[2];
    }
}
