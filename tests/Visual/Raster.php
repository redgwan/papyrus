<?php

declare(strict_types=1);

namespace Papyrus\Tests\Visual;

/**
 * Turns a PDF into pages to compare, with pdftoppm and gd.
 *
 * A page is drawn at four times the stored resolution and averaged down. The
 * averaging evens out how a renderer treats edges, while a shift of less than
 * one stored pixel still changes the average. Flat colours are read from the
 * large drawing, where the inside of a letter or a thin line is still exactly
 * the colour the document asked for.
 */
final class Raster
{
    private const int DPI = 300;

    /** Drawn pixels per stored pixel in each direction: stored pages are 75 dpi. */
    private const int FACTOR = 4;

    /** Every row is searched, so that no thin line falls between samples; columns are not. */
    private const int COLUMN_STEP = 4;

    /** Colours seen less often than this are not recorded. */
    private const int MIN_SAMPLES = 10;

    /**
     * @param  string  $options  extra pdftoppm options, used to imitate another renderer version
     * @return list<Page>
     */
    public static function pages(string $pdf, string $options = ''): array
    {
        $directory = sys_get_temp_dir().'/papyrus-visual-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        try {
            file_put_contents("$directory/in.pdf", $pdf);
            exec(sprintf('pdftoppm -r %d %s -png %s %s 2>&1', self::DPI, $options, escapeshellarg("$directory/in.pdf"), escapeshellarg("$directory/page")), $output, $status);
            $files = glob("$directory/page*.png") ?: [];
            if ($status !== 0 || $files === []) {
                throw new \RuntimeException("pdftoppm failed ($status): ".implode("\n", $output));
            }
            natsort($files);

            return array_map(self::page(...), array_values($files));
        } finally {
            array_map(unlink(...), glob("$directory/*") ?: []);
            rmdir($directory);
        }
    }

    /** @param  array<int, int>  $colours */
    public static function load(string $file, array $colours): Page
    {
        $image = self::open($file);

        return new Page(imagesx($image), imagesy($image), self::rgb($image), $colours);
    }

    public static function save(Page $page, string $file): void
    {
        $image = self::image($page);
        // A palette is smaller, and loses nothing when the page has few colours.
        if (count(array_unique(str_split($page->rgb, 3))) <= 256) {
            $palette = imagecreate(max(1, $page->width), max(1, $page->height));
            $indexes = [];
            foreach (str_split($page->rgb, 3) as $i => $pixel) {
                $indexes[$pixel] ??= (int) imagecolorallocate($palette, ord($pixel[0]), ord($pixel[1]), ord($pixel[2]));
                imagesetpixel($palette, $i % $page->width, intdiv($i, $page->width), $indexes[$pixel]);
            }
            $image = $palette;
        }
        imagepng($image, $file, 9);
    }

    public static function image(Page $page): \GdImage
    {
        $image = imagecreatetruecolor(max(1, $page->width), max(1, $page->height));
        for ($y = 0, $i = 0; $y < $page->height; $y++) {
            for ($x = 0; $x < $page->width; $x++, $i += 3) {
                imagesetpixel($image, $x, $y, ord($page->rgb[$i]) << 16 | ord($page->rgb[$i + 1]) << 8 | ord($page->rgb[$i + 2]));
            }
        }

        return $image;
    }

    private static function page(string $file): Page
    {
        $large = self::open($file);
        $width = intdiv(imagesx($large), self::FACTOR);
        $height = intdiv(imagesy($large), self::FACTOR);
        $small = imagecreatetruecolor(max(1, $width), max(1, $height));
        imagecopyresampled($small, $large, 0, 0, 0, 0, $width, $height, $width * self::FACTOR, $height * self::FACTOR);

        return new Page($width, $height, self::rgb($small), self::flatColours($large));
    }

    /** @return array<int, int> */
    private static function flatColours(\GdImage $image): array
    {
        $colours = [];
        $right = imagesx($image) - 1;
        $bottom = imagesy($image) - 1;
        for ($y = 0; $y < $bottom; $y++) {
            for ($x = 0; $x < $right; $x += self::COLUMN_STEP) {
                $colour = (int) imagecolorat($image, $x, $y);
                // White is the paper and says nothing.
                if ($colour !== 0xFFFFFF
                    && $colour === imagecolorat($image, $x + 1, $y)
                    && $colour === imagecolorat($image, $x, $y + 1)
                    && $colour === imagecolorat($image, $x + 1, $y + 1)) {
                    $colours[$colour] = ($colours[$colour] ?? 0) + 1;
                }
            }
        }
        $colours = array_filter($colours, static fn (int $samples): bool => $samples >= self::MIN_SAMPLES);
        ksort($colours);

        return $colours;
    }

    private static function open(string $file): \GdImage
    {
        $image = imagecreatefrompng($file);
        if ($image === false) {
            throw new \RuntimeException("Cannot read $file");
        }
        imagepalettetotruecolor($image);

        return $image;
    }

    private static function rgb(\GdImage $image): string
    {
        $rgb = '';
        for ($y = 0, $height = imagesy($image); $y < $height; $y++) {
            for ($x = 0, $width = imagesx($image); $x < $width; $x++) {
                $colour = (int) imagecolorat($image, $x, $y);
                $rgb .= chr($colour >> 16 & 255).chr($colour >> 8 & 255).chr($colour & 255);
            }
        }

        return $rgb;
    }
}
