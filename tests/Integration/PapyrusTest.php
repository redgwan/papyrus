<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Document;
use Papyrus\Limits;
use Papyrus\Papyrus;
use Papyrus\PapyrusException;
use Papyrus\PdfResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PapyrusTest extends TestCase
{
    private const string FIXED = '2026-01-01';

    /** @var list<string> Files and directories to remove */
    private array $paths = [];

    protected function tearDown(): void
    {
        foreach (array_reverse($this->paths) as $path) {
            is_dir($path) ? @rmdir($path) : @unlink($path);
        }
    }

    /** @return iterable<string, array{string, float, float}> size in millimetres */
    public static function namedSizes(): iterable
    {
        yield 'A3' => ['A3', 297, 420];
        yield 'a5, lower case' => ['a5', 148, 210];
        yield 'B4' => ['B4', 250, 353];
        yield 'B5' => ['B5', 176, 250];
        yield 'letter' => ['letter', 215.9, 279.4];
        yield 'LEGAL' => ['LEGAL', 215.9, 355.6];
        yield 'ledger' => ['ledger', 279.4, 431.8];
    }

    #[DataProvider('namedSizes')]
    public function testNamedSizesReachTheMediaBox(string $name, float $width, float $height): void
    {
        $pdf = $this->document('<p>x</p>')->page($name)->created($this->date())->render()->bytes();

        self::assertSame([[self::pt($width), self::pt($height)]], self::mediaBoxes($pdf));
    }

    public function testCustomSizeAndLandscapeSwapTheSides(): void
    {
        $pdf = $this->document('<p>x</p>')->page(['100mm', '200mm'], landscape: true)->created($this->date())->render()->bytes();

        self::assertSame([[self::pt(200), self::pt(100)]], self::mediaBoxes($pdf));
    }

    public function testLandscapeOfANamedSize(): void
    {
        $pdf = $this->document('<p>x</p>')->page('A4', landscape: true)->created($this->date())->render()->bytes();

        self::assertSame([[self::pt(297), self::pt(210)]], self::mediaBoxes($pdf));
    }

    public function testLengthUnitsAgreeWithOneAnother(): void
    {
        $render = fn (string|array $margin): string => $this->document('<p>x</p>')->page('A4', $margin)->created($this->date())->render()->bytes();
        $inch = $render('1in');

        self::assertSame($inch, $render('96px'));
        self::assertSame($inch, $render('72pt'));
        self::assertSame($inch, $render('96'));
        self::assertSame($inch, $render(['1in', '1in', '1in', '1in']));
        self::assertNotSame($inch, $render('2cm'));
    }

    public function testMarginArrayIsTopRightBottomLeft(): void
    {
        $words = $this->words($this->document('<p>Mark</p>')->page('A4', ['10mm', '12mm', '14mm', '16mm'])->created($this->date())->render()->bytes());

        self::assertCount(1, $words);
        self::assertEqualsWithDelta(self::pt(16), $words[0]['x'], 1.0);
    }

    public function testTopMarginMovesTheTextDown(): void
    {
        $y = fn (string $margin): float => $this->words($this->document('<p>Mark</p>')->page('A4', [$margin, '20mm', '20mm', '20mm'])->created($this->date())->render()->bytes())[0]['y'];

        self::assertEqualsWithDelta(self::pt(20), $y('30mm') - $y('10mm'), 0.5);
    }

    public function testCssPageRuleOverridesTheSizeGivenToPage(): void
    {
        $pdf = $this->document('<style>@page { size: letter; margin: 1in }</style><p>x</p>')
            ->page('A5', '10mm')->created($this->date())->render();

        self::assertSame([[612.0, 792.0]], self::mediaBoxes($pdf->bytes()));
        self::assertEqualsWithDelta(72.0, $this->words($pdf->bytes())[0]['x'], 1.0);
    }

    public function testVariableInsidePageMarginTakesEffect(): void
    {
        $html = '<style>:root { --side: 30mm } @page { margin: var(--side) }</style><p>Mark</p>';
        $words = $this->words($this->document($html)->created($this->date())->render()->bytes());

        self::assertEqualsWithDelta(self::pt(30), $words[0]['x'], 1.0);
    }

    public function testHeaderAndFooterNumbersAreFilledOnEveryPage(): void
    {
        $body = '<p>One</p><p style="break-before: page">Two</p><p style="break-before: page">Three</p>';
        $result = $this->document($body)
            ->header('<p>Head {page} of {pages}</p>')
            ->footer('<p>Foot {page}</p>')
            ->created($this->date())
            ->render();

        self::assertSame(3, $result->pageCount());
        $text = $this->text($result->bytes());
        foreach ([1, 2, 3] as $page) {
            self::assertStringContainsString("Head $page of 3", $text);
            self::assertStringContainsString("Foot $page", $text);
        }
    }

    public function testExtraCssAppliesToTheBodyHeaderAndFooter(): void
    {
        $text = $this->text($this->document('<p><span class="mark">Body</span></p>')
            ->header('<p><span class="mark">Head</span></p>')
            ->footer('<p><span class="mark">Foot</span></p>')
            ->css('.mark::after { content: " ZZ" }')
            ->css('p { font-size: 11pt }')
            ->created($this->date())
            ->render()->bytes());

        self::assertStringContainsString('Body ZZ', $text);
        self::assertStringContainsString('Head ZZ', $text);
        self::assertStringContainsString('Foot ZZ', $text);
    }

    public function testMetadataComesFromTheHtmlUnlessOverridden(): void
    {
        $html = '<html lang="fr"><head><title>From HTML</title><meta name="author" content="Ann">'
            .'<meta name="description" content="Sub"><meta name="keywords" content="one, two"></head><body><p>x</p></body></html>';

        $pdf = $this->document($html)->created($this->date())->render()->bytes();
        self::assertStringContainsString('/Title (From HTML)', $pdf);
        self::assertStringContainsString('/Author (Ann)', $pdf);
        self::assertStringContainsString('/Subject (Sub)', $pdf);
        self::assertStringContainsString('/Keywords (one, two)', $pdf);
        self::assertStringContainsString('/Lang (fr)', $pdf);

        $pdf = $this->document($html)->title('Override')->author('Bob')->subject('S2')->keywords('k')->language('de')
            ->created($this->date())->render()->bytes();
        self::assertStringContainsString('/Title (Override)', $pdf);
        self::assertStringContainsString('/Author (Bob)', $pdf);
        self::assertStringContainsString('/Subject (S2)', $pdf);
        self::assertStringContainsString('/Keywords (k)', $pdf);
        self::assertStringContainsString('/Lang (de)', $pdf);
        self::assertStringNotContainsString('From HTML', $pdf);
    }

    public function testFixedDateGivesIdenticalBytesFromOneOrManyRenders(): void
    {
        $document = $this->document('<h1>Same</h1><p>Every time.</p>')->created($this->date());
        $first = $document->render();
        $second = $document->render();
        $fresh = $this->document('<h1>Same</h1><p>Every time.</p>')->created($this->date())->render();

        self::assertSame($first->bytes(), $second->bytes());
        self::assertSame($first->bytes(), $fresh->bytes());
        self::assertStringContainsString('D:20260101', $first->bytes());
    }

    public function testRenderingWithoutAFixedDateStillProducesAPdf(): void
    {
        $result = $this->document('<p>Now</p>')->render();

        self::assertStringStartsWith('%PDF-', $result->bytes());
        self::assertSame(1, $result->pageCount());
    }

    public function testSaveWritesTheBytesAndLeavesNoTemporaryFile(): void
    {
        $directory = $this->directory();
        $target = "$directory/out.pdf";
        $result = $this->document('<p>Saved</p>')->created($this->date())->render();

        $result->save($target);

        self::assertSame($result->bytes(), file_get_contents($target));
        self::assertSame(['out.pdf'], array_values(array_diff(scandir($directory) ?: [], ['.', '..'])));
    }

    public function testSaveReplacesAnExistingFile(): void
    {
        $directory = $this->directory();
        file_put_contents("$directory/out.pdf", 'old');
        $result = $this->document('<p>New</p>')->created($this->date())->render();

        $result->save("$directory/out.pdf");

        self::assertSame($result->bytes(), file_get_contents("$directory/out.pdf"));
    }

    public function testSaveToAMissingDirectoryThrowsWithoutWarnings(): void
    {
        $result = $this->document('<p>Lost</p>')->created($this->date())->render();
        $target = $this->directory().'/missing/out.pdf';

        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage($target);
        $result->save($target);
    }

    public function testWarningsListTheIgnoredCss(): void
    {
        $result = $this->document('<style>@page { marks: crop } p { word-spacing: 2px }</style><p>x</p>')->created($this->date())->render();

        self::assertContains('Ignored unsupported @page property "marks"', $result->warnings());
    }

    public function testADocumentWithoutProblemsHasNoWarnings(): void
    {
        $result = $this->document('<h1>Clean</h1><p>Nothing ignored.</p>')->created($this->date())->render();

        self::assertSame([], $result->warnings());
    }

    public function testFileOutsideTheBaseDirectoryIsNotRead(): void
    {
        $root = $this->directory();
        mkdir("$root/site");
        file_put_contents("$root/secret.css", 'p::after { content: " LEAK" }');
        file_put_contents("$root/site/inside.css", 'p::after { content: " INSIDE" }');
        file_put_contents("$root/site/index.html", '<html><head>'
            .'<link rel="stylesheet" href="../secret.css"><link rel="stylesheet" href="inside.css">'
            .'</head><body><p>Page</p></body></html>');

        $text = $this->text(Papyrus::file("$root/site/index.html")->created($this->date())->render()->bytes());

        self::assertStringContainsString('INSIDE', $text);
        self::assertStringNotContainsString('LEAK', $text);
    }

    public function testHtmlWithoutABaseDirectoryReadsNoFiles(): void
    {
        $root = $this->directory();
        file_put_contents("$root/secret.css", 'p::after { content: " LEAK" }');
        $html = '<html><head><link rel="stylesheet" href="'.$root.'/secret.css"></head><body><p>Page</p></body></html>';

        $text = $this->text($this->document($html)->created($this->date())->render()->bytes());

        self::assertStringNotContainsString('LEAK', $text);
    }

    public function testRelativeLinksResolveAgainstTheBaseUrl(): void
    {
        $pdf = $this->document('<p><a href="page.html?x=1">Go</a></p>')
            ->baseUrl('https://example.com/docs/')
            ->created($this->date())
            ->render()->bytes();

        self::assertStringContainsString('https://example.com/docs/page.html?x=1', $pdf);
    }

    public function testFontFileIsUsedForItsFamily(): void
    {
        $result = $this->document('<p style="font-family: Brand">Brand text</p>')
            ->font('Brand', dirname(__DIR__, 2).'/resources/fonts/NotoSerif-Regular.ttf')
            ->created($this->date())
            ->render();

        self::assertSame([], $result->warnings());
        self::assertStringContainsString('NotoSerif', $result->bytes());
        self::assertStringContainsString('Brand text', $this->text($result->bytes()));
    }

    public function testLimitsAreEnforced(): void
    {
        $body = '<p>One</p><p style="break-before: page">Two</p><p style="break-before: page">Three</p>';

        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('more than 2 pages');
        $this->document($body)->limits(new Limits(maxPages: 2))->render();
    }

    /** A page whose body has no margin, so that text positions are the page margins. Full documents are used as they are. */
    private function document(string $html): Document
    {
        if (! str_contains($html, '<html')) {
            $html = '<!DOCTYPE html><html><head><style>body { margin: 0 }</style></head><body>'.$html.'</body></html>';
        }

        return Papyrus::html($html);
    }

    private function date(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::FIXED);
    }

    private function directory(): string
    {
        $path = sys_get_temp_dir().'/papyrus-test-'.bin2hex(random_bytes(6));
        mkdir($path);
        $this->paths[] = $path;

        return $path;
    }

    private static function pt(float $mm): float
    {
        return round($mm * 72 / 25.4, 2);
    }

    /** @return list<array{float, float}> width and height of each page in points */
    private static function mediaBoxes(string $pdf): array
    {
        preg_match_all('~/MediaBox\s*\[\s*0\s+0\s+([\d.]+)\s+([\d.]+)\s*\]~', $pdf, $matches, PREG_SET_ORDER);

        return array_map(static fn (array $m): array => [round((float) $m[1], 2), round((float) $m[2], 2)], $matches);
    }

    /** @return list<array{text: string, x: float, y: float}> The first page's words in points */
    private function words(string $pdf): array
    {
        $xml = $this->runTool('pdftotext', ['-f', '1', '-l', '1', '-bbox', $this->temp($pdf), '-']);
        preg_match_all('/<word xMin="([\d.]+)" yMin="([\d.]+)"[^>]*>([^<]*)</', $xml, $matches, PREG_SET_ORDER);

        return array_map(static fn (array $m): array => ['text' => $m[3], 'x' => (float) $m[1], 'y' => (float) $m[2]], $matches);
    }

    private function text(string $pdf): string
    {
        return $this->runTool('pdftotext', ['-layout', $this->temp($pdf), '-']);
    }

    private function temp(string $contents): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'papyrus');
        file_put_contents($path, $contents);
        $this->paths[] = $path;

        return $path;
    }

    /** @param list<string> $arguments */
    private function runTool(string $tool, array $arguments): string
    {
        $process = @proc_open([$tool, ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if ($process === false) {
            self::markTestSkipped($tool.' is not installed');
        }
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        $code = proc_close($process);
        if ($code === 127) {
            self::markTestSkipped($tool.' is not installed');
        }
        self::assertSame(0, $code, $errors);

        return $output;
    }
}
