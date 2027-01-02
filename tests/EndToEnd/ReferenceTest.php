<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use PHPUnit\Framework\TestCase;

/**
 * Positions that follow from the CSS alone. A word's box from pdftotext reaches from the
 * font's ascender to its descender, so its middle is the middle of its line box.
 */
final class ReferenceTest extends TestCase
{
    private const float MM = 72 / 25.4;

    /** Ascender and descender of the bundled Noto Sans, per unit of font size */
    private const float ASCENDER = 1.069;

    private const float DESCENDER = 0.293;

    /** @var array<string, list<array{width: float, height: float, words: list<array{text: string, x0: float, y0: float, x1: float, y1: float}>}>> */
    private static array $pages = [];

    protected function setUp(): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
    }

    public function testInvoice(): void
    {
        $title = self::word('invoice', 1, 'Invoice');
        // 22pt text in a line of 1.4: the half-leading is above the ascender.
        $baseline = 20 * self::MM + (1.4 - self::ASCENDER - self::DESCENDER) * 22 / 2 + self::ASCENDER * 22;
        self::assertNear($baseline, $title['y0'] + self::ASCENDER * 22);
        self::assertNear(18 * self::MM, $title['x0']);
        self::assertNear((210 - 18) * self::MM, self::word('invoice', 1, '2025')['x1']);

        $footer = self::word('invoice', 1, 'Page');
        self::assertNear((297 - 10) * self::MM, self::middle($footer));
        self::assertNear(105 * self::MM, ($footer['x0'] + self::word('invoice', 1, '1', 1)['x1']) / 2);
    }

    public function testLetter(): void
    {
        self::assertNear(22 * self::MM, self::word('letter', 1, 'Dear')['x0']);
        self::assertNear((210 - 22) * self::MM, self::word('letter', 1, '2025')['x1']);
        // Below the top margin, the letterhead at its 664:90 ratio and its 14pt margin.
        $date = 15 * self::MM + 166 * self::MM * 90 / 664 + 14 + 16.5 / 2;
        self::assertNear($date, self::middle(self::word('letter', 1, 'February')));
        self::assertNear($date + 16.5 + 9, self::middle(self::word('letter', 1, 'Dear')));
        // A footer of one 9pt line with margins of 1em, ending halfway down the bottom margin.
        $footer = (297 - 14) * self::MM - (9 + 9 * 1.362 + 9) / 2;
        self::assertNear($footer, self::middle(self::word('letter', 1, 'Rowan')));
        self::assertNear($footer, self::middle(self::word('letter', 2, 'Rowan')));
    }

    public function testReportMirrorsItsMargins(): void
    {
        // Page 1 is a right page.
        self::assertNear(20 * self::MM, self::word('report', 1, 'Contents')['x0']);
        self::assertNear(14 * self::MM, self::word('report', 2, 'Method')['x0']);
        self::assertNear(20 * self::MM, self::word('report', 3, 'Findings')['x0']);
        self::assertNear((148 - 14) * self::MM, self::word('report', 1, '5')['x1']);
        self::assertNear(14 * self::MM, self::word('report', 2, '2')['x0']);
        self::assertNear((210 - 9) * self::MM, self::middle(self::word('report', 2, '2')));
    }

    public function testReportHeadingsAndHeader(): void
    {
        self::assertNear(18 * self::MM + 18 * 1.45 / 2, self::middle(self::word('report', 2, 'Method')));
        $header = self::word('report', 2, 'River');
        self::assertNear(9 * self::MM, self::middle($header));
        self::assertNear((14 + (148 - 14 - 20) / 2) * self::MM, ($header['x0'] + self::word('report', 2, '2024')['x1']) / 2);
        self::assertNotContains('2024', array_column(array_filter(
            self::pages('report')[0]['words'],
            static fn (array $word): bool => $word['y1'] < 18 * self::MM,
        ), 'text'), 'the first page has no header');
    }

    public function testMultilingual(): void
    {
        $title = self::word('multilingual', 1, 'Ελληνικά:');
        self::assertNear(20 * self::MM, $title['x0']);
        self::assertNear(20 * self::MM + 14 + 16 * 1.5 / 2, self::middle($title));
        // A margin after a forced break is kept.
        self::assertNear(20 * self::MM + 14 + 16 * 1.5 / 2, self::middle(self::word('multilingual', 2, 'Polski:')));
        self::assertNear((297 - 10) * self::MM, self::middle(self::word('multilingual', 2, '2')));
    }

    public function testFeatures(): void
    {
        self::assertNear(16 * self::MM, self::word('features', 1, 'CSS')['x0']);
        self::assertNear(16 * self::MM + 18 * 1.4 / 2, self::middle(self::word('features', 1, 'CSS')));
        // 1px border and 8px padding inside the content edge.
        self::assertNear(16 * self::MM + 9 * 0.75, self::word('features', 1, 'Variables')['x0']);
        // The flagged card has a 6px left border.
        self::assertNear(16 * self::MM + 14 * 0.75, self::word('features', 1, 'Layers')['x0']);
        self::assertNear(8 * self::MM, self::middle(self::word('features', 2, 'Features')));
        self::assertNear((148 - 16) * self::MM, self::word('features', 2, 'b')['x1']);
    }

    private static function assertNear(float $expected, float $actual): void
    {
        self::assertEqualsWithDelta($expected, $actual, 0.5);
    }

    /** @param array{y0: float, y1: float} $word */
    private static function middle(array $word): float
    {
        return ($word['y0'] + $word['y1']) / 2;
    }

    /** @return list<array{width: float, height: float, words: list<array{text: string, x0: float, y0: float, x1: float, y1: float}>}> */
    private static function pages(string $fixture): array
    {
        return self::$pages[$fixture] ??= PdfInspector::pages(Fixtures::document($fixture)->render()->bytes());
    }

    /**
     * @param  int  $skip  earlier words with the same text
     * @return array{text: string, x0: float, y0: float, x1: float, y1: float}
     */
    private static function word(string $fixture, int $page, string $text, int $skip = 0): array
    {
        foreach (self::pages($fixture)[$page - 1]['words'] as $word) {
            if ($word['text'] === $text && $skip-- === 0) {
                return $word;
            }
        }
        self::fail("No word \"$text\" on page $page of $fixture");
    }
}
