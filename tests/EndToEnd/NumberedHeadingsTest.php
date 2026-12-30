<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\BookWord;
use Papyrus\Document;
use Papyrus\PageNumbering;
use Papyrus\Papyrus;
use Papyrus\PapyrusException;
use Papyrus\PdfResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Document::numberHeadings(), read back from the PDF. */
final class NumberedHeadingsTest extends TestCase
{
    #[Test]
    public function a_pattern_with_its_own_format_needs_no_language(): void
    {
        $result = \Papyrus\Papyrus::html('<h1 lang="sv">A</h1>')->language('bn')
            ->numberHeadings('h1', 'Kapitel {n}', format: 'upper-roman')->render();

        self::assertSame([], $result->warnings());
    }

    private const string PAGE = '<style>@page { size: 400px 600px; margin: 50px } body { margin: 0; font-size: 12px }'
        .' h1, h2, p { margin: 0; font-size: 12px; line-height: 20px }</style>';

    protected function setUp(): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
    }

    #[Test]
    public function banglaChaptersAndAppendicesAreNumberedAcrossSections(): void
    {
        $result = self::book('<section><h1>ভূমিকা</h1></section><section><h1>শেষ</h1></section><div class="a"><h1>তথ্য</h1></div><div class="a"><h1>ছক</h1></div>')
            ->numberHeadings('section > h1', BookWord::Chapter)->numberHeadings('.a > h1', BookWord::Appendix)->language('bn')->render();

        self::assertSame([], $result->warnings());
        self::assertSame(['অধ্যায় ১', 'ভূমিকা', 'অধ্যায় ২', 'শেষ', 'পরিশিষ্ট ক', 'তথ্য', 'পরিশিষ্ট খ', 'ছক'], self::lines($result));
    }

    #[Test]
    public function theLabelCanShareTheLineAndTakeTheLanguageOfTheElement(): void
    {
        $result = self::book('<div lang="en"><h2>One</h2></div><div lang="de"><h2>Zwei</h2></div><h2 class="l">Three</h2>')
            ->numberHeadings('div h2', BookWord::Chapter, inline: true)
            ->numberHeadings('.l', 'Lesson "{n}"', format: 'upper-roman', inline: true)->render();

        self::assertSame(['Chapter 1 One', 'Kapitel 2 Zwei', 'Lesson "I" Three'], self::lines($result));
    }

    #[Test]
    public function authorRulesStyleTheLabelAndRestartTheCounter(): void
    {
        $result = self::book('<style>.v { counter-reset: papyrus-chapter } .v h1::before { text-transform: uppercase } .x { counter-increment: papyrus-chapter 0 }</style>'
            .'<h1>a</h1><h1>b</h1><h1 class="x">still</h1><div class="v"><h1>c</h1></div>')
            ->numberHeadings('h1', BookWord::Chapter, language: 'en', inline: true)->render();

        self::assertSame(['Chapter 1 a', 'Chapter 2 b', 'Chapter 2 still', 'CHAPTER 1 c'], self::lines($result));
    }

    #[Test]
    public function contentsBookmarksStringsAndReferencesSeeTheLabel(): void
    {
        $css = '<style>h1 { string-set: title content(before) " " content() } @page { @top-center { content: string(title) } }'
            .' p a::after { content: target-text(attr(href), before) "|" target-counter(attr(href), papyrus-chapter, bengali) }</style>';
        $result = self::book($css.'<h1 id="one">ভূমিকা</h1><p><a href="#one">দেখুন </a></p>')
            ->numberHeadings('h1', BookWord::Chapter, language: 'bn')->tableOfContents(1)->render();
        $lines = self::lines($result);

        self::assertSame([], $result->warnings());
        self::assertContains('অধ্যায় ১ ভূমিকা', $lines);
        self::assertContains('দেখুন অধ্যায় ১ |১', $lines);
        self::assertSame('অধ্যায় ১ ভূমিকা', PdfInspector::outline($result->bytes())[0] ?? null);
    }

    #[Test]
    public function aRunningHeadingGetsTheNumberOfItsPlace(): void
    {
        $result = self::book('<style>h1.r { position: running(x) } @page { @top-center { content: element(x) } }</style><h1>Q</h1><h1 class="r">R</h1><p>p</p><h1>S</h1>')
            ->numberHeadings('h1', BookWord::Chapter, language: 'en', inline: true)->render();

        self::assertSame(['Chapter 2 R', 'Chapter 1 Q', 'p', 'Chapter 3 S'], self::lines($result));
    }

    #[Test]
    public function aPatternOfOnesOwnNeedsNoKnownLanguage(): void
    {
        $result = self::book('<h2>a</h2>')->numberHeadings('h2', 'Somo {n}', inline: true)->language('sw')->render();

        self::assertSame([], $result->warnings());
        self::assertSame(['Somo 1 a'], self::lines($result));
    }

    #[Test]
    public function anUnknownLangAttributeGivesWayToTheDocumentsLanguage(): void
    {
        $result = self::book('<h2 lang="sw">a</h2>')->numberHeadings('h2', BookWord::Chapter, inline: true)->language('en')->render();
        $html = Papyrus::html('<html lang="de">'.self::PAGE.'<h2 lang="sw">a</h2>')->numberHeadings('h2', BookWord::Chapter, inline: true)->render();

        self::assertStringContainsString('no words for the language "sw"', implode("\n", $result->warnings()));
        self::assertSame(['Chapter 1 a'], self::lines($result));
        self::assertSame(['Kapitel 1 a'], self::lines($html));
    }

    #[Test]
    public function sectionsStartAgainInEachChapter(): void
    {
        $result = self::book('<style>h1 { counter-reset: papyrus-section }</style><h1>a</h1><h2>b</h2><h2>c</h2><h1>d</h1><h2>e</h2>')
            ->numberHeadings('h2', BookWord::Section, language: 'en', inline: true)->render();

        self::assertSame(['a', 'Section 1 b', 'Section 2 c', 'd', 'Section 1 e'], self::lines($result));
    }

    #[Test]
    public function headingsAndPageNumberingWorkTogether(): void
    {
        $result = self::book('<style>@page { @bottom-center { content: counter(page) } }</style><h1>a</h1>')
            ->numberHeadings('h1', BookWord::Appendix, language: 'bn', inline: true)
            ->pageNumbering(PageNumbering::continuous('bengali-consonants'))->render();

        self::assertSame([], $result->warnings());
        self::assertSame(['পরিশিষ্ট ক a', 'ক'], self::lines($result));
    }

    #[Test]
    public function aSelectorWithoutAMatchWarnsAndTheSecondRenderIsTheSame(): void
    {
        $document = self::book('<h1>a</h1>')->numberHeadings('.none', BookWord::Part, language: 'en')
            ->numberHeadings('h1', BookWord::Part, language: 'en')->created(new \DateTimeImmutable('2026-01-01T00:00:00Z'));
        $result = $document->render();

        self::assertStringContainsString('nothing matches the selector ".none"', implode("\n", $result->warnings()));
        self::assertSame($result->bytes(), $document->render()->bytes());
    }

    /** @return iterable<string, array{\Closure(Document): mixed, string}> */
    public static function mistakes(): iterable
    {
        yield 'selector' => [static fn (Document $d): Document => $d->numberHeadings('h1::before', BookWord::Part), 'invalid or not supported'];
        yield 'word' => [static fn (Document $d): Document => $d->numberHeadings('h1', BookWord::Index), 'takes no number'];
        yield 'pattern' => [static fn (Document $d): Document => $d->numberHeadings('h1', 'Lesson'), '"{n}" once'];
        yield 'format' => [static fn (Document $d): Document => $d->numberHeadings('h1', BookWord::Part, format: 'klingon'), 'Unknown number format'];
        yield 'language' => [static fn (Document $d): Document => $d->numberHeadings('h1', BookWord::Part, language: 'xx'), 'Unknown language'];
        yield 'language of the element' => [static fn (Document $d): PdfResult => $d->numberHeadings('h1', BookWord::Part)->language('xx')->render(), 'Unknown language'];
        yield 'no words for any language known' => [static fn (Document $d): PdfResult => Papyrus::html('<h1 lang="sw">a</h1>')->numberHeadings('h1', BookWord::Part)->render(), 'Unknown language'];
        yield 'no language' => [static fn (Document $d): PdfResult => $d->numberHeadings('h1', BookWord::Part)->render(), 'needs a language'];
    }

    /** @param \Closure(Document): mixed $call */
    #[Test]
    #[DataProvider('mistakes')]
    public function mistakesAreExceptions(\Closure $call, string $message): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage($message);

        $call(Papyrus::html('<h1>a</h1>'));
    }

    private static function book(string $body): Document
    {
        return Papyrus::html(self::PAGE.$body);
    }

    /** @return list<string> */
    private static function lines(PdfResult $result): array
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'papyrus');
        file_put_contents($file, $result->bytes());
        $text = (string) shell_exec('pdftotext -layout '.escapeshellarg($file).' -');
        unlink($file);

        return array_values(array_filter(array_map(
            static fn (string $line): string => (string) preg_replace('/\s+/u', ' ', trim($line)),
            explode("\n", str_replace("\f", '', $text)),
        ), static fn (string $line): bool => $line !== ''));
    }
}
