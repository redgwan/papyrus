<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Css\Parser;
use Papyrus\Css\StyleSheet;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Paged\PageRenderer;
use Papyrus\Paged\PageSetup;
use Papyrus\Pdf\Metadata;
use Papyrus\Pdf\PhpPdfBackend;
use Papyrus\Pdf\PhpPdfFont;
use Papyrus\Style\BorderStyle;
use Papyrus\Style\Color;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;
use Papyrus\Text\FontRegistry;
use PHPUnit\Framework\TestCase;

final class PagedTest extends TestCase
{
    /** @param array<string, mixed> $style */
    private static function block(string $text, array $style = []): Box
    {
        $box = new Box(BoxKind::Block, new ComputedStyle(...['display' => 'block', ...$style]));
        $child = new Box(BoxKind::Text, new ComputedStyle());
        $child->text = $text;
        $box->children = [$child];

        return $box;
    }

    public function testPagesCarryTheirNumbersInReadingOrder(): void
    {
        $warnings = new Warnings();
        $fonts = new FontRegistry($warnings, static fn (string $source, bool $isBytes): PhpPdfFont => PhpPdfFont::load($source));
        $sheet = new StyleSheet();
        (new Parser($warnings))->parse('@page { size: A5; margin: 18mm;
            @top-left { content: "Annual report"; color: #666; border-bottom: 1px solid #999; vertical-align: bottom }
            @bottom-right { content: "Sheet " counter(page) " of " counter(pages); font-size: 11px } }
            @page :first { @top-left { content: none } }', $sheet);

        $root = new Box(BoxKind::Block, new ComputedStyle(display: 'block'));
        for ($i = 1; $i <= 60; $i++) {
            $root->children[] = self::block("Paragraph $i. ".str_repeat('The quick brown fox jumps over the lazy dog. ', 3), [
                'marginBottom' => new Length(8),
                'borderLeftWidth' => 3.0,
                'borderLeftStyle' => BorderStyle::Solid,
                'borderLeftColor' => new Color(0.2, 0.4, 0.8),
                'paddingLeft' => new Length(6),
            ]);
        }
        $setup = new PageSetup(
            header: self::block('Header {page}/{pages}', ['textAlign' => 'right']),
            footer: self::block('Footer {page}', ['textAlign' => 'center']),
            pageRules: $sheet->pages,
        );

        $backend = new PhpPdfBackend($warnings);
        $count = (new PageRenderer($fonts, $warnings))->render($root, $setup, $backend);
        $pdf = $backend->finish(new Metadata());

        self::assertSame([], $warnings->all());
        self::assertGreaterThan(2, $count);
        self::assertStringStartsWith('%PDF-', $pdf);
        if (trim((string) shell_exec('command -v pdftotext')) === '') {
            self::markTestSkipped('pdftotext is not installed');
        }

        $file = tempnam(sys_get_temp_dir(), 'papyrus');
        file_put_contents($file, $pdf);
        $text = (string) shell_exec('pdftotext -layout '.escapeshellarg($file).' -');
        unlink($file);

        $pages = explode("\f", rtrim($text, "\f\n"));
        self::assertCount($count, $pages);
        $numbers = [];
        foreach ($pages as $i => $page) {
            $number = $i + 1;
            self::assertStringContainsString("Header $number/$count", $page);
            self::assertStringContainsString("Footer $number", $page);
            self::assertStringContainsString("Sheet $number of $count", $page);
            self::assertSame($number > 1, str_contains($page, 'Annual report'));
            self::assertLessThan(strpos($page, 'Paragraph'), strpos($page, "Header $number/"));
            self::assertGreaterThan(strrpos($page, 'Paragraph'), strpos($page, "Footer $number"));
            preg_match_all('/Paragraph (\d+)\./', $page, $matches);
            array_push($numbers, ...array_map(intval(...), $matches[1]));
        }
        self::assertSame(range(1, 60), $numbers);
    }
}
