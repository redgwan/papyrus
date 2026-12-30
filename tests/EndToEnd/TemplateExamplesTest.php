<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Papyrus;
use Papyrus\PdfResult;
use PHPUnit\Framework\TestCase;

/** The sample invoice, report and book of examples/, checked for warnings, pages, repeated headers and text. */
final class TemplateExamplesTest extends TestCase
{
    private const string EXAMPLES = __DIR__.'/../../examples';

    public function testInvoiceRendersWithoutWarningsOnTwoPages(): void
    {
        $result = self::rendered('invoice');

        self::assertSame([], $result->warnings());
        self::assertSame(2, $result->pageCount());
        self::assertCount(2, PdfInspector::contents($result->bytes()));
        self::assertSame('', self::check($result));
    }

    public function testInvoiceHasItsTextOnTheRightPagesAndARepeatedHeader(): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
        $pages = self::pageTexts(self::rendered('invoice'));

        self::assertCount(2, $pages);
        self::assertStringContainsString('Invoice INV-2026-0042', $pages[0]);
        self::assertStringContainsString('Sample Customer Ltd', $pages[0]);
        self::assertStringContainsString('Page 1 of 2', $pages[0]);
        self::assertStringContainsString('Page 2 of 2', $pages[1]);
        // The header row of the items table repeats at the top of the second page.
        self::assertStringContainsString('NO. DESCRIPTION QTY UNIT PRICE (GBP) AMOUNT (GBP)', $pages[0]);
        self::assertStringContainsString('NO. DESCRIPTION QTY UNIT PRICE (GBP) AMOUNT (GBP)', $pages[1]);
        self::assertStringContainsString('Support, second line, per hour', $pages[1]);
        // Totals, bank details and terms are kept together on the second page.
        foreach (['Subtotal 26,606.00', 'VAT at 20 % 5,321.20', 'Total 31,927.20', 'Amount due 31,427.20',
            'IBAN GB00 0000 0000 0000 0000 00', 'Payment reference INV-2026-0042', 'Terms.'] as $text) {
            self::assertStringContainsString($text, $pages[1], $text);
        }
    }

    public function testBookHasContentsWithPageNumbersAndRunningHeaders(): void
    {
        $result = self::rendered('book');
        self::assertSame([], $result->warnings());
        self::assertSame(8, $result->pageCount());
        self::assertSame('', self::check($result));
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
        $pages = self::pageTexts($result);

        foreach (['The Last Boat 4', 'A Light Too Many 6', 'Morning 8'] as $line) {
            self::assertStringContainsString($line, $pages[2]);
        }
        // The chapter's title is its heading on the first page, and stands in the header of the next.
        self::assertStringStartsWith('The Last Boat Every evening', $pages[3]);
        self::assertSame(1, substr_count($pages[3], 'The Last Boat'));
        self::assertStringEndsWith('The Last Boat 5', trim($pages[4]));
        self::assertStringEndsWith('A Light Too Many 7', trim($pages[6]));
        self::assertStringNotContainsString('1', $pages[0]);
    }

    public function testReportRendersWithoutWarningsOnSevenPages(): void
    {
        $result = self::rendered('report');

        self::assertSame([], $result->warnings());
        self::assertSame(7, $result->pageCount());
        self::assertCount(7, PdfInspector::contents($result->bytes()));
        self::assertSame('', self::check($result));
    }

    public function testReportHasTitlePageNumbersAndARepeatedTableHeader(): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
        $pages = self::pageTexts(self::rendered('report'));

        self::assertCount(7, $pages);
        // The title page has no running header or page number.
        self::assertStringContainsString('Example Ltd: Annual report 2026', $pages[0]);
        self::assertStringNotContainsString('Page 1 of 7', $pages[0]);
        foreach (range(2, 7) as $number) {
            self::assertStringContainsString("Page $number of 7", $pages[$number - 1]);
        }
        self::assertStringContainsString('1 Summary', $pages[1]);
        self::assertStringContainsString('5 Recommendations', $pages[6]);
        self::assertStringContainsString('Figure 1: Sample certificate design', $pages[6]);

        // The table runs over pages 3 to 6 with its header on each; its total is printed once, at the end.
        foreach (range(2, 5) as $index) {
            self::assertStringContainsString('Month Region Orders Revenue (GBP) Returns', $pages[$index], "page ".($index + 1));
        }
        self::assertStringContainsString('December Islands 252 15,876 11', $pages[5]);
        self::assertStringContainsString('Total, all regions 17,166 813,002 810', $pages[5]);
        foreach (range(0, 4) as $index) {
            self::assertStringNotContainsString('Total, all regions', $pages[$index]);
        }
    }

    public function testReportContainsAnImage(): void
    {
        $objects = PdfInspector::objects(self::rendered('report')->bytes());
        $images = array_filter($objects, static fn (array $object): bool => str_contains($object['dict'], '/Subtype /Image'));

        self::assertNotEmpty($images);
    }

    private static function rendered(string $name): PdfResult
    {
        return Papyrus::file(self::EXAMPLES."/$name.html")
            ->created(new \DateTimeImmutable('2026-12-28T00:00:00Z'))
            ->render();
    }

    private static function check(PdfResult $result): string
    {
        return PdfInspector::has('qpdf') ? PdfInspector::check($result->bytes()) : '';
    }

    /**
     * The words of each page joined by single spaces, from the top of the page down.
     *
     * @return list<string>
     */
    private static function pageTexts(PdfResult $result): array
    {
        return array_map(
            static fn (array $page): string => implode(' ', array_column($page['words'], 'text')),
            PdfInspector::pages($result->bytes()),
        );
    }
}
