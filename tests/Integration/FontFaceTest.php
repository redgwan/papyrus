<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Papyrus;
use PHPUnit\Framework\TestCase;

final class FontFaceTest extends TestCase
{
    private const string SERIF = 'NotoSerif-Regular.ttf';

    private const string SANS = 'NotoSans-Regular.ttf';

    /** @var list<string> Files and directories to remove */
    private array $paths = [];

    protected function tearDown(): void
    {
        foreach (array_reverse($this->paths) as $path) {
            is_dir($path) ? @rmdir($path) : @unlink($path);
        }
    }

    public function testDeclaredFaceIsEmbeddedAndUsed(): void
    {
        $root = $this->site(['brand.ttf' => self::SERIF]);
        $result = $this->render($root, $this->brandFace('url(brand.ttf) format("truetype")'), '<p style="font-family: Brandy">Branded text</p>');

        self::assertSame([], $result->warnings());
        self::assertStringContainsString('NotoSerif', $result->bytes());
        self::assertStringNotContainsString('NotoSans', $result->bytes());
        $this->assertPdfFontsListed($result->bytes(), 'NotoSerif');
    }

    public function testLocalSourceIsSkippedSilently(): void
    {
        $root = $this->site(['brand.ttf' => self::SERIF]);
        $result = $this->render($root, $this->brandFace('local("Brandy"), url(brand.ttf)'), '<p style="font-family: Brandy">Branded text</p>');

        self::assertSame([], $result->warnings());
        self::assertStringContainsString('NotoSerif', $result->bytes());
    }

    public function testDataUrlIsAccepted(): void
    {
        $data = 'data:font/ttf;base64,'.base64_encode((string) file_get_contents(self::fontPath(self::SERIF)));
        $root = $this->site([]);
        $result = $this->render($root, $this->brandFace("url($data)"), '<p style="font-family: Brandy">Branded text</p>');

        self::assertSame([], $result->warnings());
        self::assertStringContainsString('NotoSerif', $result->bytes());
    }

    public function testWoffSourceIsSkippedWithAWarningNamingTheFormat(): void
    {
        $root = $this->site(['brand.woff2' => self::SERIF]);
        $result = $this->render($root, $this->brandFace('url(brand.woff2) format("woff2")'), '<p style="font-family: Brandy">Branded text</p>');

        self::assertContains('Skipped the "woff2" source of @font-face "Brandy": only TrueType and OpenType fonts are supported', $result->warnings());
        self::assertContains('Ignored @font-face rule for "Brandy": no usable src', $result->warnings());
        self::assertStringNotContainsString('NotoSerif', $result->bytes());
        self::assertStringContainsString('Branded text', $this->text($result->bytes()));
    }

    public function testFaceOutsideTheBaseDirectoryIsRefused(): void
    {
        $root = $this->site(['brand.ttf' => self::SERIF]);
        copy(self::fontPath(self::SERIF), "$root/outside.ttf");
        $this->paths[] = "$root/outside.ttf";
        mkdir("$root/site");
        $this->paths[] = "$root/site";

        $html = '<!DOCTYPE html><html><head><style>'.$this->brandFace('url(../outside.ttf) format("truetype")').'</style></head>'
            .'<body style="margin: 0"><p style="font-family: Brandy">Branded text</p></body></html>';
        file_put_contents("$root/site/index.html", $html);
        $this->paths[] = "$root/site/index.html";
        $result = Papyrus::file("$root/site/index.html")->created(new \DateTimeImmutable('2026-01-01'))->render();

        self::assertContains('Ignored @font-face rule for "Brandy": no usable src', $result->warnings());
        self::assertStringNotContainsString('NotoSerif', $result->bytes());
        self::assertStringContainsString('Branded text', $this->text($result->bytes()));
    }

    public function testDamagedFontWarnsAndFallsBack(): void
    {
        $root = $this->site(['brand.ttf' => 'This is not a font file at all.']);
        $result = $this->render($root, $this->brandFace('url(brand.ttf) format("truetype")'), '<p style="font-family: Brandy">Branded text</p>');

        self::assertNotEmpty(array_filter($result->warnings(), static fn (string $w): bool => str_contains($w, 'brandy') && str_contains($w, 'could not be read')));
        self::assertStringNotContainsString('NotoSerif', $result->bytes());
        self::assertStringContainsString('Branded text', $this->text($result->bytes()));
    }

    public function testRuleWithoutFamilyGivesOneWarning(): void
    {
        $root = $this->site(['brand.ttf' => self::SERIF]);
        $result = $this->render($root, '@font-face { src: url(brand.ttf) }', '<p>Plain</p>');

        self::assertSame(['Ignored @font-face rule without a usable font-family'], $result->warnings());
    }

