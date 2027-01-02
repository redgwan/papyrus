<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Pdf;

use Papyrus\Diagnostics\Warnings;
use Papyrus\PapyrusException;
use Papyrus\Pdf\Engine\Font\Ttf\TtfFile;
use Papyrus\Pdf\FontGuard;
use Papyrus\Pdf\PhpPdfFont;
use Papyrus\Tests\CpuTime;
use Papyrus\Text\FontRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FontGuardTest extends TestCase
{
    public function testBundledFontsAreAccepted(): void
    {
        $files = glob(dirname(__DIR__, 3).'/resources/fonts/*.ttf') ?: [];
        self::assertCount(24, $files);
        foreach ($files as $file) {
            $seconds = CpuTime::of(static fn () => FontGuard::check((string) file_get_contents($file)));
            self::assertLessThan(0.2, $seconds, $file);
        }
    }

    #[DataProvider('hostile')]
    public function testHostileFontIsRefusedAndTheDocumentCarriesOn(string $table, string $data, string $problem): void
    {
        $warnings = new Warnings();
        $registry = new FontRegistry($warnings, static fn (string $source, bool $isBytes): PhpPdfFont => PhpPdfFont::load($source, $isBytes));
        $registry->addBytes('x', self::replace($table, $data));

        $runs = $registry->runs('Hello', ['x'], 400, false);

        self::assertGreaterThan(0, $runs[0]['font']->width('Hello', 10));
        self::assertStringContainsString($problem, $warnings->all()[0]);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function hostile(): iterable
    {
        $head = self::table('head');
        yield 'unitsPerEm 0' => ['head', substr_replace($head, "\0\0", 18, 2), 'unitsPerEm'];

        $cmap = pack('nnnnN', 0, 1, 3, 10, 12);
        yield 'cmap of four billion characters' => ['cmap', $cmap.pack('nnNNN', 12, 0, 28, 0, 1).pack('N3', 0, 0xFFFFFFFF, 1), 'cmap'];
        yield 'overlapping cmap groups' => ['cmap', $cmap.pack('nnNNN', 12, 0, 40, 0, 2).pack('N6', 0, 100, 1, 50, 200, 1), 'unsorted'];
        yield 'lookup list outside the file' => ['GPOS', pack('n*', 1, 0, 0, 0, 0xFFFF), 'out of bounds'];

        $ranges = 5000;
        $coverage = pack('n*', 2, $ranges).str_repeat(pack('n*', 0, 65535, 0), $ranges);
        $pairs = pack('n*', 1, 12, 4, 0, 1, 12).$coverage;
        yield 'kerning coverage of millions' => ['GPOS', pack('n*', 1, 0, 0, 0, 10, 1, 4, 2, 0, 1, 8).$pairs, 'coverage'];
        yield 'nested extension' => ['GPOS', pack('n*', 1, 0, 0, 0, 10, 1, 4, 9, 0, 1, 8, 1, 9, 0, 8), 'nested'];

        $features = pack('n', 1).'liga'.pack('n*', 8, 0, 1, 0);
        $lookups = pack('n*', 1, 4, 4, 0, 1, 8, 1, 8, 0, 0).$coverage;
        yield 'ligature coverage of millions' => ['GSUB', pack('n*', 1, 0, 0, 10, 24).$features.$lookups, 'coverage'];
    }

    #[DataProvider('sharedTables')]
    public function testSharedTablesAreRefusedWithinASmallMemoryLimit(string $case): void
    {
        $font = self::font();
        if ($case === 'ligature') {
            // 500 offsets to one ligature of 31000 components.
            $sub = pack('n*', 1, 8, 1, 14, 1, 1, 36, 500).str_repeat(pack('n', 1002), 500).pack('n*', 5, 31000).str_repeat(pack('n', 5), 30999);
            $font = self::replace('GSUB', pack('n*', 1, 0, 0, 10, 24, 1).'liga'.pack('n*', 8, 0, 1, 0, 1, 4, 4, 0, 1, 8).$sub);
            $problem = 'ligatures too long';
        } else {
            // 2000 offsets to one kerning subtable that covers only glyph 65534.
            $sub = pack('n*', 2, 20, 4, 0, 26, 30, 1, 2, 0, 4000, 1, 1, 65534, 2, 0, 1, 1, 1, 1);
            $gpos = pack('n*', 1, 0, 0, 0, 10, 1, 4, 2, 0, 2000).str_repeat(pack('n', 4006), 2000).$sub;
            $font = substr_replace($font, pack('n', 65535), self::find('maxp')[1] + 4, 2);
            $font = substr_replace($font, "\0\0", self::find('head')[1] + 50, 2);
            $font = self::replace('loca', str_repeat("\0", 65536 * 2), $font);
            $font = self::replace('GPOS', $gpos, $font);
            $problem = 'layout tables too large';
        }
        $file = (string) tempnam(sys_get_temp_dir(), 'papyrus');
        file_put_contents($file, $font);
        $code = 'require $argv[1]; try { Papyrus\Pdf\PhpPdfFont::load($argv[2])->width("abc", 10); echo "loaded"; }'
            .' catch (Papyrus\PapyrusException $e) { echo $e->getMessage(); }';

        $process = proc_open(
            [PHP_BINARY, '-d', 'memory_limit=128M', '-r', $code, '--', dirname(__DIR__, 3).'/vendor/autoload.php', $file],
            [1 => ['pipe', 'w']],
            $pipes,
        );
        self::assertNotFalse($process);
        $output = (string) stream_get_contents($pipes[1]);
        $status = proc_close($process);
        unlink($file);

        self::assertSame(0, $status, $output);
        self::assertStringContainsString($problem, $output);
    }

    /** @return iterable<array{string}> */
    public static function sharedTables(): iterable
    {
        yield ['ligature'];
        yield ['coverage'];
    }

    public function testLaterFailuresBecomeAPapyrusException(): void
    {
        // Past the guard, straight to php-pdf, which parses GPOS only when first measuring.
        $font = new PhpPdfFont(new TtfFile(self::replace('GPOS', pack('n*', 1, 0, 0, 0, 0xFFFF))));

        $this->expectException(PapyrusException::class);
        $font->width('AV', 10);
    }

    private static function font(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3).'/resources/fonts/NotoSans-Regular.ttf');
    }

    /** @return array{int, int, int} Directory record, offset and length */
    private static function find(string $tag): array
    {
        $font = self::font();
        for ($record = 12; substr($font, $record, 4) !== $tag; $record += 16) {
        }
        /** @var array{offset: int, length: int} $entry */
        $entry = unpack('Noffset/Nlength', $font, $record + 8);

        return [$record, $entry['offset'], $entry['length']];
    }

    private static function table(string $tag): string
    {
        [, $offset, $length] = self::find($tag);

        return substr(self::font(), $offset, $length);
    }

    /** The bundled font with one table swapped for other bytes, appended at the end. */
    private static function replace(string $tag, string $data, ?string $font = null): string
    {
        $font ??= self::font();

        return substr_replace($font, pack('NN', strlen($font), strlen($data)), self::find($tag)[0] + 8, 8).$data;
    }
}
