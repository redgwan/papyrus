<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Paint\Bookmark;
use Papyrus\Paint\Command;
use Papyrus\Paint\Destination;
use Papyrus\Paint\DrawImage;
use Papyrus\Paint\DrawText;
use Papyrus\Paint\FillPolygon;
use Papyrus\Paint\FillRect;
use Papyrus\Paint\Image;
use Papyrus\Paint\Link;
use Papyrus\Paint\Page;
use Papyrus\Paint\StrokeLine;
use Papyrus\Pdf\Metadata;
use Papyrus\Pdf\PhpPdfBackend;
use Papyrus\Pdf\PhpPdfFont;
use Papyrus\Style\Color;
use PHPUnit\Framework\TestCase;

final class BackendTest extends TestCase
{
    private const TEXT = 'AVATAR office Résumé Счёт Ελληνικά';

    private Warnings $warnings;

    private static PhpPdfFont $font;

    /** @var list<string> */
    private array $files = [];

    public static function setUpBeforeClass(): void
    {
        self::$font = PhpPdfFont::load(dirname(__DIR__, 2).'/resources/fonts/NotoSans-Regular.ttf');
    }

    protected function setUp(): void
    {
        $this->warnings = new Warnings();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), array_filter($this->files, is_file(...)));
    }

    public function testDrawnWidthMatchesMeasuredWidth(): void
    {
        $pdf = $this->render([$this->text(self::TEXT, 40, 100, 18)]);
        $xml = $this->run_('pdftotext', ['-bbox', $this->file($pdf), '-']);

        preg_match_all('/<word xMin="([\d.]+)" yMin="[\d.]+" xMax="([\d.]+)"[^>]*>([^<]*)</', $xml, $m);
        self::assertSame(self::TEXT, implode(' ', $m[3]));
        self::assertEqualsWithDelta(40, (float) $m[1][0] / 0.75, 0.5);
        self::assertEqualsWithDelta(40 + self::$font->width(self::TEXT, 18), (float) end($m[2]) / 0.75, 0.5);
        // Every word starts where its measured prefix ends.
        $prefix = '';
        foreach ($m[3] as $i => $word) {
            self::assertEqualsWithDelta(40 + self::$font->width($prefix, 18), (float) $m[1][$i] / 0.75, 0.5, $word);
            $prefix .= $word.' ';
        }
    }

    public function testLetterSpacingKeepsKerning(): void
    {
        $pdf = $this->render([new DrawText(40, 100, 'AVATAR', self::$font, 32, new Color(0, 0, 0), 4)]);
        $xml = $this->run_('pdftotext', ['-bbox', $this->file($pdf), '-']);

        preg_match_all('/xMax="([\d.]+)"/', $xml, $m);
        $expected = 40 + self::$font->width('AVATAR', 32) + 5 * 4;
        self::assertEqualsWithDelta($expected, (float) end($m[1]) / 0.75, 0.5);
    }

    public function testTranslucentTextDoesNotLeakItsColorOrSpacing(): void
    {
        $red = new Color(1, 0, 0);
        $pdf = $this->render([
            new DrawText(10, 30, 'one', self::$font, 16, new Color(1, 0, 0, 0.5), 3),
            new DrawText(10, 60, 'two', self::$font, 16, $red, 3),
        ]);
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $m);
        $streams = array_map(static fn (string $s): string => (string) @gzuncompress($s), $m[1]);
        $content = implode("\n", array_filter($streams, static fn (string $s): bool => str_contains($s, " Tf\n")));

        // Both are set before the saved state, so they still hold for "two" after it is restored.
        $saved = strpos($content, "\nq\n");
        self::assertNotFalse($saved);
        self::assertLessThan($saved, strpos($content, '1 0 0 rg'));
        self::assertLessThan($saved, strpos($content, '2.25 Tc'));
    }

    public function testSpacingAfterTranslucentKernedTextIsNotLeft(): void
    {
        $pdf = $this->render([
            new DrawText(10, 30, 'AVATAR', self::$font, 20, new Color(0, 0, 0, 0.5), 10),
            $this->text('next', 10, 80, 20),
        ]);
        $xml = $this->run_('pdftotext', ['-bbox', $this->file($pdf), '-']);

        preg_match_all('/xMax="([\d.]+)"[^>]*>next</', $xml, $m);
        self::assertCount(1, $m[1]);
        self::assertEqualsWithDelta(10 + self::$font->width('next', 20), (float) implode('', $m[1]) / 0.75, 0.5);
    }

    public function testZeroWidthStrokeDrawsNothing(): void
    {
        $empty = $this->renderWith(new Metadata(created: new \DateTimeImmutable('2026-01-01')), []);
        $stroke = new StrokeLine(0, 0, 100, 0, 0, new Color(0, 0, 0));

        self::assertSame($empty, $this->renderWith(new Metadata(created: new \DateTimeImmutable('2026-01-01')), [$stroke]));
    }

    public function testOnlySafeLinkSchemesAreWritten(): void
    {
        $allowed = ['http://a.test/', 'HTTPS://b.test/', 'mailto:c@d.test', 'tel:+123'];
        $dropped = ['javascript:alert(1)', " Java\tScript:alert(2)", "\x01file:///etc/passwd", 'data:text/html,x', 'page.html'];
        $pdf = $this->render(array_map(
            static fn (string $target): Link => new Link(0, 0, 10, 10, $target),
            [...$allowed, ...$dropped],
        ));

        self::assertSame(count($allowed), substr_count($pdf, '/S /URI'));
        self::assertCount(count($dropped), $this->warnings->all());
    }

    public function testTextExtractsAndMetadataIsWritten(): void
    {
        $pdf = $this->renderWith(
            new Metadata(title: 'Счёт', author: 'A', language: 'ru'),
            [$this->text(self::TEXT, 10, 40), $this->text("bad \xFF byte", 10, 80)],
        );
        $file = $this->file($pdf);

        $text = $this->run_('pdftotext', [$file, '-']);
        self::assertStringContainsString(self::TEXT, $text);
        self::assertStringContainsString('byte', $text);
        $info = $this->run_('pdfinfo', [$file]);
        self::assertMatchesRegularExpression('/Title:\s+Счёт/u', $info);
        self::assertMatchesRegularExpression('/Producer:\s+Papyrus/', $info);
        self::assertMatchesRegularExpression('/Page size:\s+300 x 225 pts/', $info);
        self::assertStringContainsString('/Lang (ru)', $pdf);
    }

    public function testHashAndTopLeadToTheFirstPage(): void
    {
        $pdf = $this->render([], [new Link(10, 10, 100, 20, '#'), new Link(10, 40, 100, 20, '#Top')]);

        self::assertSame([], $this->warnings->all());
        self::assertSame(2, substr_count($pdf, '/Dest (#top)'));
        self::assertStringContainsString('(top)', $this->render([new Destination('top', 0, 50)], [new Link(10, 40, 100, 20, '#top')]));
    }

    public function testInternalLinkToALaterPageAndOutline(): void
    {
        $pdf = $this->render(
            [
                new Bookmark(1, 'Start', 0, 0),
                new Link(10, 10, 100, 20, '#end'),
                new Link(10, 40, 100, 20, '#nowhere'),
                new Link(10, 70, 100, 20, 'https://example.com/a b'),
            ],
            [new Destination('end', 0, 50), new Bookmark(2, 'Конец', 0, 50)],
        );
        $file = $this->file($pdf);

        self::assertSame(['Link to a missing anchor: #nowhere'], $this->warnings->all());
        self::assertSame(1, substr_count($pdf, '/Dest (end)'));
        self::assertStringNotContainsString('(nowhere)', $pdf);
        self::assertStringContainsString('/URI (https://example.com/a%20b)', $pdf);
        self::assertStringContainsString('/Outlines', $pdf);
        self::assertStringContainsString('/Title (Start)', $pdf);
        self::assertMatchesRegularExpression('/2 \[ XYZ\s+0\s+188\s+\S+\s*\] "end"/', $this->run_('pdfinfo', ['-dests', $file]));
    }

    /** Metadata without a creation date means "now"; only a fixed date gives identical bytes. */
    public function testOutputIsDeterministic(): void
    {
        $commands = fn (): array => [
            $this->text(self::TEXT, 10, 40),
            new FillRect(0, 0, 10, 10, new Color(0, 0, 1, 0.3)),
            new DrawImage(0, 0, 10, 10, $this->image('png')),
            new Bookmark(1, 'x', 0, 0),
        ];
        $metadata = new Metadata(created: new \DateTimeImmutable('2026-01-02 03:04:05 UTC'));

        $first = $this->renderWith($metadata, $commands());
        // Measuring other text in between must not change the embedded subset.
        self::$font->width('QXZ', 10);
        self::assertSame($first, $this->renderWith($metadata, $commands()));
        self::assertStringContainsString('D:20260102030405', $first);
    }

    public function testShapesAndImagesLandWhereAsked(): void
    {
        $png = $this->image('png');
        $pdf = $this->render([
            new FillRect(20, 20, 60, 40, new Color(1, 0, 0)),
            new FillRect(100, 20, 60, 40, new Color(0, 0, 1, 0.5)),
            new FillPolygon([[180, 20], [240, 20], [180, 60]], new Color(0, 1, 0)),
            new StrokeLine(20, 90, 380, 90, 6, new Color(0, 0, 0), [12, 6], true),
            new DrawImage(20, 120, 40, 40, $png),
            new DrawImage(80, 120, 40, 40, $png),
            new DrawImage(140, 120, 40, 40, $this->image('jpeg')),
        ]);
        self::assertSame(2, substr_count($pdf, '/Subtype /Image'));

        $prefix = $this->file('');
        // At 96 dpi one CSS pixel is one image pixel.
        $this->run_('pdftoppm', ['-r', '96', '-png', '-singlefile', $this->file($pdf), $prefix]);
        $this->files[] = $prefix.'.png';
        $page = imagecreatefrompng($prefix.'.png');
        self::assertNotFalse($page);
        $rgb = static fn (int $x, int $y): array => array_values(array_slice(imagecolorsforindex($page, (int) imagecolorat($page, $x, $y)), 0, 3));

        self::assertSame([255, 0, 0], $rgb(50, 40));
        self::assertEqualsWithDelta([127, 127, 255], $rgb(130, 40), 2);
        self::assertSame([0, 255, 0], $rgb(190, 30));
        self::assertSame([0, 0, 0], $rgb(26, 90));
        foreach ([40, 100, 160] as $x) {
            self::assertEqualsWithDelta([255, 128, 0], $rgb($x, 140), 3);
        }
        self::assertSame([255, 255, 255], $rgb(200, 140));
    }

    public function testUnknownCommandIsRejected(): void
    {
        $this->expectException(\LogicException::class);
        $this->render([new class implements Command {}]);
    }

    private function text(string $text, float $x, float $y, float $size = 16): DrawText
    {
        return new DrawText($x, $y, $text, self::$font, $size, new Color(0, 0, 0));
    }

    private function image(string $format): Image
    {
        $gd = imagecreatetruecolor(8, 8);
        imagefill($gd, 0, 0, (int) imagecolorallocate($gd, 255, 128, 0));
        ob_start();
        $format === 'png' ? imagepng($gd) : imagejpeg($gd, null, 100);

        return new Image((string) ob_get_clean(), 8, 8);
    }

    /** @param list<Command> ...$pages */
    private function render(array ...$pages): string
    {
        return $this->renderWith(new Metadata(), ...$pages);
    }

    /** @param list<Command> ...$pages */
    private function renderWith(Metadata $metadata, array ...$pages): string
    {
        $backend = new PhpPdfBackend($this->warnings);
        foreach ($pages as $commands) {
            $page = new Page(400, 300);
            array_map($page->add(...), $commands);
            $backend->addPage($page);
        }

        return $backend->finish($metadata);
    }

    private function file(string $contents): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'papyrus');
        file_put_contents($path, $contents);

        return $this->files[] = $path;
    }

    /** @param list<string> $arguments */
    private function run_(string $tool, array $arguments): string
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