    public function testWeightRangeKeepsItsLowerBound(): void
    {
        $root = $this->site(['brand.ttf' => self::SERIF]);
        $face = '@font-face { font-family: Brandy; font-weight: 300 900; src: url(brand.ttf) format("truetype") }';
        $result = $this->render($root, $face, '<p style="font-family: Brandy; font-weight: bold">Branded text</p>');

        self::assertContains('A font-weight range in @font-face is reduced to its lower bound', $result->warnings());
        self::assertStringContainsString('NotoSerif', $result->bytes());
    }

    public function testDocumentFaceReplacesTheBundledFamilyOfTheSameName(): void
    {
        $root = $this->site(['sans.ttf' => self::SANS]);
        $face = '@font-face { font-family: "Noto Serif"; src: url(sans.ttf) format("truetype") }';
        $result = $this->render($root, $face, '<p style="font-family: serif">Replaced</p>');

        self::assertSame([], $result->warnings());
        self::assertStringContainsString('NotoSans', $result->bytes());
        self::assertStringNotContainsString('NotoSerif', $result->bytes());
    }

    public function testHeaderCanUseTheDeclaredFace(): void
    {
        $root = $this->site(['brand.ttf' => self::SERIF]);
        $html = '<!DOCTYPE html><html><head><style>'.$this->brandFace('url(brand.ttf) format("truetype")').'</style></head>'
            .'<body style="margin: 0"><p>Body only</p></body></html>';
        file_put_contents("$root/index.html", $html);
        $this->paths[] = "$root/index.html";
        $result = Papyrus::file("$root/index.html")
            ->header('<p style="font-family: Brandy">Header text</p>')
            ->created(new \DateTimeImmutable('2026-01-01'))
            ->render();

        self::assertSame([], $result->warnings());
        self::assertStringContainsString('NotoSerif', $result->bytes());
        self::assertStringContainsString('Header text', $this->text($result->bytes()));
    }

    public function testMonospaceCodeUsesTheBundledMonoFamily(): void
    {
        $result = Papyrus::html('<!DOCTYPE html><html><body style="margin: 0"><pre>let x = 1;</pre>'
            .'<p style="font-family: Courier New">Typed</p><p><code>kbd</code></p></body></html>')
            ->created(new \DateTimeImmutable('2026-01-01'))
            ->render();

        self::assertSame([], $result->warnings());
        self::assertStringContainsString('NotoSansMono', $result->bytes());
        self::assertStringContainsString('let x = 1;', $this->text($result->bytes()));
    }

    private function brandFace(string $src): string
    {
        return '@font-face { font-family: "Brandy"; src: '.$src.' }';
    }

    /** @param array<string, string> $files file name => bundled font name, or raw contents */
    private function site(array $files): string
    {
        $root = sys_get_temp_dir().'/papyrus-faces-'.bin2hex(random_bytes(6));
        mkdir($root);
        $this->paths[] = $root;
        foreach ($files as $name => $source) {
            $contents = is_file(self::fontPath($source)) ? (string) file_get_contents(self::fontPath($source)) : $source;
            file_put_contents("$root/$name", $contents);
            $this->paths[] = "$root/$name";
        }

        return $root;
    }

    private function render(string $root, string $css, string $body): \Papyrus\PdfResult
    {
        $html = '<!DOCTYPE html><html><head><style>'.$css.'</style></head><body style="margin: 0">'.$body.'</body></html>';

        return Papyrus::html($html, $root)->created(new \DateTimeImmutable('2026-01-01'))->render();
    }

    private static function fontPath(string $name): string
    {
        return dirname(__DIR__, 2).'/resources/fonts/'.$name;
    }

    private function assertPdfFontsListed(string $pdf, string $name): void
    {
        $output = $this->tool('pdffonts', [$this->temp($pdf)]);
        self::assertStringContainsString($name, $output);
    }

    private function text(string $pdf): string
    {
        return $this->tool('pdftotext', ['-layout', $this->temp($pdf), '-']);
    }

    private function temp(string $contents): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'papyrus');
        file_put_contents($path, $contents);
        $this->paths[] = $path;

        return $path;
    }

    /** @param list<string> $arguments */
    private function tool(string $name, array $arguments): string
    {
        $process = @proc_open([$name, ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if ($process === false) {
            self::markTestSkipped($name.' is not installed');
        }
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        $code = proc_close($process);
        if ($code === 127) {
            self::markTestSkipped($name.' is not installed');
        }
        self::assertSame(0, $code, $errors);

        return $output;
    }
}
