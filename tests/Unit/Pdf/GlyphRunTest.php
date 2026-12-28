<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Pdf;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Paint\Command;
use Papyrus\Paint\DrawGlyphs;
use Papyrus\Paint\DrawText;
use Papyrus\Paint\Page;
use Papyrus\Pdf\Engine\Font\Ttf\TtfFile;
use Papyrus\Pdf\Metadata;
use Papyrus\Pdf\PhpPdfBackend;
use Papyrus\Pdf\PhpPdfFont;
use Papyrus\Style\Color;
use Papyrus\Text\GlyphRun;
use Papyrus\Text\Shaping\ShapedGlyph;
use PHPUnit\Framework\TestCase;

final class GlyphRunTest extends TestCase
{
    private const FONT = __DIR__.'/../../../resources/fonts/NotoSans-Regular.ttf';

    private PhpPdfFont $font;

    private TtfFile $ttf;

    protected function setUp(): void
    {
        $this->font = PhpPdfFont::load(self::FONT);
        $this->ttf = TtfFile::fromFile(self::FONT);
    }

    private function glyph(string $char, int $cluster, int $xOffset = 0, int $yOffset = 0, ?int $advance = null): ShapedGlyph
    {
        $gid = $this->ttf->glyphIdForChar((int) mb_ord($char, 'UTF-8'));

        return new ShapedGlyph($gid, $advance ?? $this->ttf->advanceWidth($gid), $xOffset, $yOffset, $cluster);
    }

    /** @param list<Command> $commands */
    private function render(array $commands): string
    {
        $page = new Page(400, 200);
        foreach ($commands as $command) {
            $page->add($command);
        }
        $backend = new PhpPdfBackend(new Warnings());
        $backend->addPage($page);

        return $backend->finish(new Metadata(created: new \DateTimeImmutable('2026-01-01')));
    }

    /** @param list<ShapedGlyph> $glyphs */
    private function draw(string $text, array $glyphs, float $y = 50, float $spacing = 0.0): DrawGlyphs
    {
        return new DrawGlyphs(20, $y, new GlyphRun($text, $glyphs), $this->font, 16, new Color(0, 0, 0), $spacing);
    }

    /** Every stream of the PDF, inflated where it is compressed. */
    private static function streams(string $pdf): string
    {
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $matches);

        return implode("\n", array_map(
            static fn (string $s): string => str_starts_with($s, "x\x9C") ? (string) gzuncompress($s) : $s,
            $matches[1],
        ));
    }

    private static function actualText(string $text): string
    {
        return '/Span << /ActualText <FEFF'.bin2hex((string) mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')).'>>> BDC';
    }

    public function testClustersCarryTheWholeTextInDrawingOrder(): void
    {
        $run = new GlyphRun('abcd', [
            new ShapedGlyph(1, 0, 0, 0, 1),
            new ShapedGlyph(2, 0, 0, 0, 1),
            new ShapedGlyph(3, 0, 0, 0, 3),
        ]);

        self::assertSame(['abc', 'd'], array_column($run->clusters(), 'text'));
        self::assertCount(2, $run->clusters()[0]['glyphs']);
    }

    public function testClusterInsideACharacterIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GlyphRun('é', [new ShapedGlyph(1, 0, 0, 0, 1)]);
    }

    public function testWidthAddsSpacingAfterEachCluster(): void
    {
        $run = new GlyphRun('ab', [new ShapedGlyph(1, 500, 0, 0, 0), new ShapedGlyph(2, 250, 0, 0, 0), new ShapedGlyph(3, 250, 0, 0, 1)]);

        self::assertEqualsWithDelta(14.0, $run->width(1000, 10, 2.0), 1e-9);
        self::assertSame($this->ttf->advanceWidth(36), $this->font->glyphAdvance(36));
    }

    public function testOneGlyphForOneClusterNeedsOnlyToUnicode(): void
    {
        $streams = self::streams($this->render([$this->draw('ab', [$this->glyph('a', 0), $this->glyph('b', 1)])]));

        self::assertStringNotContainsString('ActualText', $streams);
        $gid = sprintf('%04X', $this->ttf->glyphIdForChar(ord('a')));
        self::assertStringContainsString("<$gid> <0061>", $streams);
    }

    public function testOtherClustersAreMarkedWithTheirText(): void
    {
        $streams = self::streams($this->render([
            // Two glyphs for one character, then one glyph for another character's glyph.
            $this->draw('é', [$this->glyph('e', 0), $this->glyph('´', 0, -300, 100, 0)]),
            $this->draw('z', [$this->glyph('q', 0)], 80),
        ]));

        self::assertStringContainsString(self::actualText('é'), $streams);
        self::assertStringContainsString(self::actualText('z'), $streams);
        // The glyph of "q" must not come to read "z".
        self::assertStringContainsString(sprintf('<%04X> <0071>', $this->ttf->glyphIdForChar(ord('q'))), $streams);
        self::assertStringNotContainsString('> <007A>', $streams);
        self::assertMatchesRegularExpression('/[0-9.]+ Ts/', $streams);
    }

    public function testDrawnTextDoesNotTakeOverAClaimedGlyph(): void
    {
        $pdf = $this->render([
            new DrawGlyphs(20, 50, new GlyphRun('a', [$this->glyph('a', 0)]), $this->font, 16, new Color(0, 0, 0)),
            new DrawText(20, 80, 'a fi', $this->font, 16, new Color(0, 0, 0)),
        ]);

        self::assertStringContainsString(sprintf('<%04X> <0061>', $this->ttf->glyphIdForChar(ord('a'))), self::streams($pdf));
    }

    public function testUnknownGlyphIsRejected(): void
    {
        $this->expectException(\LogicException::class);

        $this->render([$this->draw('a', [new ShapedGlyph($this->font->glyphCount(), 0, 0, 0, 0)])]);
    }

    public function testOnlyUsedGlyphsAreEmbedded(): void
    {
        $pdf = $this->render([$this->draw('a', [$this->glyph('a', 0)])]);

        self::assertLessThan(filesize(self::FONT) / 4, strlen($pdf));
        self::assertMatchesRegularExpression('/\/W \[\d+ \[\d+\]\]/', $pdf);
    }

    public function testCopyingGivesTheSourceText(): void
    {
        if (trim((string) shell_exec('command -v pdftotext')) === '') {
            self::markTestSkipped('pdftotext is not installed.');
        }
        // The same glyph stands for different text, and offsets must not split the word.
        $pdf = $this->render([
            $this->draw('wxyz', [$this->glyph('a', 0), $this->glyph('a', 1), $this->glyph('a', 2), $this->glyph('a', 3)]),
            $this->draw('né née', [
                $this->glyph('n', 0),
                $this->glyph('e', 1), $this->glyph('´', 1, -300, 100, 0),
                $this->glyph(' ', 3),
                $this->glyph('n', 4),
                $this->glyph('e', 5), $this->glyph('´', 5, -300, 0, 0),
                $this->glyph('e', 7),
            ], 100),
        ]);
        $file = (string) tempnam(sys_get_temp_dir(), 'papyrus');
        try {
            file_put_contents($file, $pdf);
            $text = (string) shell_exec('pdftotext -enc UTF-8 '.escapeshellarg($file).' -');
        } finally {
            unlink($file);
        }

        self::assertSame(['wxyz', 'né née'], array_values(array_filter(explode("\n", trim($text, "\n\f")))));
    }
}
