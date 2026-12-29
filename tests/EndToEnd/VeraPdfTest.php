<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use PHPUnit\Framework\TestCase;

/**
 * Asks veraPDF, the reference validator, about the PDF/A samples. It runs only where veraPDF
 * is installed: on PATH as "verapdf", or at the path in PAPYRUS_VERAPDF. When that variable is
 * set, as in CI, a missing veraPDF fails the test.
 */
final class VeraPdfTest extends TestCase
{
    private string $folder = '';

    private string $verapdf = '';

    protected function setUp(): void
    {
        $set = (string) getenv('PAPYRUS_VERAPDF');
        $this->verapdf = $set !== '' ? $set : trim((string) shell_exec('command -v verapdf'));
        if ($this->verapdf === '') {
            self::markTestSkipped('veraPDF is not installed');
        }
        self::assertFileExists($this->verapdf);
        $this->folder = sys_get_temp_dir().'/papyrus-verapdf-'.bin2hex(random_bytes(6));
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        if ($this->folder !== '') {
            array_map(unlink(...), glob($this->folder.'/*') ?: []);
            rmdir($this->folder);
        }
    }

    public function testSamplesComplyAndABrokenFileDoesNot(): void
    {
        $files = [];
        foreach (ArchiveSamples::all() as $name => $document) {
            $document->render()->save($files[$name] = "{$this->folder}/$name.pdf");
        }
        // The output intent hidden under another name, with every offset unchanged.
        $broken = str_replace('/OutputIntents ', '/OutputIntentz ', (string) file_get_contents($files['invoice']));
        file_put_contents($files['broken'] = "{$this->folder}/broken.pdf", $broken);

        // Flavour "0" takes the level that each file claims.
        $arguments = implode(' ', array_map(escapeshellarg(...), array_values($files)));
        exec(escapeshellarg($this->verapdf)." --flavour 0 --format text $arguments 2>/dev/null", $output);

        $verdicts = [];
        foreach ($output as $line) {
            if (preg_match('~^(PASS|FAIL) .*/([^/]+)\.pdf (\w+)$~', $line, $m) === 1) {
                $verdicts[$m[2]] = $m[1].' '.$m[3];
            }
        }
        $expected = [];
        foreach (array_keys($files) as $name) {
            $level = preg_match('~-(\d)([BU])$~', $name, $m) === 1 ? $m[1].strtolower($m[2]) : '3b';
            $expected[$name] = ($name === 'broken' ? 'FAIL' : 'PASS')." $level";
        }
        ksort($expected);
        ksort($verdicts);

        self::assertSame($expected, $verdicts, implode("\n", $output));
    }
}
