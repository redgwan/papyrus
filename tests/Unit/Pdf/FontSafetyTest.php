<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Pdf;

use Papyrus\Asset\AssetLoader;
use Papyrus\Budget;
use Papyrus\Css\Parser;
use Papyrus\Css\StyleSheet;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Html\FontFaces;
use Papyrus\Limits;
use Papyrus\PapyrusException;
use Papyrus\Pdf\Engine\Font\Ttf\CffSubsetter;
use Papyrus\Pdf\Engine\Font\Ttf\TtfFile;
use Papyrus\Pdf\FontCollection;
use Papyrus\Pdf\FontGuard;
use Papyrus\Pdf\PhpPdfFont;
use Papyrus\Text\FontRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Fonts built to take more time or memory than they are worth. */
final class FontSafetyTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../fixtures/cjk/';

    /** @return iterable<string, array{list<string>, list<string>}> */
    public static function longSubroutines(): iterable
    {
        yield 'global' => [[str_repeat("\x0B", 65_536)], []];
        yield 'local' => [[], [str_repeat("\x0B", 65_536)]];
    }

    /**
     * @param list<string> $global
     * @param list<string> $local
     */
    #[DataProvider('longSubroutines')]
    public function testSubroutineLongerThanACharstringIsRefused(array $global, array $local): void
    {
        $this->expectExceptionMessage('subroutine too long');

        FontGuard::check(self::font("\x0E", $global, $local));
    }

    public function testWalkingOneLongGlyphLooksAtTheTime(): void
    {
        // Each subroutine calls the next one many times over.
        $calls = static fn (int $number): string => str_repeat(pack('C', $number - 107 + 139)."\x1D", 200);
        $font = new TtfFile(self::font($calls(0), [$calls(1), $calls(2), $calls(3), "\x0B"], []));

        $this->expectException(PapyrusException::class);

        Budget::run(0.05, static fn () => (new CffSubsetter)->subset($font, [1]));
    }

    public function testSubroutineThatCallsItselfIsFollowedNoFurther(): void
    {
        $font = new TtfFile(self::font("\x20\x1D\x0E", ["\x20\x1D\x0B"], []));

        self::assertNotNull((new CffSubsetter)->subset($font, [1]));
    }

    /** A face far larger than memory allows must be refused before it is built. */
    public function testLargeFaceEndsInAWarningNotAFatalError(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'ttc');
        $script = <<<'PHP'
            require $argv[1];
            [$file, $fixture] = [$argv[2], $argv[3]];
            // The fixture's first face with one table of 60 MB more, written without holding it.
            $face = Papyrus\Pdf\FontCollection::extract(file_get_contents($fixture));
            $count = unpack('n', $face, 4)[1];
            $start = 16 + 12 + 16 * ($count + 1);
            $records = '';
            $tables = '';
            for ($i = 0; $i < $count; $i++) {
                [, $sum, $offset, $length] = unpack('N3', $face, 12 + 16 * $i + 4) + [0, 0, 0, 0];
                $records .= substr($face, 12 + 16 * $i, 4).pack('NNN', 0, $start + strlen($tables), $length);
                $tables .= str_pad(substr($face, $offset, $length), ($length + 3) & ~3, "\0");
            }
            $large = 60_000_000;
            $records .= 'zzzz'.pack('NNN', 0, $start + strlen($tables), $large);
            $handle = fopen($file, 'wb');
            fwrite($handle, 'ttcf'.pack('NNN', 0x10000, 1, 16).substr($face, 0, 4).pack('nnnn', $count + 1, 0, 0, 0).$records.$tables);
            ftruncate($handle, $start + strlen($tables) + $large);
            fclose($handle);
            unset($face, $tables);

            $result = (new Papyrus\Document('<p style="font-family: a">中</p>'))->font('a', $file)->render();
            echo implode("\n", $result->warnings());
            PHP;
        $process = proc_open(
            [PHP_BINARY, '-d', 'memory_limit=128M', '-r', $script, '--', dirname(__DIR__, 3).'/vendor/autoload.php', $file, self::FIXTURES.'NotoSansCJK-sample.ttc'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
        $status = proc_close($process);
        unlink($file);

        self::assertSame(0, $status, $output);
        self::assertStringContainsString('would take too much memory', $output);
    }

    public function testFaceIsMeasuredBeforeItIsBuilt(): void
    {
        $sizes = [];
        $font = FontCollection::extractFile(self::FIXTURES.'NotoSansCJK-sample.ttc', 1, static function (int $size) use (&$sizes): void {
            $sizes[] = $size;
        });

        self::assertSame([strlen($font)], $sizes);
        self::assertSame(FontCollection::extract((string) file_get_contents(self::FIXTURES.'NotoSansCJK-sample.ttc'), 1), $font);
    }

    public function testFaceNameInAMessageHasNoControlCharacters(): void
    {
        try {
            FontCollection::extractFile(self::FIXTURES.'NotoSansCJK-sample.ttc', "x\x1B[31m\r\ny");
            self::fail('No exception.');
        } catch (\RuntimeException $error) {
            self::assertDoesNotMatchRegularExpression('/\p{Cc}/u', $error->getMessage());
        }
    }

    public function testFontFileIsReadOnceHoweverItsUrlIsSpelled(): void
    {
        $directory = sys_get_temp_dir().'/papyrus-faces-'.getmypid();
        mkdir($directory);
        copy(self::FIXTURES.'Inter-sample.otf', "$directory/a.otf");
        $warnings = new Warnings();
        $limits = new Limits(maxAssetBytes: 100_000);
        $sheet = new StyleSheet();
        $parse = static function (string $url) use ($sheet, $warnings, $limits): void {
            (new Parser($warnings, $limits))->parse("@font-face { font-family: a; src: url($url) }", $sheet);
        };
        $fonts = new FontRegistry($warnings, static fn (string $source, bool $isBytes): PhpPdfFont => PhpPdfFont::load($source, $isBytes));
        $faces = new FontFaces($sheet, new AssetLoader($directory, $limits, $warnings), $fonts, $warnings, $limits);
        try {
            $parse('a.otf?1');
            $faces->register();
            // A second reading would find the file too large.
            file_put_contents("$directory/a.otf", str_repeat('x', 200_000));
            $parse('a.otf?2');
            $faces->register();
        } finally {
            unlink("$directory/a.otf");
            rmdir($directory);
        }

        self::assertSame([], $warnings->all());
    }

    public function testFontFileOverTheLimitOfFontsIsNotRead(): void
    {
        $warnings = new Warnings();
        $limits = new Limits(maxAssetBytes: 100, maxFontBytes: 100);
        $sheet = new StyleSheet();
        (new Parser($warnings, $limits))->parse('@font-face { font-family: a; src: url(Inter-sample.otf) }', $sheet);
        $fonts = new FontRegistry($warnings, static fn (string $source, bool $isBytes): PhpPdfFont => PhpPdfFont::load($source, $isBytes));

        (new FontFaces($sheet, new AssetLoader(self::FIXTURES, $limits, $warnings), $fonts, $warnings, $limits))->register();

        self::assertStringContainsString('maxFontBytes', implode("\n", $warnings->all()));
        self::assertStringNotContainsString('maxAssetBytes', implode("\n", $warnings->all()));
    }

    /**
     * The name-keyed sample with a CFF table of its own: one glyph drawn by $glyph, the rest empty.
     *
     * @param list<string> $global
     * @param list<string> $local
     */
    private static function font(string $glyph, array $global, array $local): string
    {
        $font = (string) file_get_contents(self::FIXTURES.'Inter-sample.otf');
        $record = null;
        /** @var array{1: int} $tables */
        $tables = unpack('n', $font, 4);
        for ($i = 0; $i < $tables[1]; $i++) {
            if (substr($font, 12 + 16 * $i, 4) === 'CFF ') {
                $record = 12 + 16 * $i;
            }
        }
        $glyphs = ["\x0E", $glyph];
        for ($i = (new TtfFile($font))->numGlyphs(); count($glyphs) < $i;) {
            $glyphs[] = "\x0E";
        }

        $number = static fn (int $value): string => "\x1D".pack('N', $value);
        $header = "\x01\x00\x04\x04".self::index(['Test']);
        $rest = self::index([]).self::index($global);
        $charStrings = self::index($glyphs);
        $private = $local === [] ? '' : $number(6).chr(19);
        // A Top DICT of fixed length: CharStrings, then Private.
        $top = static fn (int $at): string => self::index([
            $number($at).chr(17).$number(strlen($private)).$number($at + strlen($charStrings)).chr(18),
        ]);
        $start = strlen($header) + strlen($top(0)) + strlen($rest);
        $cff = $header.$top($start).$rest.$charStrings.$private.($local === [] ? '' : self::index($local));

        return substr_replace($font, pack('NN', strlen($font), strlen($cff)), (int) $record + 8, 8).$cff;
    }

    /** @param list<string> $items */
    private static function index(array $items): string
    {
        if ($items === []) {
            return "\0\0";
        }
        $offsets = pack('N', $offset = 1);
        foreach ($items as $item) {
            $offsets .= pack('N', $offset += strlen($item));
        }

        return pack('nC', count($items), 4).$offsets.implode('', $items);
    }
}
