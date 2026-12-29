<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Document;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\LineBuilder;
use Papyrus\Pdf\PhpPdfFont;
use Papyrus\PdfResult;
use Papyrus\Style\ComputedStyle;
use Papyrus\Tests\EndToEnd\PdfInspector;
use Papyrus\Text\FontRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Hindi, Marathi and Sanskrit from HTML to PDF; the glyphs themselves are compared with HarfBuzz in the shaping tests. */
final class DevanagariTest extends TestCase
{
    private const string WORDS = 'हिन्दी विद्यार्थी राष्ट्र क्षत्रिय ज्ञान श्री कर्म प्रार्थना ज़िंदगी दुसऱ्या शृंगार हृदय कि है। सुखम् ॥ ॐ';

    private static function render(string $body, string $css = ''): PdfResult
    {
        return (new Document("<style>@page{size:A4;margin:20mm} body{margin:0} $css</style>$body"))
            ->created(new \DateTimeImmutable('2026-01-01T00:00:00Z'))->render();
    }

    /** @return list<string> */
    private static function words(PdfResult $result): array
    {
        if (!PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }

        return array_column(PdfInspector::pages($result->bytes())[0]['words'], 'text');
    }

    /** @return iterable<string, array{string}> */
    public static function styles(): iterable
    {
        yield 'sans' => ['font-family:sans-serif'];
        yield 'serif' => ['font-family:serif'];
        yield 'bold' => ['font-weight:bold'];
        yield 'letter spacing' => ['letter-spacing:1px'];
        yield 'justified' => ['text-align:justify;width:120px'];
    }

    #[Test]
    #[DataProvider('styles')]
    public function copiedTextEqualsTheSourceWithoutAnySetup(string $css): void
    {
        $result = self::render('<p>'.self::WORDS.'</p>', "p{{$css}}");

        self::assertSame([], $result->warnings());
        self::assertSame(self::WORDS, implode(' ', self::words($result)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function splitSyllables(): iterable
    {
        yield 'comment before a vowel sign' => ['क<!--x-->ि', 'कि'];
        yield 'two spans' => ['<span>क</span><span>ि</span>', '<span>कि</span>'];
        yield 'conjunct in bold' => ['क<b>्ष</b>', 'क्ष'];
        yield 'reph' => ['र्<span style="color:red">क</span>', 'र्क'];
        yield 'eyelash ra' => ["र्\u{200D}<span>य</span>", "र्\u{200D}य"];
        yield 'nukta' => ['ज<i>़</i>', 'ज़'];
    }

    #[Test]
    #[DataProvider('splitSyllables')]
    public function aSyllableIsNotTornByTheMarkupInsideIt(string $split, string $whole): void
    {
        $content = static fn (string $body): array => PdfInspector::contents(self::render("<p>$body</p>")->bytes());

        self::assertSame($content($whole), $content($split));
    }

    #[Test]
    public function aNarrowBoxNeverSplitsASyllable(): void
    {
        $words = self::words(self::render('<p>राष्ट्रक्षत्रियस्त्री</p>', 'p{width:1px;overflow-wrap:anywhere}'));

        self::assertSame(['रा', 'ष्ट्र', 'क्ष', 'त्रि', 'य', 'स्त्री'], $words);
    }

    #[Test]
    public function aDandaIsDrawnInTheFontOfTheLettersBeforeItInTheParagraph(): void
    {
        $fonts = new FontRegistry(new Warnings(), static fn (string $source): PhpPdfFont => PhpPdfFont::load($source));
        $names = [];
        foreach (['Bengali', 'Devanagari'] as $script) {
            $names[spl_object_id($fonts->primary(["Noto Serif $script"], 400, false))] = $script;
        }
        $dandas = static function (array ...$texts) use ($fonts, $names): array {
            $block = new Box(BoxKind::Block, new ComputedStyle());
            foreach ($texts as [$family, $text]) {
                $box = new Box(BoxKind::Text, new ComputedStyle(fontFamily: [$family]));
                $box->text = $text;
                $block->children[] = $box;
            }
            $found = [];
            foreach ((new LineBuilder($fonts))->lines($block, 1000.0) as $line) {
                foreach ($line->items as $item) {
                    if ($item->font !== null && str_contains($item->text, '।')) {
                        $found[] = $names[spl_object_id($item->font)] ?? 'other';
                    }
                }
            }

            return $found;
        };

        self::assertSame(['Devanagari'], $dandas(['Noto Serif Devanagari', 'हिन्दी'], ['serif', '।']));
        self::assertSame(['Bengali', 'Devanagari'], $dandas(['Noto Serif Bengali', 'বাংলা'], ['serif', '। '], ['Noto Serif Devanagari', 'हिन्दी'], ['serif', '।']));
        // Other paragraphs do not matter: without letters, the first font that has it is used.
        self::assertSame(['Bengali'], $dandas(['serif', '।']));
    }

    #[Test]
    public function listsAndPagesCountInDevanagari(): void
    {
        $css = '@page{@bottom-center{content:counter(page,devanagari)}} ol{list-style-type:devanagari}';

        self::assertEqualsCanonicalizing(['९.', 'क', '१०.', 'ख', '१'], self::words(self::render('<ol start="9"><li>क<li>ख</ol>', $css)));
    }
}
