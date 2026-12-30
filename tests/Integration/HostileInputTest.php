<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Limits;
use Papyrus\Papyrus;
use Papyrus\PapyrusException;
use Papyrus\PdfResult;
use Papyrus\Text\Clusters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Input that once ran out of memory or time ends in a render or a PapyrusException. */
final class HostileInputTest extends TestCase
{
    public function testLongTextIsCutIntoChunksBetweenClusters(): void
    {
        foreach ([str_repeat('abcde ', 3000), str_repeat('ক্ষি', 3000), 'a'.str_repeat("\u{301}", 9000)] as $text) {
            $chunks = iterator_to_array(Clusters::chunks($text), false);

            self::assertSame($text, implode('', $chunks));
            self::assertGreaterThan(1, count($chunks));
            foreach ($chunks as $chunk) {
                self::assertLessThanOrEqual(8200, strlen($chunk));
            }
        }
        foreach (iterator_to_array(Clusters::chunks(str_repeat('ক্ষি', 3000)), false) as $chunk) {
            self::assertStringStartsWith('ক', $chunk);
        }
    }

    public function testAVeryLongWordRenders(): void
    {
        $result = Papyrus::html('<p style="letter-spacing: 1px">'.str_repeat('a', 30_000).' '.str_repeat('বাংলা', 1000))->render();

        self::assertSame(1, $result->pageCount());
    }

    public function testFontFacesAreCapped(): void
    {
        $directory = dirname(__DIR__, 2).'/resources/fonts';
        $css = '';
        for ($i = 0; $i < 5; $i++) {
            $css .= "@font-face { font-family: f$i; src: url(NotoSans-Regular.ttf) }";
        }
        $result = Papyrus::html("<style>$css</style><p style='font-family: f4'>x", $directory)
            ->limits(new Limits(maxFontFaces: 3))->render();

        self::assertWarns('maxFontFaces', $result);

        $css .= '@font-face { font-family: g; src: url(NotoSans-Bold.ttf) }';
        $result = Papyrus::html("<style>$css</style><p>x", $directory)->limits(new Limits(maxFontBytes: 600_000))->render();

        self::assertWarns('maxFontBytes', $result);
    }

    public function testGeneratedMarginAndBookmarkTextIsCapped(): void
    {
        $long = str_repeat('word ', 1000);
        $html = "<style>p::before { content: \"$long\" } @page { @top-center { content: \"$long\" } }</style>"
            ."<h1>$long</h1><p></p><p></p><p></p><h2>$long</h2>";
        $result = Papyrus::html($html)
            ->limits(new Limits(maxGeneratedContent: 6000, maxMarginContent: 100, maxBookmarkBytes: 1500))->render();

        foreach (['maxGeneratedContent', 'maxMarginContent', 'maxBookmarkBytes', 'very long heading'] as $warning) {
            self::assertWarns($warning, $result);
        }
    }

    public function testManyLinksWithoutSpacesAreQuick(): void
    {
        $start = hrtime(true);
        Papyrus::html('<p>'.str_repeat('<a href="https://example.com/"><b>x</b></a>', 8000))->render();

        self::assertLessThan(10.0, (hrtime(true) - $start) / 1e9);
    }

    public function testEmptyBlocksAreNotScannedAgainOnEveryPage(): void
    {
        $start = hrtime(true);
        $html = str_repeat('<p style="break-after: page">x</p>', 500).str_repeat('<div></div>', 20_000);
        $result = Papyrus::html($html)->render();

        self::assertSame(501, $result->pageCount());
        self::assertLessThan(10.0, (hrtime(true) - $start) / 1e9);
    }

    public function testVarUseIsCharged(): void
    {
        $css = 'b { --a: '.str_repeat('1px ', 100).'; margin: var(--a) var(--a) }';
        $elements = array_map(static fn (int $i): string => "<b style=\"top: {$i}px\">x</b>", range(1, 200));
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('maxVariableCost');

        Papyrus::html("<style>$css</style>".implode('', $elements))
            ->limits(new Limits(maxVariableCost: 1000))->render();
    }

    public function testTheDeadlineStopsWorkBeforeTheFirstPage(): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('maxSeconds');

