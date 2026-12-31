<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Document;
use Papyrus\PdfResult;
use Papyrus\Tests\EndToEnd\PdfInspector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Arabic, Hebrew and mixed direction from HTML to PDF; the glyphs themselves are compared with HarfBuzz in the shaping tests. */
final class RightToLeftTest extends TestCase
{
    private static function render(string $body, string $css = ''): PdfResult
    {
        return (new Document("<style>@page{size:600px 400px;margin:20px} body{margin:0} p{margin:0} $css</style>$body"))
            ->created(new \DateTimeImmutable('2026-01-01T00:00:00Z'))->render();
    }

    /** @return array<string, array{x0: float, x1: float, y0: float}> by the word, in the order of the file */
    private static function words(string $body, string $css = ''): array
    {
        if (!PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
        $result = self::render($body, $css);
        self::assertSame([], $result->warnings());

        $words = [];
        foreach (PdfInspector::pages($result->bytes())[0]['words'] as $word) {
            // With -bbox, pdftotext gives the letters of right-to-left words in the order they are drawn.
            if (preg_match('/[\p{Hebrew}\p{Arabic}]/u', $word['text']) === 1) {
                $word['text'] = implode('', array_reverse(mb_str_split($word['text'])));
            }
            $words[$word['text']] = $word;
        }

        return $words;
    }

    /** @return list<string> What copying all of the text gives, word by word */
    private static function copied(PdfResult $result): array
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'rtl');
        file_put_contents($file, $result->bytes());
        $text = (string) shell_exec('pdftotext '.escapeshellarg($file).' -');
        unlink($file);

        return preg_split('/[\s\x{202A}-\x{202E}\x{200E}\x{200F}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** @return list<string> The words from left to right */
    private static function across(string $body, string $css = ''): array
    {
        $words = self::words($body, $css);
        uasort($words, static fn (array $a, array $b): int => $a['x0'] <=> $b['x0']);

        return array_map(strval(...), array_keys($words));
    }

    /** @return iterable<string, array{string}> */
    public static function sentences(): iterable
    {
        yield 'Arabic' => ['يولد جميع الناس متساوين في الكرامة'];
        yield 'Urdu' => ['تمام انسان آزاد اور برابر پیدا ہوئے ہیں'];
        yield 'Hebrew' => ['כל בני האדם נולדו בני חורין'];
    }

    #[Test]
    #[DataProvider('sentences')]
    public function copiedTextIsInLogicalOrder(string $sentence): void
    {
        if (!PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
        $result = self::render("<p dir=rtl>$sentence</p>");

        self::assertSame([], $result->warnings());
        self::assertSame(explode(' ', $sentence), self::copied($result));
    }

    #[Test]
    public function wordsAreShownFromRightToLeft(): void
    {
        // Words in the other direction keep their own order.
        self::assertSame(['שלוש', 'one', 'two', 'אחת'], self::across('<p dir=rtl>אחת one two שלוש</p>'));
        self::assertSame(['one', 'שתיים', 'אחת', 'two'], self::across('<p>one אחת שתיים two</p>'));
    }

    #[Test]
    public function aBoxSplitByReorderingKeepsEachWordInIt(): void
    {
        $across = self::across('<p dir=rtl>אלף <span style="border:2px solid;padding:0 9px">בית abc def גימל</span> דלת</p>');

        self::assertSame(['דלת', 'גימל', 'abc', 'def', 'בית', 'אלף'], $across);
    }

    #[Test]
    public function theStartIsOnTheRight(): void
    {
        $words = self::words('<p dir=rtl>אחת</p><p dir=rtl style="text-align:end">שתיים</p><p dir=rtl style="text-indent:50px">שלוש</p>');

        // The page is 450pt wide with margins of 15pt.
        self::assertEqualsWithDelta(435, $words['אחת']['x1'], 0.5);
        self::assertEqualsWithDelta(15, $words['שתיים']['x0'], 0.5);
        self::assertEqualsWithDelta(435 - 37.5, $words['שלוש']['x1'], 0.5);
    }

    #[Test]
    public function justifiedLinesFillTheWidth(): void
    {
        $words = self::words('<p dir=rtl style="text-align:justify;width:200px">אחת שתיים שלוש ארבע חמש שש שבע שמונה תשע עשר אחד שניים</p>');
        $first = array_filter($words, static fn (array $word): bool => $word['y0'] === $words['אחת']['y0']);

        self::assertEqualsWithDelta(15, min(array_column($first, 'x0') ?: [0.0]), 0.5);
        self::assertEqualsWithDelta(165, max(array_column($first, 'x1') ?: [0.0]), 0.5);
    }

    #[Test]
    public function tableColumnsAndListMarkersStartAtTheRight(): void
    {
        self::assertSame(['ג', 'ב', 'א'], self::across('<table dir=rtl><tr><td>א</td><td>ב</td><td>ג</td></tr></table>'));

        $words = self::words('<ol dir=rtl><li>אחת</li></ol>');
        self::assertGreaterThan($words['אחת']['x1'], $words['.1']['x0'] ?? $words['1.']['x0']);
        self::assertLessThan(435, $words['אחת']['x1']);
    }

    #[Test]
    public function dirAutoFollowsTheFirstStrongCharacter(): void
    {
        $words = self::words('<p dir=auto>§§ אחת</p><p dir=auto>¶¶ one שתיים</p>');

        self::assertEqualsWithDelta(435, $words['§§']['x1'], 0.5);
        self::assertEqualsWithDelta(15, $words['¶¶']['x0'], 0.5);
    }

    #[Test]
    public function arabicLettersJoinAcrossElementsOfOneFont(): void
    {
        $width = static function (string $body): float {
            $words = array_values(self::words($body));

            return max(array_column($words, 'x1') ?: [0.0]) - min(array_column($words, 'x0') ?: [0.0]);
        };

        // Only the kerning at the edges of the element is lost.
        self::assertEqualsWithDelta($width('<p>العربية</p>'), $width('<p>ال<span style="color:red">عر</span>بية</p>'), 0.5);
        self::assertGreaterThan($width('<p>العربية</p>') + 1, $width('<p>ال<span style="padding:0 5px">عر</span>بية</p>'));
    }
}
