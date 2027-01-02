<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Compat\Destination;
use Papyrus\Compat\HTMLParserMode;
use Papyrus\Compat\Mpdf;
use Papyrus\PapyrusException;
use Papyrus\Tests\CpuTime;
use Papyrus\Tests\EndToEnd\PdfInspector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MpdfAdapterTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/papyrus-mpdf-'.bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->dir.'/*') ?: []);
        rmdir($this->dir);
    }

    public function testDefaultsAreA4Portrait(): void
    {
        $pdf = $this->written(new Mpdf(), '<p>x</p>');

        self::assertStringContainsString('/MediaBox [0 0 595.2756 841.8898]', $pdf);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function landscapes(): iterable
    {
        yield 'suffix' => [['format' => 'A4-L']];
        yield 'array' => [['format' => [210, 297], 'orientation' => 'L']];
        yield 'orientation with the default format' => [['orientation' => 'L']];
    }

    public function testAPortraitOrientationBesideALandscapeFormatGivesAWarning(): void
    {
        $mpdf = new Mpdf(['format' => 'A4-L', 'orientation' => 'P']);
        $mpdf->WriteHTML('x');

        self::assertStringContainsString('"orientation"', implode("\n", $mpdf->warnings()));
    }

    public function testPortraitSuffix(): void
    {
        self::assertStringContainsString('/MediaBox [0 0 595.2756 841.8898]', $this->written(new Mpdf(['format' => 'A4-P']), 'x'));
    }

    /** @param array<string, mixed> $config */
    #[DataProvider('landscapes')]
    public function testLandscape(array $config): void
    {
        self::assertStringContainsString('/MediaBox [0 0 841.8898 595.2756]', $this->written(new Mpdf($config), 'x'));
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function badConfigs(): iterable
    {
        yield 'positional' => ['utf-8', 'as an array'];
        yield 'unknown key' => [['fontDir' => []], '"fontDir" is not supported'];
        yield 'known setting' => [['autoScriptToLang' => true], 'recognises scripts'];
        yield 'mode' => [['mode' => 'c'], 'utf-8'];
        yield 'orientation beside a name' => [['format' => 'A4', 'orientation' => 'L'], 'A4-L'];
        yield 'negative margin' => [['margin_top' => -1], 'margin_top'];
        yield 'margin text' => [['margin_left' => '1cm'], 'margin_left'];
        yield 'format' => [['format' => 'A0'], 'Unknown page size'];
        yield 'font with quotes' => [['default_font' => 'a"}body{color:red'], 'default_font'];
    }

    #[DataProvider('badConfigs')]
    public function testBadConfigurationIsRefused(mixed $config, string $message): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage($message);

        new Mpdf($config);
    }

    public function testSeveralWritesPageBreaksAndStyles(): void
    {
        $mpdf = new Mpdf();
        $mpdf->WriteHTML('.gone { display: none }', HTMLParserMode::HEADER_CSS);
        $mpdf->WriteHTML('<p>One</p>');
        $mpdf->WriteHTML('<p class="gone">Hidden</p>', HTMLParserMode::HTML_BODY);
        $mpdf->AddPage();
        $mpdf->WriteHTML('<p>Two</p><pagebreak /><p>Three</p>');

        self::assertSame(3, $mpdf->pageCount());
        self::assertSame([['One'], ['Two'], ['Three']], $this->words((string) $mpdf->Output(dest: Destination::STRING_RETURN)));
        self::assertSame([], $mpdf->warnings());
    }

    public function testAddPageCountsBlankPagesAsMpdfDoes(): void
    {
        $count = static function (int $before, int $after): int {
            $mpdf = new Mpdf();
            for ($i = 0; $i < $before; $i++) {
                $mpdf->AddPage();
            }
            $mpdf->WriteHTML('x');
            for ($i = 0; $i < $after; $i++) {
                $mpdf->AddPage();
            }

            return $mpdf->pageCount();
        };

        self::assertSame(1, $count(1, 0));
        self::assertSame(2, $count(2, 0));
        self::assertSame(3, $count(0, 2));
    }

    public function testCssCannotLeaveItsStyleElement(): void
    {
        $mpdf = new Mpdf();
        $mpdf->WriteHTML('p::before { content: "</style><p>leak</p>" }', HTMLParserMode::HEADER_CSS);
        $mpdf->WriteHTML('<p>body</p>');

        self::assertSame([['</style><p>leak</p>body']], [[implode('', $this->words((string) $mpdf->Output('', 'S'))[0])]]);
    }

    public function testTextHeaderAndFooterWithPlaceholders(): void
    {
        $mpdf = new Mpdf();
        $mpdf->SetHeader('A<b>|B|C');
        $mpdf->SetFooter('Page {PAGENO} of {nb} ({nbpg}) {DATE Y}');
        $mpdf->WriteHTML('x<pagebreak>y');

        $pages = $this->words((string) $mpdf->Output('', 'S'));

        foreach ([1, 2] as $page) {
            $words = implode(' ', $pages[$page - 1]);
            self::assertStringContainsString('A<b> B C', $words);
            self::assertStringContainsString("Page $page of 2 (2) ".date('Y'), $words);
        }
    }

    public function testHtmlHeaderAndFooterStandAtTheirMargins(): void
    {
        $mpdf = new Mpdf(['margin_header' => 10, 'margin_footer' => 5, 'margin_top' => 30, 'margin_bottom' => 25]);
        $mpdf->WriteHTML('.h { color: red } td { border: 3px solid; padding: 9px }', HTMLParserMode::HEADER_CSS);
        $mpdf->SetHTMLHeader('<div class="h">TOP {PAGENO}</div>');
        $mpdf->SetHTMLFooter('<div>END</div>');
        $mpdf->WriteHTML('<div>BODY</div>');
        $pdf = (string) $mpdf->Output('', 'S');

        $at = [];
        foreach (PdfInspector::pages($pdf)[0]['words'] as $word) {
            $at[$word['text']] = $word;
        }
        $mm = 72 / 25.4;
        self::assertEqualsWithDelta(10 * $mm, $at['TOP']['y0'], 3.0);
        self::assertEqualsWithDelta(30 * $mm, $at['BODY']['y0'], 3.0);
        self::assertEqualsWithDelta(841.89 - 5 * $mm, $at['END']['y1'], 3.0);
    }

    /** @return iterable<string, array{\Closure(Mpdf): mixed, string}> */
    public static function refused(): iterable
    {
        yield 'method' => [static fn (Mpdf $m) => self::call($m, 'SetProtection'), 'method SetProtection() is not supported. Passwords'];
        foreach (['OutputBinaryData' => 'STRING_RETURN', 'OutputFile' => 'FILE', 'OutputHttpDownload' => 'DOWNLOAD', 'OutputHttpInline' => 'INLINE'] as $method => $destination) {
            yield "method $method" => [static fn (Mpdf $m) => self::call($m, $method), "Use Output() with Destination::$destination."];
        }
        yield 'orientation beside -P' => [static fn () => new Mpdf(['format' => 'A4-P', 'orientation' => 'L']), 'write "A4-L".'];
        yield 'method, unknown' => [static fn (Mpdf $m) => self::call($m, 'Frobnicate'), 'method Frobnicate()'];
        yield 'property set' => [static fn (Mpdf $m) => self::assign($m, 'autoLangToFont'), 'property $autoLangToFont'];
        yield 'property read' => [static fn (Mpdf $m) => self::read($m, 'page'), 'property $page'];
        yield 'private property' => [static fn (Mpdf $m) => self::assign($m, 'chunks'), 'property $chunks'];
        yield 'other orientation' => [static fn (Mpdf $m) => $m->AddPage('L'), 'one size'];
        yield 'page margins' => [static fn (Mpdf $m) => $m->AddPage('', '', '', '', '', 10), '@page'];
        yield 'write mode' => [static fn (Mpdf $m) => $m->WriteHTML('x', 4), 'mode 4'];
        yield 'mPDF tag' => [static fn (Mpdf $m) => $m->WriteHTML('<htmlpageheader name="a">x</htmlpageheader>'), '<htmlpageheader>'];
        yield 'pagebreak attribute' => [static fn (Mpdf $m) => $m->WriteHTML('<pagebreak orientation="L" />'), 'attributes'];
        yield 'mPDF barcode' => [static fn (Mpdf $m) => $m->WriteHTML('<barcode code="1" type="QR" />'), 'value='];
        yield 'mPDF tag in a header' => [static fn (Mpdf $m) => $m->SetHTMLHeader('<columns>x'), '<columns>'];
        yield 'mPDF barcode in a footer' => [static fn (Mpdf $m) => $m->SetHTMLFooter('<barcode code="1">'), 'value='];
        yield 'page break in a header' => [static fn (Mpdf $m) => $m->SetHTMLHeader('<pagebreak>'), '<pagebreak>'];
        yield 'long date format' => [static fn (Mpdf $m) => $m->SetHeader('{DATE '.str_repeat('r', 65).'}'), 'format is longer'];
        yield 'long text header' => [static fn (Mpdf $m) => $m->SetHeader(str_repeat('a', 65_537)), 'longer than 65536'];
        yield 'many dates' => [static function (Mpdf $m): void {
            $m->SetFooter(str_repeat('{DATE r}', 5_000));
            $m->WriteHTML('x');
            $m->Output('', 'S');
        }, 'dates of a header'];
        yield 'header array' => [static fn (Mpdf $m) => $m->SetHeader(['odd' => []]), 'only a string'];
        yield 'even header' => [static fn (Mpdf $m) => $m->SetHTMLHeader('x', 'E'), 'even pages'];
        yield 'one bar' => [static fn (Mpdf $m) => $m->SetFooter('a|b'), 'left|center|right'];
        yield 'colsum' => [static fn (Mpdf $m) => $m->SetFooter('{colsum2}'), 'colsum'];
        yield 'destination' => [static fn (Mpdf $m) => $m->Output('a.pdf', 'E'), 'destination'];
        yield 'watermark size' => [static fn (Mpdf $m) => $m->SetWatermarkImage('a.png', -1, 'F'), 'size'];
        yield 'watermark opacity' => [static fn (Mpdf $m) => $m->SetWatermarkText('x', 2), 'opacity'];
        yield 'watermark text object' => [static fn (Mpdf $m) => $m->SetWatermarkText(new \stdClass()), 'only a string'];
        yield 'watermark image object' => [static fn (Mpdf $m) => $m->SetWatermarkImage(new \stdClass()), 'only the path'];
        yield 'mPDF tag in an mPDF comment' => [static fn (Mpdf $m) => $m->WriteHTML('<!--mpdf <htmlpageheader name="a">x</htmlpageheader> mpdf-->'), '<htmlpageheader>'];
        yield 'mPDF comment in a header' => [static fn (Mpdf $m) => $m->SetHTMLHeader('<!--mpdf <columns> mpdf-->'), '<columns>'];
        yield 'watermark URL' => [static fn (Mpdf $m) => $m->SetWatermarkImage('http://example.com/a.png'), 'cannot be read'];
    }

    /** @param \Closure(Mpdf): mixed $call */
    #[DataProvider('refused')]
    public function testUnsupportedCallsThrow(\Closure $call, string $message): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage($message);

        $call(new Mpdf());
    }

    public function testMarkupInCommentsAndStylesIsNotTakenForTags(): void
    {
        $mpdf = new Mpdf();
        $mpdf->WriteHTML('<!-- <toc> {nb} --><style>/* <pagebreak> {nb} */</style><p title="<toc>">ok</p>');

        self::assertSame(1, $mpdf->pageCount());
    }

    /** @return iterable<string, array{string}> */
    public static function unterminated(): iterable
    {
        yield 'tags' => ['<a '];
        yield 'quotes' => ['<a x="'];
        yield 'styles' => ['<style '];
        yield 'style elements' => ['<style>'];
        yield 'links' => ['<link '];
        yield 'comments' => ['<!--'];
        yield 'placeholders' => ['{DATE '];
        yield 'declarations' => ['<!x '];
        yield 'processing instructions' => ['<?x '];
        yield 'near end tags' => ['<style></stylex '];
        yield 'text areas' => ['<textarea>'];
        yield 'open comment ends' => ['<!-- --! '];
    }

    #[DataProvider('unterminated')]
    public function testUnterminatedMarkupIsReadInLinearTime(string $unit): void
    {
        $html = str_repeat($unit, intdiv(400_000, strlen($unit)));
        $seconds = CpuTime::of(static function () use ($html): void {
            (new Mpdf())->WriteHTML($html);
            (new Mpdf())->WriteHTML($html, HTMLParserMode::HEADER_CSS);
        });

        self::assertLessThan(2.0, $seconds);
    }

    public function testMarkupAfterAQuoteInAnUnquotedValueIsStillSeen(): void
    {
        $this->expectExceptionMessage('<toc');

        (new Mpdf())->WriteHTML("<p title=it's>x</p><tocpagebreak>");
    }

    /** @return iterable<string, array{string, string}> code, expected message */
    public static function oversized(): iterable
    {
        yield 'date format' => ['$m->SetHeader("{DATE ".str_repeat("r", 2_000_000)."}"); $m->Output("", "S");', 'longer than'];
        yield 'page breaks' => ['$m->WriteHTML(str_repeat("<pagebreak>", 400_000)); $m->Output("", "S");', 'page breaks'];
        yield 'added pages' => ['for ($i = 0; $i < 400_000; $i++) { $m->AddPage(); }', 'page breaks'];
        yield 'links' => ['$m->WriteHTML(str_repeat("<link>", 1_300_000), 1); $m->Output("", "S");', ''];
        yield 'links in the body' => ['$m->WriteHTML(str_repeat("<link>", 1_300_000)); $m->Output("", "S");', ''];
        yield 'barcode attributes' => ['$m->WriteHTML("<barcode".str_repeat(" a", 3_000_000).">");', 'attributes of a <barcode>'];
        yield 'barcode attributes in a header' => ['$m->SetHTMLHeader("<barcode".str_repeat(" a", 3_000_000).">");', 'attributes of a <barcode>'];
        yield 'many writes' => ['$h = str_repeat("a", 1 << 20); for ($i = 0; $i < 100; $i++) { $m->WriteHTML($h); } $m->Output("", "S");', ''];
    }

    #[DataProvider('oversized')]
    public function testOversizedInputEndsInAnExceptionWithin128Megabytes(string $code, string $message): void
    {
        $script = 'require '.var_export(dirname(__DIR__, 2).'/vendor/autoload.php', true).';'
            .'$m = new Papyrus\Compat\Mpdf(); try { '.$code.' echo "no exception"; } catch (Papyrus\PapyrusException $e) { echo "caught: ", $e->getMessage(); }';
        $output = (string) shell_exec(escapeshellarg(PHP_BINARY).' -d memory_limit=128M -r '.escapeshellarg($script).' 2>&1');

        self::assertStringStartsWith('caught: ', $output);
        self::assertStringContainsString($message, $output);
    }

    /** @return iterable<string, array{string}> */
    public static function markupInAttributes(): iterable
    {
        yield 'style' => ['<div title="<style>">x</div>'];
        yield 'unquoted slash' => ['<div data-a="</p><style>">x</div>'];
        yield 'dotted tag name' => ['<a.b title="<pagebreak>">x</a.b>'];
        yield 'tag name with a colon' => ['<v:a title="<pagebreak>">x</v:a>'];
        yield 'title element' => ['<title><style></title>x'];
        yield 'empty comment' => ['<!-->x'];
        yield 'unclosed style in a comment' => ['<!--<style>-->x'];
    }

    #[DataProvider('markupInAttributes')]
    public function testMarkupInsideAttributesAndTextIsNotTakenForTags(string $html): void
    {
        $mpdf = new Mpdf();
        $mpdf->SetHeader('HEAD');
        $mpdf->WriteHTML($html);
        $mpdf->WriteHTML('<p>body</p>');

        self::assertSame(1, $mpdf->pageCount());
        self::assertSame(['x', 'body', 'HEAD'], $this->words((string) $mpdf->Output('', 'S'))[0]);
    }

    public function testAnEmptyCommentHidesNothingAfterIt(): void
    {
        $mpdf = new Mpdf();
        $mpdf->WriteHTML('<!-->a<pagebreak>b<!-- c -->');

        self::assertSame(2, $mpdf->pageCount());
    }

    public function testStylesLeftOpenDoNotSwallowTheHeader(): void
    {
        $mpdf = new Mpdf();
        $mpdf->SetHeader('HEAD');
        $mpdf->WriteHTML('<p>body</p><style>p { color: red }');

        self::assertSame(['body', 'HEAD'], $this->words((string) $mpdf->Output('', 'S'))[0]);
    }

    public function testCssThatMentionsATagIsStillCss(): void
    {
        $mpdf = new Mpdf();
        $mpdf->WriteHTML('/* for <style> blocks */ p { display: none }', HTMLParserMode::HEADER_CSS);
        $mpdf->WriteHTML('<p>gone</p><div>kept</div>');

        self::assertSame(['kept'], $this->words((string) $mpdf->Output('', 'S'))[0]);
    }

    public function testPlaceholdersInTheBodyStayAsTextWithAWarning(): void
    {
        $mpdf = new Mpdf();
        $mpdf->WriteHTML("<p>Mr {nb} {PAGENO} {DATE secret\nname}</p>");

        $words = implode(' ', $this->words((string) $mpdf->Output('', 'S'))[0]);
        self::assertStringContainsString('Mr {nb} {PAGENO}', $words);
        $warnings = implode("\n", $mpdf->warnings());
        foreach (['{nb}', '{PAGENO}', '{DATE}'] as $kind) {
            self::assertStringContainsString("$kind is only replaced", $warnings);
        }
        self::assertStringNotContainsString('secret', $warnings);
    }

    public function testDatesWithQuotesAreEscapedOnce(): void
    {
        $mpdf = new Mpdf();
        $mpdf->SetHeader("{DATE 'y}");
        $mpdf->SetHTMLFooter('<div>{DATE "Y}</div>');
        $mpdf->WriteHTML('x');

        self::assertSame(['x', "'".date('y'), '"'.date('Y')], $this->words((string) $mpdf->Output('', 'S'))[0]);
    }

    public function testNoDownloadWhileAnyOutputBufferHoldsSomething(): void
    {
        $body = $this->request('ob_start(); echo "outer "; ob_start(); try { $m->Output("x.pdf", "D"); } catch (Papyrus\PapyrusException) { echo "refused"; }')[0];

        self::assertSame('outer refused', $body);
    }

    /** @return iterable<string, array{string}> */
    public static function hostileToTheBands(): iterable
    {
        yield 'max-height' => ['div { max-height: 5mm }'];
        yield 'height' => ['div { height: 20mm }'];
        yield 'background' => ['div.none, div:not(.x) { background: #fc0 }'];
        yield 'cells' => ['td { color: red; border: 4px solid; padding: 30px } table { margin: 40px; height: 90mm }'];
        yield 'everything' => ['* { margin: 0; padding: 4px; border: 1px solid; height: auto; max-height: 40mm; background-color: #fc0; color: red }'];
        yield 'body' => ['html, body { padding: 30mm; height: 50mm; border: 9px solid }'];
    }

    /** The header of four lines stays above the body and the footer at its place; td and div rules stay outside. */
    #[DataProvider('hostileToTheBands')]
    public function testTheDocumentsCssDoesNotReachTheBoxesAroundTheBands(string $css): void
    {
        $render = static function (string $css): array {
            $mpdf = new Mpdf();
            $mpdf->WriteHTML($css, HTMLParserMode::HEADER_CSS);
            $mpdf->SetHTMLHeader('<p>H1</p><p>H2</p><p>H3</p><p>H4</p>');
            $mpdf->SetFooter('FOOT');
            $mpdf->WriteHTML('<p>BODY</p>');
            $pdf = (string) $mpdf->Output('', 'S');
            $at = [];
            foreach (PdfInspector::pages($pdf)[0]['words'] as $word) {
                $at[$word['text']] = $word;
            }

            return [$at, implode('', array_column(PdfInspector::objects($pdf), 'stream'))];
        };
        [$at, $drawn] = $render($css);
        [$plain] = $render('');

        self::assertGreaterThan($at['H4']['y1'], $at['BODY']['y0']);
        // "*" and "html, body" also reach the content of the bands and the page, which may move for that.
        $reachesContent = str_starts_with($css, '*') || str_starts_with($css, 'html');
        self::assertEqualsWithDelta($plain['FOOT']['y1'], $at['FOOT']['y1'], $reachesContent ? 30.0 : 0.5);
        if (! $reachesContent) {
            self::assertEqualsWithDelta($plain['BODY']['y0'], $at['BODY']['y0'], 0.5);
            self::assertDoesNotMatchRegularExpression('/(^|\s)1 0(\.8)? 0 rg/', $drawn);
        }
    }

    /** @return iterable<string, array{\Closure(Mpdf): mixed, string}> */
    public static function lostContent(): iterable
    {
        yield 'pagebreak between rows' => [static fn (Mpdf $m) => $m->WriteHTML('<table><tr><td>a</td></tr><pagebreak /><tr><td>b</td></tr></table>'), 'open table'];
        yield 'AddPage between rows' => [static function (Mpdf $m): void {
            $m->WriteHTML('<table><tr><td>a</td></tr>');
            $m->AddPage();
        }, 'open table'];
        foreach (['<!-- a', '<style>a', '<script>', '<textarea>', '<div title="a'] as $open) {
            yield "$open left open" => [static function (Mpdf $m) use ($open): void {
                $m->WriteHTML($open);
                $m->WriteHTML('<p>later</p>');
            }, 'left'];
        }
        yield 'AddPage after an open comment' => [static function (Mpdf $m): void {
            $m->WriteHTML('<!--');
            $m->AddPage();
        }, 'left a comment open'];
        foreach (['<div title="a>', '<a href=\'x>', '<div title="<br>', '<style title="a>', '<style></style ', '<svg><title/>', '<template>'] as $open) {
            yield "$open never ends" => [static function (Mpdf $m) use ($open): void {
                $m->WriteHTML('<p>a</p>'.$open);
                $m->WriteHTML('<p>TOTAL</p>');
            }, 'left'];
        }
        yield 'pagebreak tag in a table' => [static fn (Mpdf $m) => $m->WriteHTML('<table><pagebreak>'), 'Mpdf::WriteHTML(): <pagebreak>: a page'];
        yield 'late header with write' => [static function (Mpdf $m): void {
            $m->AddPage();
            $m->AddPage();
            $m->SetHTMLHeader('LATE', '', true);
        }, 'before the first'];
    }

    /** @param \Closure(Mpdf): mixed $call */
    #[DataProvider('lostContent')]
    public function testWhatWouldBeLostOrMovedThrows(\Closure $call, string $message): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage($message);

        $call(new Mpdf());
    }

    public function testPageBreaksAfterAClosedTableWork(): void
    {
        $mpdf = new Mpdf();
        $mpdf->WriteHTML('<table><tr><td><table><tr><td>a</td></tr></table></td></tr>');
        $mpdf->WriteHTML('</table><!-- </table> --><pagebreak>b');
        $mpdf->AddPage();

        self::assertSame(3, $mpdf->pageCount());
    }

    public function testStylesAndCommentsAreNotContent(): void
    {
        $mpdf = new Mpdf();
        $mpdf->WriteHTML('<!DOCTYPE html><html><head><title>t</title><style>p { color: red }</style></head>');
        $mpdf->WriteHTML('<!-- a comment --> ');
        $mpdf->SetHTMLHeader('HEAD');
        $mpdf->SetFooter('FOOT');
        $mpdf->WriteHTML('<p>x</p>');

        self::assertSame(['x', 'HEAD', 'FOOT'], $this->words((string) $mpdf->Output('', 'S'))[0]);
    }

    public function testWhatIsIgnoredOrReplacedGivesAWarning(): void
    {
        file_put_contents($this->dir.'/big.png', self::png(3000));
        $mpdf = new Mpdf();
        $mpdf->WriteHTML("<p>Fran\xE7ois {colsum3}</p><barcode type=\"qr\" value=\"1\" size=\"2\" disableborder=\"1\"></barcode>");
        $mpdf->SetWatermarkImage($this->dir.'/big.png');
        $mpdf->showWatermarkImage = true;

        $warnings = implode("\n", $mpdf->warnings());
        foreach (['not UTF-8', '{colsum}', '"size"', '"disableborder"', 'larger than the page'] as $part) {
            self::assertStringContainsString($part, $warnings);
        }
        $mpdf->showWatermarkImage = false;
        self::assertStringNotContainsString('larger than the page', implode("\n", $mpdf->warnings()));
    }

    public function testAStyleTagThatNeverEndsDoesNotTakeTheHeaderWithIt(): void
    {
        foreach (['<style title="a>', '<style></style ', '<link title="a>'] as $open) {
            $mpdf = new Mpdf();
            $mpdf->SetHeader('HEADTEXT');
            $mpdf->WriteHTML('<p>body</p>'.$open);

            self::assertSame(['body', 'HEADTEXT'], $this->words((string) $mpdf->Output('', 'S'))[0], $open);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function selfClosed(): iterable
    {
        yield 'title in SVG' => ['<svg><title/></svg>'];
        yield 'style in SVG' => ['<svg><style/></svg>'];
        yield 'SVG itself' => ['<svg/>'];
        yield 'MathML' => ['<math><title /></math>'];
        yield 'table in a template' => ['<template><table></template>'];
    }

    #[DataProvider('selfClosed')]
    public function testValidMarkupDoesNotCountAsLeftOpen(string $html): void
    {
        $mpdf = new Mpdf();
        $mpdf->WriteHTML($html.'a<pagebreak>b');
        $mpdf->WriteHTML($html);
        $mpdf->AddPage();

        self::assertSame(3, $mpdf->pageCount());
    }

    public function testHeaderAndFooterCannotChangeOnceWritten(): void
    {
        $mpdf = new Mpdf();
        $mpdf->SetHeader('a');
        $mpdf->AddPage();
        $mpdf->SetFooter('b');
        $mpdf->WriteHTML('x');
        $mpdf->SetHeader('a');
        $mpdf->SetFooter('b');

        $this->expectExceptionMessage('before the first');
        $mpdf->SetFooter('c');
    }

    public function testHeaderAfterAddPageWouldMissThePage(): void
    {
        $mpdf = new Mpdf();
        $mpdf->AddPage();
        $mpdf->SetHTMLHeader('a', '', true);

        $this->expectExceptionMessage('before the first');
        $mpdf->SetHTMLHeader('b');
    }

    public function testMetadata(): void
    {
        $mpdf = new Mpdf();
        $mpdf->WriteHTML('<title>From HTML</title><p>x</p>');
        $mpdf->SetTitle('Title1');
        $mpdf->SetAuthor('Author1');
        $mpdf->SetSubject('Subject1');
        $mpdf->SetKeywords('Keywords1');
        $pdf = (string) $mpdf->Output('', 'S');

        if (! PdfInspector::has('pdfinfo')) {
            self::markTestSkipped('pdfinfo is not installed');
        }
        file_put_contents($this->dir.'/m.pdf', $pdf);
        $info = (string) shell_exec('pdfinfo '.escapeshellarg($this->dir.'/m.pdf'));
        foreach (['Title' => 'Title1', 'Author' => 'Author1', 'Subject' => 'Subject1', 'Keywords' => 'Keywords1'] as $label => $value) {
            self::assertMatchesRegularExpression("/^$label:\s+$value$/m", $info);
        }
    }

    public function testWatermarksNeedTheirSwitch(): void
    {
        file_put_contents($this->dir.'/w.png', self::png());
        $mpdf = new Mpdf();
        $mpdf->WriteHTML('<p>x</p>');
        $mpdf->SetWatermarkText('DRAFT');
        $mpdf->SetWatermarkImage($this->dir.'/w.png');
        $plain = (string) $mpdf->Output('', 'S');

        $mpdf->showWatermarkText = true;
        $text = (string) $mpdf->Output('', 'S');
        $mpdf->showWatermarkImage = true;
        $both = (string) $mpdf->Output('', 'S');

        self::assertStringNotContainsString('DRAFT', implode('', $this->words($plain)[0]));
        self::assertStringContainsString('DRAFT', implode('', $this->words($text)[0]));
        self::assertStringNotContainsString('/Subtype /Image', $text);
        self::assertStringContainsString('/Subtype /Image', $both);
    }

    public function testImagesAreReadOnlyFromTheBaseDirectory(): void
    {
        file_put_contents($this->dir.'/w.png', self::png());
        $closed = new Mpdf();
        $closed->WriteHTML('<img src="w.png">');
        $open = new Mpdf([], $this->dir);
        $open->WriteHTML('<img src="w.png">');

        self::assertStringContainsString('file access is disabled', implode("\n", $closed->warnings()));
        self::assertSame([], $open->warnings());
    }

    /** mPDF's documented default destination is "I", whether or not a name is given. */
    public function testOutputWithANameAndNoDestinationGoesToTheBrowser(): void
    {
        $mpdf = new Mpdf();
        $mpdf->WriteHTML('x');
        ob_start();
        $mpdf->Output($this->dir.'/named.pdf');

        self::assertStringStartsWith('%PDF-', (string) ob_get_clean());
        self::assertFileDoesNotExist($this->dir.'/named.pdf');
    }

    public function testOutputTakesNullForItsArguments(): void
    {
        $mpdf = new Mpdf();
        $mpdf->WriteHTML('x');

        self::assertStringStartsWith('%PDF-', (string) $mpdf->Output(null, 'S'));
        ob_start();
        $mpdf->Output(null, null);
        self::assertStringStartsWith('%PDF-', (string) ob_get_clean());
    }

    public function testASelfClosedBarcodeKeepsWhatFollows(): void
    {
        $mpdf = new Mpdf();
        $mpdf->SetHTMLHeader('<barcode type="qr" value="1" />HEAD');
        $mpdf->WriteHTML('<barcode type="qr" value="2" />after<barcode type="qr" value="3"/><p>next</p>');
        $mpdf->WriteHTML('<barcode type="qr" value="4"></barcode><p>last</p>');

        self::assertSame(['after', 'next', 'last', 'HEAD'], $this->words((string) $mpdf->Output('', 'S'))[0]);
        self::assertSame([], $mpdf->warnings());
    }

    public function testEntitiesInATextHeaderOrFooterAreRead(): void
    {
        $mpdf = new Mpdf();
        $mpdf->SetHeader('Tom &amp; Co|&copy;&nbsp;2026|a&#124;b');
        $mpdf->SetFooter('&lt;b&gt; "q" R&D {DATE Y}');
        $mpdf->WriteHTML('x');

        $words = implode(' ', $this->words((string) $mpdf->Output('', 'S'))[0]);
        self::assertStringContainsString('Tom & Co', $words);
        self::assertStringContainsString('© 2026', str_replace("\u{A0}", ' ', $words));
        self::assertStringContainsString('a|b', $words);
        self::assertStringContainsString('<b> "q" R&D '.date('Y'), $words);
    }

    public function testAnEmptyArrayClearsHeaderAndFooter(): void
    {
        $mpdf = new Mpdf();
        $mpdf->SetHeader('HEAD');
        $mpdf->SetHTMLFooter('FOOT');
        $mpdf->SetHeader([]);
        $mpdf->SetHTMLFooter([]);
        $mpdf->WriteHTML('x');

        self::assertSame(['x'], $this->words((string) $mpdf->Output('', 'S'))[0]);
    }

    public function testTheLastOpacitySetForAWatermarkCounts(): void
    {
        file_put_contents($this->dir.'/w.png', self::png());
        $opacities = static function (Mpdf $mpdf): array {
            $mpdf->WriteHTML('x');
            preg_match_all('~/ca ([0-9.]+)~', (string) $mpdf->Output('', 'S'), $found);

            return $found[1];
        };

        foreach (['Text', 'Image'] as $kind) {
            $make = function (?float $argument, ?float $property) use ($kind): Mpdf {
                $mpdf = new Mpdf();
                $source = $kind === 'Text' ? 'DRAFT' : $this->dir.'/w.png';
                $argument === null ? $mpdf->{"SetWatermark$kind"}($source) : $mpdf->{"SetWatermark$kind"}($source, $argument);
                $mpdf->{"showWatermark$kind"} = true;
                if ($property !== null) {
                    $mpdf->{"watermark{$kind}Alpha"} = $property;
                }

                return $mpdf;
            };
            self::assertSame(['0.2'], $opacities($make(null, null)), $kind);
            self::assertSame(['0.5'], $opacities($make(0.5, null)), $kind);
            self::assertSame(['0.7'], $opacities($make(null, 0.7)), $kind);
            self::assertSame(['0.7'], $opacities($make(0.5, 0.7)), $kind);
        }
    }

    public function testMpdfCommentsAreProcessed(): void
    {
        $mpdf = new Mpdf();
        $mpdf->WriteHTML('<p title="<!--mpdf <toc> mpdf-->">a</p><!--mpdf <pagebreak /> mpdf--><!-- mpdf <toc> -->b');

        self::assertSame([['a'], ['b']], $this->words((string) $mpdf->Output('', 'S')));
    }

    public function testMpdfTableAttributesGiveAWarning(): void
    {
        $mpdf = new Mpdf();
        $mpdf->WriteHTML('<table autosize="1" rotate="90" repeat_header="1"><tr><td>a</td></tr></table><img rotate="90" alt="i">');

        $warnings = implode("\n", $mpdf->warnings());
        foreach (['"autosize"', '"rotate"', '"repeat_header"'] as $name) {
            self::assertStringContainsString($name, $warnings);
        }
    }

    /** @return iterable<string, array{string, int, string}> */
    public static function manyBarcodes(): iterable
    {
        foreach (['<barcode>', '<barcode/>'] as $tag) {
            foreach ([12, 16, 18, 20, 24] as $megabytes) {
                yield "$megabytes MB of $tag" => [$tag, $megabytes, '$m->WriteHTML($in);'];
            }
            yield "header of $tag" => [$tag, 8, '$m->SetHTMLHeader($in); $m->WriteHTML("x");'];
            yield "UTF-16 $tag" => [$tag, 9, '$m->WriteHTML("\xFF\xFE".mb_convert_encoding($in, "UTF-16LE", "UTF-8"));'];
        }
    }

    /** Closing each barcode makes the HTML longer, which counts against the memory too. */
    #[DataProvider('manyBarcodes')]
    public function testManyBarcodesEndInAPdfOrAnException(string $tag, int $megabytes, string $write): void
    {
        $script = 'require '.var_export(dirname(__DIR__, 2).'/vendor/autoload.php', true).';'
            .'$in = str_repeat('.var_export($tag, true).', '.intdiv($megabytes * 1048576, strlen($tag)).');'
            .'try { $m = new Papyrus\Compat\Mpdf(); '.$write.' $m->Output("", "S"); echo "pdf"; } catch (Papyrus\PapyrusException $e) { echo "caught"; }';
        $output = (string) shell_exec(escapeshellarg(PHP_BINARY).' -d memory_limit=128M -r '.escapeshellarg($script).' 2>&1');

        self::assertContains($output, ['pdf', 'caught']);
    }

    public function testWhatCharacterReferencesSpellIsNoPlaceholder(): void
    {
        $mpdf = new Mpdf();
        $mpdf->SetHeader('&#123;DATE '.str_repeat('Y', 65).'}|&#x7b;PAGENO}|&#123;page}');
        $mpdf->SetFooter('{pa&#103;es} &lbrace;nb&rbrace; {PAGENO}/{nb} {page}/{pages}');
        $mpdf->WriteHTML('x');

        $words = implode('', $this->words((string) $mpdf->Output('', 'S'))[0]);
        foreach (['{DATE'.str_repeat('Y', 65).'}', '{PAGENO}', '{page}', '{pages}', '{nb}1/11/1'] as $text) {
            self::assertStringContainsString($text, $words);
        }
    }

    public function testOnlyTheMarkersOfMpdfAreRead(): void
    {
        $mpdf = new Mpdf();
        $mpdf->WriteHTML('a<!--mpdfoo secret mpdf--><!--mpdf secret xmpdf--><!-- mpdf secret mpdf-->b'
            .'<!--mpdf <!-- note --> <pagebreak> mpdf-->c<!--mpdf<pagebreak>mpdf-->d<!--mpdf unended -->e<!--MPDF secret MPDF-->');

        self::assertSame([['ab'], ['c'], ['de']], $this->words((string) $mpdf->Output('', 'S')));
    }

    /** @return iterable<string, array{string}> */
    public static function manyMarkers(): iterable
    {
        yield 'openings without an end' => [str_repeat('<!--mpdf -->', 30_000)];
        yield 'an end that is none' => [str_repeat('<!--mpdf -->', 30_000).'xmpdf-->'];
        yield 'openings after the end' => [' mpdf-->'.str_repeat('<!--mpdf -->', 30_000)];
        yield 'ends that are none' => [str_repeat('<!--mpdf xmpdf-->', 30_000)];
        yield 'comments in openings, then a stray end' => [str_repeat('<!--mpdf <!--x--> ', 20_000).'--> mpdf-->'];
        yield 'openings holding an unended comment' => [str_repeat('<!--mpdf <!--x ', 20_000).'mpdf-->'];
        yield 'one long block' => ['<!--mpdf '.str_repeat('> m ', 300_000).' mpdf-->'];
    }

    #[DataProvider('manyMarkers')]
    public function testMpdfMarkersAreReadInLinearTime(string $html): void
    {
        self::assertLessThan(2.0, CpuTime::of(static fn () => (new Mpdf())->WriteHTML($html)));
    }

    public function testNullStandsForEmptyWhereMpdfCodeOftenPassesIt(): void
    {
        $mpdf = new Mpdf();
        $mpdf->SetTitle(null);
        $mpdf->SetAuthor(null);
        $mpdf->SetSubject(null);
        $mpdf->SetKeywords(null);
        $mpdf->SetHeader('H', null);
        $mpdf->SetFooter('F', null);
        $mpdf->SetHTMLHeader('HH', null);
        $mpdf->SetHTMLFooter('FF', null);
        $mpdf->WriteHTML(null);
        $mpdf->WriteHTML('x');

        self::assertSame(['x', 'HH', 'FF'], $this->words((string) $mpdf->Output('', 'S'))[0]);
    }

    public function testNullTextAndOpacityOfAWatermark(): void
    {
        file_put_contents($this->dir.'/w.png', self::png());
        $mpdf = new Mpdf();
        $mpdf->showWatermarkText = $mpdf->showWatermarkImage = true;
        $mpdf->SetWatermarkText('DRAFT', null);
        $mpdf->SetWatermarkImage($this->dir.'/w.png', null);
        $mpdf->WriteHTML('x');
        preg_match_all('~/ca ([0-9.]+)~', (string) $mpdf->Output('', 'S'), $found);
        self::assertSame(['0.2'], $found[1]);

        $mpdf->SetWatermarkText(null);
        self::assertStringNotContainsString('DRAFT', implode('', $this->words((string) $mpdf->Output('', 'S'))[0]));
    }

    /** A "</barcode>" appended to an unended tag would end it, and draw what was not there. */
    public function testAnUnendedBarcodeTagIsLeftAsItIs(): void
    {
        $mpdf = new Mpdf();
        $mpdf->WriteHTML('<p>a</p><barcode type="qr" value=1');

        self::assertStringNotContainsString(' re', implode('', array_column(PdfInspector::objects((string) $mpdf->Output('', 'S')), 'stream')));
        self::assertSame([], $mpdf->warnings());
    }

    public function testSavesToAFile(): void
    {
        $mpdf = new Mpdf();
        $mpdf->WriteHTML('x');

        self::assertNull($mpdf->Output($this->dir.'/out.pdf', Destination::FILE));
        self::assertStringStartsWith('%PDF-', (string) file_get_contents($this->dir.'/out.pdf'));
    }

    /** @return iterable<string, array{string}> */
    public static function badPaths(): iterable
    {
        yield 'phar' => ['phar:///tmp/a.phar/x.pdf'];
        yield 'php' => ['php://output'];
        yield 'filter' => ['compress.zlib://x.pdf'];
        yield 'data' => ['data:text/plain,x'];
        yield 'UNC' => ['\\\\host\\share\\a.pdf'];
        yield 'network' => ['//host/share/a.pdf'];
        yield 'NUL' => ["a\0.pdf"];
        yield 'newline' => ["a\r\nX-Header: 1.pdf"];
    }

    #[DataProvider('badPaths')]
    public function testFilesAreWrittenOnlyToLocalPaths(string $path): void
    {
        $this->expectException(PapyrusException::class);

        (new Mpdf())->Output($path, 'F');
    }

    public function testInlineOnTheCommandLinePrintsThePdf(): void
    {
        $mpdf = new Mpdf();
        $mpdf->WriteHTML('x');
        ob_start();
        $mpdf->Output();

        self::assertStringStartsWith('%PDF-', (string) ob_get_clean());
    }

    /** @return iterable<string, array{string, string, string}> destination, name, expected disposition */
    public static function responses(): iterable
    {
        yield 'inline' => ['I', '', "inline; filename=\"doc.pdf\"; filename*=UTF-8''doc.pdf"];
        yield 'download' => ['D', 'Invoice 7.pdf', "attachment; filename=\"Invoice 7.pdf\"; filename*=UTF-8''Invoice%207.pdf"];
        yield 'quotes and folders' => ['D', '../a/b\\x"; filename="evil.exe', "attachment; filename=\"x_; filename=_evil.exe\"; filename*=UTF-8''x%22%3B%20filename%3D%22evil.exe"];
        yield 'not ASCII' => ['D', 'Réçu.pdf', "attachment; filename=\"R____u.pdf\"; filename*=UTF-8''R%C3%A9%C3%A7u.pdf"];
    }

    #[DataProvider('responses')]
    public function testResponseHeaders(string $dest, string $name, string $disposition): void
    {
        [$body, $headers] = $this->request('$m->Output(base64_decode($_GET["n"]), $_GET["d"]);', "d=$dest&n=".rawurlencode(base64_encode($name)));

        self::assertStringStartsWith('%PDF-', (string) $body);
        self::assertContains('Content-Type: application/pdf', $headers);
        self::assertContains("Content-Disposition: $disposition", $headers);
        self::assertContains('Content-Length: '.strlen((string) $body), $headers);
    }

    /**
     * Runs $code in PHP's built-in web server, with a written Mpdf in $m.
     *
     * @return array{string, list<string>} body and headers
     */
    private function request(string $code, string $query = ''): array
    {
        $script = '<?php require '.var_export(dirname(__DIR__, 2).'/vendor/autoload.php', true).';'
            .'$m = new Papyrus\Compat\Mpdf(); $m->WriteHTML("x"); '.$code;
        file_put_contents($this->dir.'/index.php', $script);
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($socket);
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        $log = ['file', $this->dir.'/server.log', 'w'];
        $server = proc_open([PHP_BINARY, '-S', $address, '-t', $this->dir], [1 => $log, 2 => $log], $pipes);
        self::assertNotFalse($server);
        try {
            $body = false;
            for ($i = 0; $i < 100 && $body === false; $i++) {
                usleep(50_000);
                $body = @file_get_contents("http://$address/index.php?$query");
            }

            return [(string) $body, http_get_last_response_headers() ?? []];
        } finally {
            proc_terminate($server);
            proc_close($server);
        }
    }

    /** A red line. */
    private static function png(int $width = 1): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNC5', $width, 1, 8, 2, 0, 0, 0))
            .$chunk('IDAT', (string) gzcompress("\x00".str_repeat("\xFF\x00\x00", $width))).$chunk('IEND', '');
    }

    private static function call(Mpdf $mpdf, string $method): mixed
    {
        return $mpdf->$method();
    }

    private static function assign(Mpdf $mpdf, string $property): void
    {
        $mpdf->$property = true;
    }

    private static function read(Mpdf $mpdf, string $property): mixed
    {
        return $mpdf->$property;
    }

    private function written(Mpdf $mpdf, string $html): string
    {
        $mpdf->WriteHTML($html);

        return (string) $mpdf->Output('', 'S');
    }

    /** @return list<list<string>> */
    private function words(string $pdf): array
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }

        return array_map(static fn (array $page): array => array_column($page['words'], 'text'), PdfInspector::pages($pdf));
    }
}
