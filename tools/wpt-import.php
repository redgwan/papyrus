<?php

declare(strict_types=1);

/*
 * Copies the chosen tests of web-platform-tests (BSD-3-Clause, https://github.com/web-platform-tests/wpt)
 * and the files they need into tests/Wpt/web-platform-tests/, and lists them in tests/Wpt/tests.txt.
 *
 *   git clone --filter=blob:none --sparse https://github.com/web-platform-tests/wpt <clone>
 *   git -C <clone> sparse-checkout set css/CSS2 css/css-break css/css-tables css/css-backgrounds \
 *       css/css-box css/css-sizing css/printing css/reference css/support fonts images
 *   git -C <clone> checkout <COMMIT>
 *   php tools/wpt-import.php <clone>        then: php tools/wpt.php --update
 *
 * The choice does not look at results: every reftest and size-checking test of the areas below
 * that needs no JavaScript, thinned to AREA_LIMIT of each kind by a hash of its path.
 * With --all nothing is copied and every candidate is printed, for tools/wpt.php --root.
 */

require dirname(__DIR__).'/vendor/autoload.php';

use Papyrus\Tests\Wpt\Source;
use Papyrus\Tests\Wpt\TestList;

const COMMIT = '1fdab6e34908386fc0a60438b15ff407f759cc99';

const AREAS = [
    'css/CSS2/backgrounds', 'css/CSS2/borders', 'css/CSS2/box', 'css/CSS2/box-display', 'css/CSS2/colors',
    'css/CSS2/linebox', 'css/CSS2/lists', 'css/CSS2/margin-padding-clear', 'css/CSS2/normal-flow',
    'css/CSS2/pagination', 'css/CSS2/tables', 'css/CSS2/text', 'css/CSS2/values', 'css/CSS2/visudet',
    'css/css-backgrounds', 'css/css-box', 'css/css-break', 'css/css-sizing', 'css/css-tables', 'css/printing',
];

const AREA_LIMIT = 50;

/*
 * Fonts that are not copied: AD.woff and Revalia.woff are under the SIL Open Font License, not
 * the licence of the tests, and the BaselineDiagnostic fonts name no licence. Tests that use
 * them are left out.
 */
const LEFT_OUT = '~fonts/(?:AD\.woff|Revalia\.woff|baseline-diagnostic/)~';

$arguments = $_SERVER['argv'] ?? [];
$clone = rtrim($arguments[1] ?? '', '/');
$all = in_array('--all', $arguments, true);
if (! is_dir("$clone/css")) {
    fwrite(STDERR, "Usage: php tools/wpt-import.php <clone of web-platform-tests> [--all]\n");
    exit(2);
}
$head = trim((string) shell_exec('git -C '.escapeshellarg($clone).' rev-parse HEAD'));
if ($head !== COMMIT) {
    fwrite(STDERR, "The clone is at $head, not at ".COMMIT.". Change COMMIT on purpose.\n");
    exit(2);
}

$chosen = [];
foreach (AREAS as $area) {
    $candidates = ['reftest' => [], 'layout' => []];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$clone/$area", FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = substr($file->getPathname(), strlen($clone) + 1);
        if ($file->isLink() || preg_match('/\.(html|htm|xht|xhtml)$/', $path) !== 1
            || preg_match('~/(reference|support)/|-ref\.[a-z]+$~', $path) === 1) {
            continue;
        }
        $test = new Source($clone, $path);
        $names = $test->html;
        foreach (array_column($test->references(), 1) as $reference) {
            $names .= is_file("$clone/$reference") ? (string) file_get_contents("$clone/$reference") : '';
        }
        if (preg_match(LEFT_OUT, $names) === 1 || $test->excluded() !== null) {
            continue;
        }
        if ($test->layoutSelectors() !== []) {
            $candidates['layout'][] = $path;
            continue;
        }
        $references = $test->references();
        $usable = $references !== [] && array_all($references, static function (array $reference) use ($clone): bool {
            $path = "$clone/{$reference[1]}";

            return is_file($path) && ! is_link($path) && stripos((string) file_get_contents($path), '<script') === false;
        });
        if ($usable) {
            $candidates['reftest'][] = $path;
        }
    }
    foreach ($candidates as $paths) {
        usort($paths, static fn (string $a, string $b): int => hash('sha256', $a) <=> hash('sha256', $b));
        $chosen = [...$chosen, ...($all ? $paths : array_slice($paths, 0, AREA_LIMIT))];
    }
}
sort($chosen);

if ($all) {
    echo implode("\n", $chosen), "\n";
    exit(0);
}

$copy = dirname(__DIR__).'/tests/Wpt/web-platform-tests';
if (is_dir($copy)) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($copy, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
}

// The tests, their references, and everything those name, followed through stylesheets.
$files = ['LICENSE.md' => true];
$queue = $chosen;
while (($path = array_pop($queue)) !== null) {
    if (isset($files[$path]) || ! is_file("$clone/$path") || is_link("$clone/$path")) {
        continue;
    }
    $files[$path] = true;
    if (preg_match('/\.(html|htm|xht|xhtml|css)$/', $path) !== 1) {
        continue;
    }
    $source = new Source($clone, $path);
    $queue = [...$queue, ...$source->resources(), ...array_column($source->references(), 1)];
    if ($source->usesAhem()) {
        $queue[] = 'fonts/Ahem.ttf';
    }
}
ksort($files);
$bytes = 0;
foreach (array_keys($files) as $path) {
    if (! is_dir(dirname("$copy/$path"))) {
        mkdir(dirname("$copy/$path"), 0755, true);
    }
    copy("$clone/$path", "$copy/$path");
    $bytes += filesize("$copy/$path");
}
file_put_contents("$copy/COMMIT", COMMIT."\n");
// Known outcomes are kept, so that --update still notices a lost pass.
$known = is_file(TestList::FILE) ? TestList::read() : [];
TestList::write(array_combine($chosen, array_map(static fn (string $path): string => $known[$path] ?? '?', $chosen)));
printf("%d tests, %d files, %d KiB\n", count($chosen), count($files), intdiv($bytes, 1024));
