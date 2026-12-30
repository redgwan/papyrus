<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Tests\EndToEnd\PdfInspector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * SVG made to use up time or memory, or to reach outside: each ends in a PDF with a warning or a
 * PapyrusException. Each runs in a process of its own at 128M, whatever this one holds by then.
 */
final class SvgHostileTest extends TestCase
{
    /** Far more than any of these takes, so that an endless render fails rather than hangs */
    private const int SECONDS = 60;

    /** @return iterable<string, array{string, string}> what builds the HTML, and what the outcome says */
    public static function inputs(): iterable
    {
        $img = static fn (string $body): string => 'img(svg('.$body.'))';
        yield 'nested use' => [$img('$uses'), 'maxSvgElements'];
        yield 'nested use inline' => ['svg($uses)', 'maxSvgElements'];
        yield 'use of itself' => [$img('"<g id=\'a\'><use href=\'#a\'/></g>"'), 'itself'];
        yield 'deep groups' => [$img('str_repeat("<g>", 100000)'), 'maxSvgDepth'];
        yield 'deep inline' => ['svg(str_repeat("<g>", 190).str_repeat("</g>", 190))', 'maxSvgDepth'];
        yield 'many elements' => [$img('str_repeat("<a/>", 500000)'), 'maxSvgElements'];
        yield 'long path' => [$img('"<path d=\'M0 0".str_repeat("l1 1 ", 600000)."\'/>"'), 'maxSvgSegments'];
        yield 'many arcs' => [$img('"<path d=\'M0 0".str_repeat("a1 1 0 1 1 1 1 ", 100000)."\'/>"'), 'maxSvgSegments'];
        yield 'long paths together' => ['implode("", array_map(fn ($i) => img(svg("<path d=\'M0 $i".str_repeat("c1 1 2 2 3 3 ", 150000)."\'/>")), range(1, 6)))', 'maxTotalSvgSegments'];
        // Two that fit the limits each, and together near what 128M holds: a PDF, or the memory message.
        yield 'many gradient paints' => ['implode("", array_map(fn ($i) => img(svg("<linearGradient id=\'g\'><stop stop-color=\'red\' stop-opacity=\'.5\'/><stop offset=\'1\'/></linearGradient>".str_repeat("<rect width=\'5\' height=\'5\' fill=\'url(#g)\' stroke=\'url(#g)\'/>", 33000)."<desc>$i</desc>")), [1, 2]))', 'PDF'];
        yield 'many stops' => [$img('"<linearGradient id=\'a\'>".str_repeat("<stop stop-color=\'red\'/>", 40000)."</linearGradient><rect width=\'9\' height=\'9\' fill=\'url(#a)\'/>"'), 'stops'];
        yield 'endless repetition' => [$img('"<linearGradient id=\'a\' x2=\'1e-6\' spreadMethod=\'repeat\'><stop offset=\'0\' stop-color=\'red\'/><stop offset=\'1\'/></linearGradient>".str_repeat("<rect width=\'9\' height=\'9\' fill=\'url(#a)\'/>", 20000)'), 'maxGradientStops'];
        yield 'long text' => [$img('"<text>".str_repeat("a", 1000000)."</text>"'), 'maxSvgText'];
        yield 'many attributes' => ['img("<svg ".implode(" ", array_map(fn ($i) => "a$i=\'1\'", range(1, 200000)))."/>")', 'attributes'];
        yield 'huge dash array' => [$img('"<path d=\'M0 0H99\' stroke=\'red\' stroke-dasharray=\'".str_repeat("1 ", 500000)."\'/>"'), 'dash'];
        yield 'very many classes' => ['img(svg("<style>.x.aa{fill:red}</style><rect class=\'x ".str_repeat("ab ", 1300000)."a\'/>"))', 'PDF'];
        yield 'very many classes inline' => ['"<style>.x.aa{fill:red}</style><svg><rect class=\'x ".str_repeat("ab ", 2600000)."a\'/></svg>"', 'PDF'];
        yield 'many foreign objects in a switch' => [$img('"<switch>".str_repeat("<foreignObject/>", 49000)."</switch>"'), 'foreignObject'];
        yield 'long switch used often' => [$img('"<switch id=\'s\'>".str_repeat("<g systemLanguage=\'fr\'/>", 30000)."</switch>".str_repeat("<use href=\'#s\'/>", 9000)'), 'PDF'];
        yield 'long style used often' => [$img('"<rect id=\'r\' width=\'9\' height=\'9\' style=\'".str_repeat("fill:red;", 40000)."\'/>".str_repeat("<use href=\'#r\'/>", 40000)'), 'PDF'];
        yield 'gradients that share many children' => [$img('"<linearGradient id=\'z\'>".str_repeat("<desc/>", 24000)."<stop/></linearGradient>".implode("", array_map(fn ($i) => "<linearGradient id=\'g$i\' href=\'#z\'/><rect width=\'9\' height=\'9\' fill=\'url(#g$i)\'/>", range(1, 12000)))'), 'PDF'];
        yield 'long media' => [$img('"<style media=\'".str_repeat("(not ", 700000)."\'>rect{fill:red}</style><rect/>"'), 'media attribute'];
        yield 'long media list' => [$img('"<style media=\'".str_repeat("a,", 1950000)."\'>rect{fill:red}</style><rect/>"'), 'media attribute'];
        yield 'long font shorthand' => [$img('"<text y=\'9\' style=\'font:12px ".str_repeat("a,", 240000)."a\'>a</text>"'), 'font'];
        yield 'long attributes inline' => ['"<svg><g data-x=\'".str_repeat("abcdefg ", 1500000)."\'/></svg>"', 'maxSvgBytes'];
        yield 'many tiles of a picture' => ['"<style>div{height:2.1px;margin-top:-2px;line-height:0;background:url(data:image/svg+xml,".rawurlencode("<svg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'3.1415926 2.7182818 777.123 777.77\'><circle r=\'4\'/></svg>").") 0.1234567px 0.7654321px/.6212345px 1.0123456px}</style>".str_repeat("<div></div>", 200)', 'more memory'];
        yield 'many long styles used again' => [$img('"<g id=\'a\'>".implode("", array_map(fn ($i) => "<text style=\'font:{$i}px ".str_repeat("a,", 480)."a\'/>", range(1, 300)))."</g>".str_repeat("<use href=\'#a\'/>", 160)'), 'PDF %PDF'];
        yield 'long value used often' => [$img('"<symbol id=\'a\' preserveAspectRatio=\'".str_repeat(" ", 2500000)."x\' viewBox=\'0 0 9 9\'><rect width=\'1\' height=\'1\'/></symbol>".str_repeat("<use href=\'#a\'/>", 24000)'), 'preserveAspectRatio'];
        yield 'entities that grow' => ['img(\'<!DOCTYPE svg [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;&a;&a;">]><svg xmlns="http://www.w3.org/2000/svg"><text>&b;&b;</text></svg>\')', 'entities'];
    }