        Papyrus::html(str_repeat('<p>x</p>', 100))->limits(new Limits(maxSeconds: 1e-9))->render();
    }

    public function testRunningOutOfMemoryIsAnException(): void
    {
        $before = (string) ini_get('memory_limit');
        gc_collect_cycles();
        gc_mem_caches();
        ini_set('memory_limit', (string) (memory_get_usage(true) + 40 * 1024 * 1024));
        try {
            Papyrus::html(str_repeat('<p>x</p>', 90_000))->render();
            self::fail('Expected an exception');
        } catch (PapyrusException $error) {
            self::assertStringContainsString('memory_limit', $error->getMessage());
        } finally {
            gc_collect_cycles();
            ini_set('memory_limit', $before);
        }
    }

    private static function assertWarns(string $part, PdfResult $result): void
    {
        self::assertStringContainsString($part, implode("\n", $result->warnings()));
    }

    public function testRenderingStopsBeforePhpsOwnTimeLimit(): void
    {
        $before = ini_get('max_execution_time');
        set_time_limit(1);
        try {
            \Papyrus\Budget::run(120, static function (): void {
                $start = hrtime(true);
                // Sleeping does not count towards PHP's own limit, so the test cannot be killed.
                while (hrtime(true) - $start < 3e9) {
                    usleep(20_000);
                    \Papyrus\Budget::check();
                }
            });
            self::fail('The render went on.');
        } catch (\Papyrus\PapyrusException $error) {
            self::assertStringContainsString('0.9 seconds', $error->getMessage());
        } finally {
            set_time_limit((int) $before);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function growingPercentages(): iterable
    {
        yield 'heights' => ['height:900000%'];
        yield 'widths' => ['width:900000%'];
        yield 'margins and padding' => ['width:900000%;margin-left:-900000%;padding:900000%'];
    }

    /** Each level is thousands of times as large as the one around it. PHP 8.5 warns when INF or NAN is written. */
    #[DataProvider('growingPercentages')]
    public function testNestedPercentagesStayFinite(string $style): void
    {
        $image = '<img style="width:50%;height:50%" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=">';
        $html = '<div style="height:900000px">'.str_repeat("<div style='$style'>", 90).$image.'<barcode type="qr" value="x" style="height:50%"></barcode>'.str_repeat('</div>', 90).'</div>';
        $errors = [];
        set_error_handler(static function (int $level, string $message) use (&$errors): bool {
            $errors[$message] = true;

            return true;
        });
        try {
            Papyrus::html($html)->render();
        } finally {
            restore_error_handler();
        }

        self::assertSame([], array_keys($errors));
    }

    /** @return iterable<string, array{string}> */
    public static function hugeSizes(): iterable
    {
        yield 'box' => ['width:1e10px;background:red'];
        yield 'border' => ['width:1e38px;border:1px dashed blue'];
        yield 'shadow' => ['box-shadow:1e10px 0 5px red'];
        yield 'gradient' => ['width:1e10px;background:linear-gradient(red,blue)'];
        yield 'transform' => ['transform:translate(1e10px);background:red'];
        yield 'text' => ['font-size:1e10px'];
        yield 'link in a wide line' => ['width:1e10px;text-align:right'];
    }

    /** PDF/A allows no whole number above 2147483647. */
    #[DataProvider('hugeSizes')]
    public function testNumbersInThePdfHaveALimit(string $style): void
    {
        $pdf = Papyrus::html("<div id=\"a\" style=\"height:20px;$style\">a <a href=\"#a\">b</a></div>")->render()->bytes();
        $text = (string) preg_replace_callback('~stream\n(.*?)\nendstream~s', static fn (array $match): string => (string) @gzuncompress($match[1]), $pdf);
        // Glyphs, dates and other strings are no numbers.
        $text = (string) preg_replace('~<[0-9A-Fa-f]*>|\([^)]*\)~', '', $text);
        preg_match_all('~(?<![\w.])\d{10,}~', $text, $large);

        self::assertTrue(str_contains($text, " Tf\n"));
        self::assertSame([], array_values(array_filter($large[0], static fn (string $number): bool => (float) $number > 2147483647)));
    }
}
