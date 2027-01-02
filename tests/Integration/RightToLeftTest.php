<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Document;
use Papyrus\PapyrusException;
use Papyrus\Pdf\PhpPdfFont;
use Papyrus\PdfResult;
use Papyrus\Tests\EndToEnd\PdfInspector;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Right-to-left text from HTML to PDF: where things end up, and what can be copied. */
final class RightToLeftTest extends TestCase
{
    /** A4 less the margins, in points */
    private const float LEFT = 56.69;

    private const float RIGHT = 538.58;

    private static function render(string $body, string $css = ''): PdfResult
    {
        return (new Document("<style>@page{size:A4;margin:20mm} body{margin:0} p,ul,ol{margin-top:0} $css</style>$body"))
            ->created(new \DateTimeImmutable('2026-01-01T00:00:00Z'))->render();
    }

    /** @return array<int|string, array{float, float}> Word => left and right edge */
    private static function words(PdfResult $result): array
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
        $words = [];
        foreach (PdfInspector::pages($result->bytes())[0]['words'] as $word) {
            // With positions, poppler gives a word's characters from left to right.
            $text = $word['text'];
            if (preg_match('/[\x{0590}-\x{06FF}]/u', $text) === 1) {
                $text = implode('', array_reverse(mb_str_split($text)));
            }
            $words[$text] = [$word['x0'], $word['x1']];
        }