    #[Test]
    #[DataProvider('inputs')]
    public function ends_with_a_warning_or_a_papyrus_exception(string $html, string $expected): void
    {
        self::assertStringContainsString($expected, self::run_($html));
    }

    /** @return iterable<string, array{string}> */
    public static function sizes(): iterable
    {
        $background = static fn (string $size, string $behind): string => '\'<div style="height:20px;background:url(data:image/svg+xml,\'.rawurlencode("<svg xmlns=\'http://www.w3.org/2000/svg\' '.$size.'/>").\') 0 0/'.$behind.'">x</div>\'';
        $image = static fn (string $attributes): string => '\'<img src="data:image/svg+xml,\'.rawurlencode("<svg xmlns=\'http://www.w3.org/2000/svg\' '.$attributes.'><rect width=\'1\' height=\'1\'/></svg>").\'">\'';
        yield 'flat background' => [$background("width='1' height='5e-324'", 'auto 1e-12px')];
        yield 'narrow background' => [$background("width='5e-324' height='1'", '1e-12px auto')];
        yield 'covering background' => [$background("width='1e-320' height='9'", 'cover')];
        yield 'flat picture' => [$image("width='1e7' height='1e-320'")];
        yield 'flat picture behind' => [$background("width='1e7' height='1e-320'", 'auto')];
        yield 'picture of no size turned' => [$image("width='1e-320' height='1e-320' transform='rotate(5)'")];
        yield 'flat and turned' => [$image("width='1e7' height='1e-320' transform='rotate(5)'")];
    }

