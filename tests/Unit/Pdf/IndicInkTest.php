<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Pdf;

use Papyrus\Pdf\PhpPdfFont;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The outlines of every Bangla and Devanagari word in the tests and examples stay inside a normal line box. */
final class IndicInkTest extends TestCase
{
    #[DataProvider('fonts')]
    public function testInkStaysInsideTheLineBox(string $name, string $letters, int $atLeast): void
    {
        $path = dirname(__DIR__, 3).'/resources/fonts/'.$name.'.ttf';
        $bytes = (string) file_get_contents($path);
        $font = PhpPdfFont::load($path);
        // In font units: all bundled fonts have 1000 to the em.
        $above = $font->ascent(1000) + $font->lineGap(1000) / 2;
        $below = $font->descent(1000) + $font->lineGap(1000) / 2;
        $outside = [];
        $words = self::words($letters);
        foreach ($words as $word) {
            $run = $font->glyphs($word);
            self::assertNotNull($run);
            foreach ($run->glyphs as $glyph) {
                [$bottom, $top] = self::extent($bytes, $glyph->gid);
                $over = max($top + $glyph->yOffset - $above, -($bottom + $glyph->yOffset) - $below);
                if ($over > 0) {
                    $outside[$word] = $over;
                }
            }
        }

        self::assertGreaterThan($atLeast, count($words));
        self::assertSame([], $outside, 'Words reaching outside, with the units by which they do');
    }

    /** @return iterable<array{string, string, int}> */
    public static function fonts(): iterable
    {
        foreach (['Bengali' => ['\x{980}-\x{9FF}', 300], 'Devanagari' => ['\x{900}-\x{963}\x{966}-\x{97F}', 150]] as $script => [$letters, $atLeast]) {
            foreach (glob(dirname(__DIR__, 3)."/resources/fonts/*$script*.ttf") ?: [] as $path) {
                yield [basename($path, '.ttf'), $letters, $atLeast];
            }
        }
    }

    /** @return list<string> */
    private static function words(string $letters): array
    {
        $root = dirname(__DIR__, 3);
        $files = glob($root.'/examples/*.html') ?: [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/tests', \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof \SplFileInfo && in_array($file->getExtension(), ['php', 'html', 'txt'], true)) {
                $files[] = $file->getPathname();
            }
        }
        $words = [];
        foreach ($files as $file) {
            preg_match_all("/[$letters][$letters\x{200C}\x{200D}]*/u", (string) file_get_contents($file), $matches);
            foreach ($matches[0] as $word) {
                $words[$word] = true;
            }
        }

        return array_map(strval(...), array_keys($words));
    }

    /** @return array{int, int} Lowest and highest point of a TrueType glyph; an empty one has neither */
    private static function extent(string $font, int $glyph): array
    {
        $tables = [];
        for ($i = 0, $count = self::number($font, 4, 2); $i < $count; $i++) {
            $tables[substr($font, 12 + 16 * $i, 4)] = self::number($font, 20 + 16 * $i, 4);
        }
        $long = self::number($font, $tables['head'] + 50, 2) === 1;
        $at = static fn (int $g): int => $long
            ? self::number($font, $tables['loca'] + 4 * $g, 4)
            : 2 * self::number($font, $tables['loca'] + 2 * $g, 2);
        if ($at($glyph + 1) <= $at($glyph)) {
            return [0, 0];
        }
        $start = $tables['glyf'] + $at($glyph);
        $signed = static fn (int $value): int => $value >= 0x8000 ? $value - 0x10000 : $value;

        return [$signed(self::number($font, $start + 4, 2)), $signed(self::number($font, $start + 8, 2))];
    }

    private static function number(string $font, int $at, int $length): int
    {
        return (int) hexdec(bin2hex(substr($font, $at, $length)));
    }
}
