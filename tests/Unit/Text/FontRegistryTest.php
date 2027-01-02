<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Text;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Pdf\PhpPdfFont;
use Papyrus\Tests\CpuTime;
use Papyrus\Text\Font;
use Papyrus\Text\FontRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FontRegistryTest extends TestCase
{
    private Warnings $warnings;

    /** @var list<string> */
    private array $opened = [];

    private FontRegistry $registry;

    protected function setUp(): void
    {
        $this->warnings = new Warnings();
        $this->opened = [];
        $this->registry = new FontRegistry($this->warnings, function (string $source, bool $isBytes): Font {
            $this->opened[] = $isBytes ? 'bytes' : basename($source);

            return PhpPdfFont::load($source, $isBytes);
        });
    }

    public function testFontsAreOpenedOnlyWhenUsed(): void
    {
        self::assertSame([], $this->opened);
        $this->registry->runs('Hello', ['sans-serif'], 400, false);
        $this->registry->runs('World', ['Arial'], 400, false);
        self::assertSame(['NotoSans-Regular.ttf'], $this->opened);
    }

    public function testGenericNamesAndUnknownFamilies(): void
    {
        $this->registry->primary(['Nope', '"Times New Roman"'], 700, true);
        self::assertSame(['NotoSerif-BoldItalic.ttf'], $this->opened);
        self::assertSame([], $this->warnings->all());

        $this->registry->primary(['Nope'], 400, false);
        self::assertSame(['Unknown font family: Nope'], $this->warnings->all());
    }

    public function testMonospaceNamesUseTheBundledMonoFamily(): void
    {
        $this->registry->runs('a', ['monospace'], 400, false);
        $this->registry->runs('b', ['Courier New', 'Consolas'], 400, false);
        $this->registry->runs('c', ['Menlo'], 700, false);
        self::assertSame(['NotoSansMono-Regular.ttf', 'NotoSansMono-Bold.ttf'], $this->opened);
        self::assertSame([], $this->warnings->all());
    }

    public function testItalicMonoFallsBackToUprightWithoutWarning(): void
    {
        $this->registry->primary(['monospace'], 400, true);
        self::assertSame(['NotoSansMono-Regular.ttf'], $this->opened);
        self::assertSame([], $this->warnings->all());
    }

    /** @param list<int> $available */
    #[DataProvider('weights')]
    public function testWeightMatching(int $desired, array $available, int $expected): void
    {
        $chosen = 0;
        $registry = new FontRegistry($this->warnings, static function (string $source) use (&$chosen): Font {
            $chosen = (int) $source;

            return PhpPdfFont::load(dirname(__DIR__, 3).'/resources/fonts/NotoSans-Regular.ttf');
        });
        foreach ($available as $weight) {
            $registry->addFile('Test', (string) $weight, $weight);
        }
        $registry->primary(['test'], $desired, true);
        self::assertSame($expected, $chosen);
    }

    /** @return iterable<array{int, list<int>, int}> */
    public static function weights(): iterable
    {
        yield [400, [300, 500, 700], 500];
        yield [500, [400, 600], 400];
        yield [400, [300, 600], 300];
        yield [450, [400, 500], 500];
        yield [300, [200, 400], 200];
        yield [100, [200, 400], 200];
        yield [600, [500, 700, 900], 700];
        yield [900, [400, 700], 700];
    }

    public function testFallbackKeepsMarksWithTheirBase(): void
    {
        $limited = new class implements Font {
            public function width(string $text, float $size, string $language = ''): float
            {
                return 0;
            }

            public function letters(string $text, string $language = ''): int
            {
                return mb_strlen($text);
            }

            public function ascent(float $size): float
            {
                return 0;
            }

            public function descent(float $size): float
            {
                return 0;
            }

            public function lineGap(float $size): float
            {
                return 0;
            }

            public function supports(string $text): bool
            {
                return preg_match('/^[a-z ]*$/u', $text) === 1;
            }
        };
        $registry = new FontRegistry($this->warnings, static fn (string $source, bool $isBytes): Font => $source === 'latin'
            ? $limited
            : PhpPdfFont::load($source, $isBytes));
        $registry->addFile('Latin', 'latin');

        $text = "ab e\u{0301}f";
        $runs = $registry->runs($text, ['latin'], 400, false);

        self::assertSame(['ab ', "e\u{0301}", 'f'], array_column($runs, 'text'));
        self::assertSame($text, implode('', array_column($runs, 'text')));
        self::assertSame([], $this->warnings->all());
    }

    public function testMissingCharactersGiveOneWarning(): void
    {
        $runs = $this->registry->runs("a\u{4E2D}\u{6587}", ['serif'], 400, false);
        self::assertSame("a\u{4E2D}\u{6587}", implode('', array_column($runs, 'text')));
        self::assertSame(['No font has a glyph for U+4E2D, U+6587'], $this->warnings->all());
    }

    public function testMissingSpaceNeedsNoWarning(): void
    {
        $runs = $this->registry->runs("a\u{3000}b", ['serif'], 400, false);
        self::assertSame("a\u{3000}b", implode('', array_column($runs, 'text')));
        self::assertSame([], $this->warnings->all());
    }

    public function testBytesAreHashedOnceNotForEveryCluster(): void
    {
        $bytes = (string) file_get_contents(dirname(__DIR__, 3).'/resources/fonts/NotoSans-Regular.ttf');
        $this->registry->addBytes('big', $bytes.str_repeat("\0", 8_000_000));
        $this->registry->primary(['big'], 400, false);

        $seconds = CpuTime::of(fn () => $this->registry->runs(str_repeat("a\u{4E2D}", 500), ['big'], 400, false));

        // Hashing 8 MB for each of the thousand clusters takes several times this.
        self::assertLessThan(0.4, $seconds);
    }

    public function testBytesAreNeverReadAsAPath(): void
    {
        $this->registry->addBytes('Evil', dirname(__DIR__, 3).'/resources/fonts/NotoSerif-Regular.ttf');
        $this->registry->primary(['evil'], 400, false);
        self::assertSame(['bytes', 'NotoSans-Regular.ttf'], $this->opened);
        self::assertCount(1, $this->warnings->all());
    }

    public function testLongFamilyNamesAreNotRemembered(): void
    {
        $name = str_repeat('n', 200_000);
        $this->registry->primary([$name, 'serif'], 1, false);
        $before = memory_get_usage();
        for ($weight = 2; $weight <= 200; $weight++) {
            $this->registry->primary([$name, 'serif'], $weight, false);
        }

        self::assertLessThan(1_000_000, memory_get_usage() - $before);
    }

    public function testAFontAddedLaterIsUsedAlthoughTheFamilyWasLookedUpBefore(): void
    {
        $sans = $this->registry->primary(['Noto Sans'], 400, false);
        self::assertSame($sans, $this->registry->primary(['Noto Sans'], 400, false));
        $this->registry->addFile('Noto Sans', dirname(__DIR__, 3).'/resources/fonts/NotoSerif-Regular.ttf');

        self::assertNotSame($sans, $this->registry->primary(['Noto Sans'], 400, false));
        self::assertNotSame($sans, $this->registry->runs('Text', ['Noto Sans'], 400, false)[0]['font']);
    }

    public function testAddedBytesReplaceTheBundledFamily(): void
    {
        $bytes = (string) file_get_contents(dirname(__DIR__, 3).'/resources/fonts/NotoSerif-Regular.ttf');
        $this->registry->addBytes('Noto Sans', $bytes);
        $this->registry->primary(['sans-serif'], 700, false);
        self::assertSame(['bytes'], $this->opened);
    }

    public function testADandaIsDrawnInTheFontOfTheLettersBeforeIt(): void
    {
        $font = function (string $text, string $before = ''): Font {
            $runs = $this->registry->runs($text, ['sans-serif'], 400, false, $before);

            return $runs[count($runs) - 1]['font'];
        };
        $devanagari = $font('हिन्दी।');
        $bangla = $font('বাংলা');

        self::assertSame(['NotoSans-Regular.ttf', 'NotoSansBengali-Regular.ttf', 'NotoSansDevanagari-Regular.ttf'], $this->opened);
        self::assertNotSame($devanagari, $bangla);
        self::assertSame($devanagari, $font('हिन्दी'));
        self::assertSame($bangla, $font('বাংলা কি हि বাংলা। ॥'));
        self::assertSame($devanagari, $font(' ॥', 'ह'));
        // Earlier calls change nothing.
        self::assertSame($bangla, $font('।'));
    }
}