    #[Test]
    #[DataProvider('sizes')]
    public function sizes_next_to_nothing_leave_a_pdf(string $html): void
    {
        self::assertStringContainsString('PDF %PDF-', self::run_($html));
    }

    /** A clip path is one outline of all its shapes, far larger than what each check leaves free. */
    #[Test]
    public function a_large_clip_path_does_not_run_out_of_memory(): void
    {
        $outcome = self::run_('img(svg("<clipPath id=\'a\'><path id=\'p\' d=\'M-9999999.5 -9999999.5".str_repeat("c.1.1.1.1.1.1", 45000)."\'/>"'
            .'.str_repeat("<use href=\'#p\'/>", 3)."</clipPath><rect width=\'99\' height=\'99\' clip-path=\'url(#a)\'/>"))', memory: '48M');

        self::assertStringContainsString('more memory', $outcome);
    }

    #[Test]
    public function style_rules_that_match_too_often_stop(): void
    {
        $outcome = self::run_('img(svg("<style>".str_repeat("g g g g rect{fill:red}", 3000)."</style>".str_repeat("<g>", 40).str_repeat("<rect/>", 3000).str_repeat("</g>", 40)))');

        self::assertStringContainsString('maxSelectorMatches', $outcome);
    }

    #[Test]
    #[TestWith(['b g g g g g g g g g g g g rect{fill:red}'])]
    #[TestWith(['g:has(g g g g g g g g g g b){fill:red}'])]
    #[TestWith(['rect:nth-child(3n+1):is(b g g g g g g g g g g g g rect){fill:red}'])]
    #[TestWith(['rect:nth-child(3n+1):nth-last-child(5n+1):not(g g g g g g g g g g g b rect){fill:red}'])]
    public function a_selector_that_the_dom_would_take_ages_for_ends(string $rule): void
    {
        $outcome = self::run_('"<style>'.$rule.'</style><svg>".str_repeat("<g>", 55)."<rect width=9 height=9 />".str_repeat("</g>", 55)."</svg>"');

        self::assertStringContainsString('PDF', $outcome);
    }

