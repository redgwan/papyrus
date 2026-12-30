<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Input too large for memory_limit ends in a PapyrusException. In processes of their own, with
 * the 128 MB of a common host, as PHP ends when it runs out of memory.
 */
final class MemoryLimitTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1?: string}> PHP code that gives the HTML, and the memory limit if not 128M */
    public static function documents(): iterable
    {
        yield 'preformatted lines' => ['"<pre>".str_repeat("a b\n", 500_000)'];
        yield 'empty preformatted lines' => ['"<pre>".str_repeat("\n", 2_000_000)'];
        yield 'lines kept by pre-line' => ['"<p style=\"white-space: pre-line\">".str_repeat("a b\n", 500_000)'];
        yield 'tabs' => ['"<pre>".str_repeat("a\t", 4_000_000)'];
        yield 'one line without breaks' => ['"<p style=\"white-space: nowrap\">".str_repeat("word ", 1_600_000)'];
        // The number of pages goes into a page after everything else on it is drawn.
        $pages = '<style>@page { @bottom-center { content: counter(page) counter(pages) } }</style>';
        yield 'one long word' => ['"<p>".str_repeat("a", 5_000_000)', '64M'];
        yield 'one long word in a cell' => ['"'.$pages.'<table><tr><td>".str_repeat("a", 5_000_000)', '64M'];
        yield 'one long paragraph' => ['"'.$pages.'<p>".str_repeat("word ", 700_000)', '64M'];
        yield 'one long paragraph in a cell' => ['"<table><tr><td>".str_repeat("word ", 700_000)', '64M'];
        yield 'text with markup' => ['"<xmp>".str_repeat("<b>&", 4_000_000)'];
        yield 'title' => ['"<title>".str_repeat("wörd ", 3_000_000)."</title>x"'];
        yield 'text between comments in a table' => ['"<table>".str_repeat("some text<!---->", 9000)'];
        yield 'text around end tags with attributes' => ['str_repeat("some text</q a=b>", 9000)'];
        yield 'text behind the body' => ['str_repeat("some text</body><!---->", 9000)'];
        yield 'link address' => ['"<a href=\"https://example.com/".str_repeat("x", 6_000_000)."\">".str_repeat("word ", 1000)."</a>"'];
        yield 'list of values' => ['"<style>p::before {content:".str_repeat("\"a\"", 400_000)."}</style><p>x"'];
        yield 'list of values with var()' => ['"<style>p {--x:b;font-family:".str_repeat("a,", 240_000)."var(--x)}</style><p>x"'];
        yield 'custom properties' => ['"<style>p {".implode("", array_map(fn ($i) => "--v$i:$i;", range(1, 100_000)))."}</style>".str_repeat("<p>x", 100)'];
    }

    #[DataProvider('documents')]
    public function testTheRenderEndsCleanly(string $html, string $memory = '128M'): void
    {
        [$status, $output] = $this->render($html, $memory);

        self::assertSame(0, $status, $output);
        self::assertSame('The document needs more memory than memory_limit allows.', $output);
    }

    /** All of it is on one page, whose drawing instructions have to be moved as they grow. */
    public function testOneLongPageEndsCleanly(): void
    {
        $image = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC';
        $css = "@page{size:210mm 5000mm;margin:0}div{width:99px;height:99px;background:url($image) 0 0/1px 1px}";
        [$status, $output] = $this->render('"<style>'.$css.'</style>".str_repeat("<div></div>", 50)', '48M');

        self::assertSame(0, $status, $output);
        self::assertSame('The document needs more memory than memory_limit allows.', $output);
    }

    /** Soft shadows take many drawing instructions, which finished pages keep only in a compressed form. */
    public function testFinishedPagesTakeLittleMemory(): void
    {
        $css = 'p { break-after: page; height: 600px; margin: 50px; box-shadow: 0 0 40px red }';
        [$status, $output] = $this->render('"<style>'.$css.'</style>".str_repeat("<p>x", 2700)');

        self::assertSame(0, $status, $output);
        self::assertStringStartsWith('Rendered 2700 pages', $output);
    }

    /** @return array{int, string} exit status and output */
    private function render(string $html, string $memory = '128M'): array
    {
        $script = 'require $argv[1]; try { $result = Papyrus\Papyrus::html('.$html.')->render(); echo "Rendered ", $result->pageCount(), " pages in ", memory_get_peak_usage(true) >> 20, " MB"; }'
            .' catch (Papyrus\PapyrusException $error) { echo $error->getMessage(); }';
        $process = proc_open(
            [PHP_BINARY, '-d', "memory_limit=$memory", '-d', 'display_errors=1', '-r', $script, '--', dirname(__DIR__, 2).'/vendor/autoload.php'],
            [1 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);

        return [proc_close($process), $output];
    }
}
