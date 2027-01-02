<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\PageNumbering;
use Papyrus\Papyrus;
use Papyrus\PapyrusException;
use Papyrus\Style\CounterLetters;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Lists, headings and references numbered with letters, read back from the PDF. */
final class CounterLettersTest extends TestCase
{
    /** Scripts whose fonts are bundled */
    private const string BUNDLED = '/^(bengali|devanagari|marathi|arabic|maghrebi|persian|urdu|lower-|upper-)/';

    #[Test]
    public function banglaListsHeadingsAndReferencesUseLetters(): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
        $css = '@page { size: 400px 500px; margin: 50px; @bottom-center { content: counter(page, bengali-consonants) } }'
            .' h2 { counter-increment: part; font-size: 14px } h2::before { content: counter(part, bengali-vowels) ") " }'
            .' ol { list-style-type: bengali-consonants } a::after { content: " " target-counter(attr(href), part, bengali-vowels) }';
        $result = Papyrus::html("<style>$css</style><h2>ভূমিকা</h2><ol><li>বই<li>খাতা</ol><ol start=\"32\"><li>জল<li>ফল</ol>"
            .'<h2 id="end">শেষ</h2><p><a href="#end">দেখুন</a></p>')->render();

        self::assertSame([], $result->warnings());
        $file = (string) tempnam(sys_get_temp_dir(), 'papyrus');
        file_put_contents($file, $result->bytes());
        $text = (string) shell_exec('pdftotext -layout '.escapeshellarg($file).' -');
        unlink($file);
        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        self::assertSame(['অ)', 'ভূমিকা', 'ক.', 'বই', 'খ.', 'খাতা', 'হ.', 'জল', 'কক.', 'ফল', 'আ)', 'শেষ', 'দেখুন', 'আ', 'ক'], $words);
    }

    #[Test]
    public function pageNumberingTakesLetterStylesAndLabelsThePagesWithThem(): void
    {
        $result = Papyrus::html('<p>a</p><p style="break-before: page">b</p>')->footer('{page}')
            ->pageNumbering(PageNumbering::continuous('bengali-consonants'))->render();
        $labels = static fn (string $pdf): array => array_map(
            static fn (string $hex): string => (string) mb_convert_encoding((string) hex2bin($hex), 'UTF-8', 'UTF-16BE'),
            preg_match_all('~/P <FEFF([0-9A-F]+)>~i', $pdf, $m) > 0 ? $m[1] : [],
        );

        self::assertSame([], $result->warnings());
        self::assertSame(['ক', 'খ'], $labels($result->bytes()));
        foreach (['disc', 'klingon'] as $format) {
            try {
                PageNumbering::continuous($format);
                self::fail($format);
            } catch (PapyrusException $e) {
                self::assertStringContainsString('Unknown page number format', $e->getMessage());
            }
        }
        PageNumbering::continuous('none');
    }

    #[Test]
    public function everyLetterOfABundledScriptHasAGlyph(): void
    {
        $html = '';
        foreach (CounterLetters::names() as $name) {
            if (preg_match(self::BUNDLED, $name) === 1) {
                $html .= '<p>'.implode(' ', CounterLetters::alphabet($name) ?? []).'</p>';
            }
        }

        self::assertSame([], Papyrus::html($html)->render()->warnings());
        self::assertSame([], Papyrus::html("<style>body { font-family: 'Noto Serif' }</style>$html")->render()->warnings());
    }

    #[Test]
    public function anUnknownStyleInGeneratedContentWarnsAndWritesDecimals(): void
    {
        foreach (['p::before { content: counter(c, klingon) }', 'p::before { content: counters(c, ".", klingon) }',
            'a::after { content: target-counter(attr(href), c, klingon) }', 'a::after { content: target-counter(attr(href), page, klingon) }',
            '@page { @bottom-center { content: counter(page, klingon) } }', 'p { string-set: s counter(c, klingon) }'] as $css) {
            $warnings = Papyrus::html("<style>$css</style><p id=\"p\">x <a href=\"#p\">y</a></p>")->render()->warnings();

            self::assertStringContainsString('Unknown counter style "klingon"', implode("\n", $warnings), $css);
        }
        $css = '@page { @bottom-center { content: counter(page, bengali-consonants) } } p::before { content: counter(c, none) counter(c, upper-greek) }';
        self::assertSame([], Papyrus::html("<style>$css</style><p>x</p>")->render()->warnings());
    }

    #[Test]
    public function anUnknownStyleStillWarns(): void
    {
        $warnings = Papyrus::html('<ul style="list-style-type: klingon"><li>x</li></ul>')->render()->warnings();

        self::assertStringContainsString('klingon', implode("\n", $warnings));
    }
}