    #[Test]
    public function numbers_without_end_leave_a_sound_pdf(): void
    {
        $pdf = self::pdf('img(svg("<path d=\'M1e999 -1e999 L1e308 1e308\' stroke=\'red\' stroke-width=\'1e999\'/><rect x=\'1e999\' width=\'1e999\' height=\'1e999\' transform=\'scale(1e300) scale(1e300)\'/>"'
            .'."<g transform=\'matrix(1e999 1e999 1e999 1e999 1e999 1e999)\'><circle r=\'1e999\'/></g><text x=\'1e999\' font-size=\'1e999\'>a</text><g transform=\'scale(0)\'><circle r=\'1\'/></g>"))');

        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $matches);
        $drawn = array_filter(array_map(static fn (string $data): string => (string) @gzuncompress($data), $matches[1]), static fn (string $s): bool => str_contains($s, "\nQ"));
        self::assertNotSame([], $drawn);
        self::assertDoesNotMatchRegularExpression('~(?<![\w/])(-?inf|nan)(?!\w)|\d[eE][+-]?\d+ ~i', implode("\n", $drawn));
        if (PdfInspector::has('qpdf')) {
            self::assertSame('', PdfInspector::check($pdf));
        }
    }

    #[Test]
    public function nothing_outside_is_read(): void
    {
        $secret = (string) tempnam(sys_get_temp_dir(), 'svg');
        file_put_contents($secret, '<svg xmlns="http://www.w3.org/2000/svg"><g id="a"><text y="9">SECRET</text></g></svg>');
        try {
            $html = 'img(\'<!DOCTYPE svg [<!ENTITY x SYSTEM "file://'.$secret.'">]><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 90 9">'
                .'<image href="'.$secret.'" width="9" height="9"/><image href="file://'.$secret.'" width="9" height="9"/><use href="'.$secret.'#a"/>'
                .'<style>@import "'.$secret.'";</style><rect width="9" height="9" fill="url('.$secret.'#a)"/><text y="9">&x;ok</text></svg>\')';
            $outcome = self::run_($html);
            $pdf = self::pdf($html);
        } finally {
            unlink($secret);
        }

        self::assertStringContainsString('not loaded', $outcome);
        self::assertStringNotContainsString($secret, $outcome);
        if (PdfInspector::has('pdftotext')) {
            $file = (string) tempnam(sys_get_temp_dir(), 'svg');
            file_put_contents($file, $pdf);
            $text = (string) shell_exec('pdftotext '.escapeshellarg($file).' -');
            unlink($file);
            self::assertStringContainsString('ok', $text);
            self::assertStringNotContainsString('SECRET', $text);
        }
    }

    private static function pdf(string $html): string
    {
        return (string) base64_decode(self::run_($html, true), true);
    }

    /** @return string the warnings or the message, or with $bytes the PDF in base64 */
    private static function run_(string $html, bool $bytes = false, string $memory = '128M'): string
    {
        $script = <<<'PHP'
            require $argv[1];
            set_error_handler(static function (int $level, string $message): bool {
                if (error_reporting() & $level) {
                    throw new ErrorException($message);
                }
                return false;
            });
            function svg(string $body): string { return "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'>$body</svg>"; }
            function img(string $svg): string { return '<img src="data:image/svg+xml;base64,'.base64_encode($svg).'" width="100">'; }
            $uses = "<g id='l0'><rect width='1' height='1'/></g>";
            for ($i = 1; $i <= 9; $i++) { $uses .= "<g id='l$i'>".str_repeat("<use href='#l".($i - 1)."'/>", 10).'</g>'; }
            $uses = "<defs>$uses</defs><use href='#l9'/>";
            try {
                $result = Papyrus\Papyrus::html(eval("return $argv[2];"))->render();
                echo $argv[3] === '1' ? base64_encode($result->bytes()) : 'PDF '.substr($result->bytes(), 0, 5)."\n".implode("\n", $result->warnings());
            } catch (Papyrus\PapyrusException $e) {
                echo 'PDF? ', $e->getMessage();
            }
            PHP;
        $process = proc_open(
            [PHP_BINARY, '-d', "memory_limit=$memory", '-r', $script, '--', dirname(__DIR__, 2).'/vendor/autoload.php', $html, $bytes ? '1' : '0'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $output = self::read($process, $pipes, self::SECONDS);
        self::assertSame(0, proc_close($process), substr($output, 0, 2000));
        self::assertStringNotContainsString('Fatal error', $output);

        return $output;
    }

    /**
     * What the process writes, failing if it has not ended in time.
     *
     * @param  resource  $process
     * @param  array<int, resource>  $pipes
     */
    private static function read($process, array $pipes, int $seconds): string
    {
        $end = time() + $seconds;
        $output = [1 => '', 2 => ''];
        while ($pipes !== []) {
            $ready = $pipes;
            $none = null;
            if (stream_select($ready, $none, $none, 1) > 0) {
                foreach ($ready as $pipe) {
                    $number = get_resource_id($pipe);
                    $at = array_find_key($pipes, static fn ($other): bool => get_resource_id($other) === $number);
                    $output[$at] .= (string) fread($pipe, 1 << 16);
                    if (feof($pipe)) {
                        unset($pipes[$at]);
                    }
                }
            }
            if (time() > $end) {
                proc_terminate($process, 9);
                self::fail("The render had not ended after $seconds seconds.");
            }
        }

        return $output[1].$output[2];
    }
}