        return $words;
    }

    /** @param list<string> $expected Words from left to right */
    private static function assertLeftToRight(array $expected, PdfResult $result): void
    {
        $words = self::words($result);
        $found = [];
        foreach ($expected as $word) {
            self::assertArrayHasKey($word, $words);
            $found[$word] = $words[$word][0];
        }
        asort($found);

        self::assertSame($expected, array_map(strval(...), array_keys($found)));
        self::assertSame([], $result->warnings());
    }

    #[Test]
    public function wordsOfARightToLeftParagraphStartAtTheRight(): void
    {
        $result = self::render('<p dir="rtl">אחד two שלוש 45 ארבע</p>');

        self::assertLeftToRight(['ארבע', '45', 'שלוש', 'two', 'אחד'], $result);
        self::assertEqualsWithDelta(self::RIGHT, self::words($result)['אחד'][1], 0.5);
    }

    #[Test]
    public function rightToLeftWordsInLeftToRightTextAreReordered(): void
    {
        $result = self::render('<p>start مرحبا بكم עולם end</p>');

        self::assertLeftToRight(['start', 'עולם', 'بكم', 'مرحبا', 'end'], $result);
        self::assertEqualsWithDelta(self::LEFT, self::words($result)['start'][0], 0.5);
    }

    #[Test]
    public function eachLineIsReorderedOnItsOwn(): void
    {
        $result = self::render('<p>one אבג דהו זחט two</p>', 'p{width:90px}');
        $words = self::words($result);
        $tops = array_column(PdfInspector::pages($result->bytes())[0]['words'], 'y0', 'text');

        self::assertGreaterThan(1, count(array_unique(array_map(round(...), $tops))));
        // אבג is on the first line, right of what follows it there.
        self::assertGreaterThan($words['one'][1], $words['אבג'][0]);
    }

    #[Test]
    public function alignmentFollowsTheDirection(): void
    {
        $result = self::render('<div dir="rtl"><p>start</p><p style="text-align:end">end</p><p style="text-align:left">left</p></div>'
            .'<p style="text-align:end">other</p>');
        $words = self::words($result);

        self::assertEqualsWithDelta(self::RIGHT, $words['start'][1], 0.5);
        self::assertEqualsWithDelta(self::LEFT, $words['end'][0], 0.5);
        self::assertEqualsWithDelta(self::LEFT, $words['left'][0], 0.5);
        self::assertEqualsWithDelta(self::RIGHT, $words['other'][1], 0.5);
    }

    #[Test]
    public function listsAreIndentedAndNumberedOnTheRight(): void
    {
        $words = self::words(self::render('<ol dir="rtl"><li>אחד</li></ol>'));

        // 40px of padding, in points
        self::assertEqualsWithDelta(self::RIGHT - 30, $words['אחד'][1], 0.5);
        self::assertGreaterThan($words['אחד'][1], $words['.1'][0] ?? $words['1.'][0]);
    }

    #[Test]
    public function anAuthorsPaddingBeatsTheDefaultOneOnEitherSide(): void
    {
        $words = self::words(self::render('<ul dir="rtl"><li>אחד</li></ul><ul><li>two</li></ul>', 'ul{padding:0}'));

        self::assertEqualsWithDelta(self::RIGHT, $words['אחד'][1], 0.5);
        self::assertEqualsWithDelta(self::LEFT, $words['two'][0], 0.5);
    }

    #[Test]
    public function aNarrowBlockStandsAtTheStartOfItsContainer(): void
    {
        $words = self::words(self::render('<div dir="rtl"><div style="width:100px">אבג</div></div>'));

        self::assertEqualsWithDelta(self::RIGHT, $words['אבג'][1], 0.5);
    }

    #[Test]
    public function dirAutoFollowsTheFirstLetter(): void
    {
        $words = self::words(self::render(
            '<p dir="auto">12 (אבג) x</p><p dir="auto">lead <b>אבג</b></p><p dir="auto"><span dir="ltr">abc</span> דהו</p>',
        ));

        self::assertEqualsWithDelta(self::RIGHT, $words['12'][1], 0.5);
        self::assertEqualsWithDelta(self::LEFT, $words['lead'][0], 0.5);
        // The span has a direction of its own, so the Hebrew word decides.
        self::assertEqualsWithDelta(self::RIGHT, $words['abc'][1], 0.5);
    }

    #[Test]
    public function bdiKeepsTheTextAroundItInPlaceAndBdoOverridesIt(): void
    {
        self::assertLeftToRight(['אבג', '3:', 'x'], self::render('<p><bdi>אבג</bdi> 3: x</p>'));
        self::assertLeftToRight(['fed', 'cba'], self::render('<p><bdo dir="rtl">abc def</bdo></p>'));
    }

    #[Test]
    public function aLinkThatReorderingSplitsCoversEachPartOnce(): void
    {
        $whole = self::render('<p>one <a href="https://example.com/">אבג דהו</a> two</p>');
        $split = self::render('<p>one <a href="https://example.com/">two אבג</a> דהו three</p>');

        self::assertSame(1, substr_count($whole->bytes(), '/Subtype /Link'));
        self::assertSame(2, substr_count($split->bytes(), '/Subtype /Link'));
    }

    #[Test]
    public function arabicTextIsCopiedAsItWasWritten(): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
        $text = 'السلام عليكم ورحمة الله لا إله';
        $file = (string) tempnam(sys_get_temp_dir(), 'rtl');
        file_put_contents($file, self::render("<p dir=\"rtl\">$text</p>")->bytes());
        exec('pdftotext '.escapeshellarg($file).' -', $lines);
        unlink($file);

        self::assertSame($text, trim(preg_replace('/[\x{202A}-\x{202E}\f]/u', '', implode("\n", $lines)) ?? ''));
    }

    #[Test]
    public function arabicGetsNoLetterSpacing(): void
    {
        $plain = self::words(self::render('<p>متصلة</p>'));
        $spaced = self::words(self::render('<p style="letter-spacing:5px">متصلة</p>'));

        self::assertSame($plain, $spaced);
    }

    #[Test]
    public function theLangAttributePicksTheFormsOfTheLanguageAndIsInherited(): void
    {
        $pages = static fn (string $body, string $css = ''): array => PdfInspector::contents(self::render($body, $css)->bytes());
        $digits = '<p><span>۴۶۷</span></p>';
        $urdu = $pages("<div lang=\"ur\">$digits</div>");

        self::assertNotSame($pages($digits), $urdu);
        self::assertSame($urdu, $pages("<html lang=\"ur\">$digits</html>"));
        // The nearest ancestor decides, and an empty value says that the language is not known.
        self::assertSame($pages($digits), $pages("<div lang=\"ur\"><div lang=\"en\">$digits</div></div>"));
        self::assertSame($pages($digits), $pages("<div lang=\"ur\"><div lang=\"\">$digits</div></div>"));
        // Two elements alike but for the language share neither style nor glyphs.
        $both = self::render('<p lang="ur">۴۶۷</p><p>۴۶۷</p>');
        $same = self::render('<p>۴۶۷</p><p>۴۶۷</p>');
        self::assertNotSame(PdfInspector::contents($same->bytes()), PdfInspector::contents($both->bytes()));
        self::assertSame([], $both->warnings());
    }

    /** Nastaliq kerns across spaces, so a line is narrower than its words added up. */
    #[Test]
    public function aLineThatFitsAsAWholeIsNotBroken(): void
    {
        $text = 'تمام قارئین اور طلبہ کو اطلاع دی جاتی ہے کہ ہماری سالانہ کتابی نمائش فروری میں منعقد ہوگی۔ نمائش تین دن';
        $font = PhpPdfFont::load(dirname(__DIR__, 2).'/resources/fonts/NotoNastaliqUrdu-Regular.ttf');
        $whole = $font->width($text, 17, 'ur');
        $words = array_sum(array_map(static fn (string $word): float => $font->width($word, 17, 'ur'), explode(' ', $text)))
            + substr_count($text, ' ') * $font->width(' ', 17, 'ur');
        self::assertLessThan($words - 2, $whole);

        $lines = static fn (float $width): int => count(array_unique(array_map(
            static fn (array $word): int => (int) round($word['y1'] / 20),
            PdfInspector::pages(self::render(
                "<p dir=\"rtl\" lang=\"ur\" style=\"width:{$width}px\">$text</p>",
                "p{font:17px/3 'Noto Nastaliq Urdu'}",
            )->bytes())[0]['words'],
        )));
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
        self::assertSame(1, $lines($whole + 0.1));
        self::assertSame(2, $lines($whole - 0.5));
    }

    #[Test]
    public function logicalPropertiesEqualThePhysicalSidesTheDirectionGives(): void
    {
        $page = static fn (string $direction, string $css): array => PdfInspector::contents(
            self::render("<div dir=\"$direction\"><p>אבג</p></div>", ":root{--w:7px 9px;--b:3px solid red} p{{$css}}")->bytes(),
        );
        foreach (['ltr' => ['left', 'right'], 'rtl' => ['right', 'left']] as $direction => [$start, $end]) {
            foreach ([
                'border-inline-start:3px solid red' => "border-$start:3px solid red",
                'border-inline-end:var(--b)' => "border-$end:3px solid red",
                'border:1px solid; border-inline-end-width:8px' => "border:1px solid; border-$end-width:8px",
                'margin-inline:var(--w)' => "margin-$start:7px; margin-$end:9px",
                'padding-inline:5px 11px' => "padding-$start:5px; padding-$end:11px",
                'padding-block:var(--w)' => 'padding-top:7px; padding-bottom:9px',
                'border-block:var(--b)' => 'border-top:3px solid red; border-bottom:3px solid red',
                'border-inline:2px solid; border-inline-style:var(--x, dashed)' => 'border-left:2px dashed; border-right:2px dashed',
                // Physical and logical block sides are the same sides, so the later one wins.
                'margin-block-start:30px; margin-top:4px' => 'margin-top:4px',
                "margin-inline-start:100px; margin:0" => 'margin:0',
                "margin:0; margin-inline-start:100px; margin-$start:3px" => "margin:0; margin-$start:3px",
                "margin-$start:3px !important; margin-inline-start:100px" => "margin-$start:3px",
                "margin-inline-start:100px; margin-$start:1px; margin-inline-start:20px" => "margin-$start:20px",
            ] as $logical => $physical) {
                self::assertSame($page($direction, $physical), $page($direction, $logical), "$direction $logical");
            }
        }
    }

    #[Test]
    public function justifyingWidensTheSpacesAndNothingElse(): void
    {
        $result = self::render('<p dir="rtl">אבג <b>דהו</b>, זחט חטי יכלמנסעפצקרשת</p>', 'p{text-align:justify;width:220px;font-size:20px}');

        // The comma touches the bold word, so the two are read as one, and the space is after them.
        $words = self::words($result);
        self::assertArrayHasKey('דהו,', $words);
        self::assertGreaterThan(14, $words['אבג'][0] - $words['דהו,'][1]);
        self::assertEqualsWithDelta(self::LEFT, $words['חטי'][0], 0.5);
    }

    #[Test]
    public function aLeftToRightOverrideDrawsHebrewInTheOrderItIsWritten(): void
    {
        // words() turns a Hebrew word round; drawn as written, the first letter is on the left.
        $words = self::words(self::render('<p><bdo dir="ltr">שלום</bdo></p>'));

        self::assertArrayHasKey('םולש', $words);
    }

    #[Test]
    public function logicalAndPhysicalSidesShareOneCascade(): void
    {
        $page = static fn (string $css, string $style = ''): array => PdfInspector::contents(
            self::render("<p dir=\"rtl\"$style>אבג</p>", $css)->bytes(),
        );
        $none = $page('');

        self::assertSame($none, $page('p{margin-inline-start:100px} p{margin-right:0}'));
        self::assertSame($none, $page('p{margin-inline-start:100px}', ' style="margin:0"'));
        self::assertSame($none, $page('p{margin:0 !important} p.x, p{margin-inline-start:100px}'));
        self::assertSame($page('p{margin-right:7px}'), $page('p{margin-inline-start:7px !important}', ' style="margin-right:100px"'));
    }

    #[Test]
    public function revertGivesBackTheIndentOfAList(): void
    {
        $x = static fn (string $css): float => self::words(self::render('<ul><li>X</li></ul>', "ul{list-style:none} $css"))['X'][0];

        // 40px
        foreach (['padding-left:revert', 'padding:revert', 'all:revert;list-style:none', 'padding-inline-start:revert'] as $revert) {
            self::assertEqualsWithDelta(self::LEFT + 30, $x("ul{padding:0} ul{{$revert}}"), 0.5, $revert);
        }
    }

    #[Test]
    public function aLanguageThatIsNoTagIsRefusedWhereverItIsWritten(): void
    {
        $result = self::render('<p>a</p>', 'p{-x-lang:"'.str_repeat('a', 100).'"}');

        self::assertStringContainsString('-x-lang', implode("\n", $result->warnings()));
        self::assertSame([], self::render('<p>a</p>', 'p{-x-lang:"ur-PK"}')->warnings());
    }

    #[Test]
    public function marginBoxesTakeTheDirectionOfTheDocument(): void
    {
        $result = self::render('<html dir="rtl"><p>x</p></html>', '@page{@bottom-center{content:"עמוד 7"}}');

        self::assertLeftToRight(['7', 'עמוד'], $result);
    }

    #[Test]
    public function aParagraphThatWouldTakeTooLongToResolveIsRefused(): void
    {
        $this->expectException(PapyrusException::class);

        self::render('<p>'.str_repeat('א ', 120_000).'</p>');
    }

    #[Test]
    public function textThatChangesDirectionTooOftenIsRefused(): void
    {
        $this->expectException(PapyrusException::class);

        self::render('<p>'.str_repeat('אa', 30_000).'</p>');
    }

    #[Test]
    public function deeplyNestedDirectionsRender(): void
    {
        $result = self::render(str_repeat('<span dir="rtl"><bdo dir="ltr">', 90).'אבג abc'.str_repeat('</bdo></span>', 90));

        self::assertSame(1, $result->pageCount());
    }

    #[Test]
    public function an_invoice_table_runs_from_right_to_left(): void
    {
        $result = self::render('<div dir="rtl"><table style="width:100%"><tr><th>פריט</th><th>כמות</th><th>INV-7</th></tr>'
            .'<tr><td>נייר</td><td>12</td><td>1,250.00</td></tr></table></div>');

        self::assertLeftToRight(['INV-7', 'כמות', 'פריט'], $result);
        self::assertLeftToRight(['1,250.00', '12', 'נייר'], $result);
    }

    /** Fonts that kern across spaces: a cell is as wide as its text is drawn. */
    #[Test]
    public function a_cell_with_nastaliq_is_measured_as_it_is_drawn(): void
    {
        $result = self::render('<table dir="rtl" lang="ur" style="border-spacing:0"><tr><td>کتابی نمائش فروری میں</td><td>x</td></tr></table>',
            'td { padding:0; font:20px/3 "Noto Nastaliq Urdu", "Noto Sans" }');
        $words = self::words($result);
        $end = $words['x'][1];
        unset($words['x']);

        self::assertCount(4, $words);
        self::assertEqualsWithDelta($end, min(PHP_INT_MAX, ...array_column($words, 0)), 0.5);
    }

    #[Test]
    public function manySmallPiecesFailCleanly(): void
    {
        $script = <<<'PHP'
            require $argv[1];
            try {
                echo Papyrus\Papyrus::html('<p>'.str_repeat("<span dir=rtl>a\u{05D0}</span>", 45000))->render()->pageCount();
            } catch (Papyrus\PapyrusException $error) {
                echo 'refused: ', $error->getMessage();
            }
            PHP;
        $process = proc_open(
            [PHP_BINARY, '-d', 'memory_limit=128M', '-r', $script, '--', dirname(__DIR__, 2).'/vendor/autoload.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);

        self::assertSame(0, proc_close($process), $output);
        self::assertStringStartsWith('refused: ', $output);
    }
}
