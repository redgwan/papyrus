<?php

declare(strict_types=1);

/*
 * Runs the web-platform-tests listed in tests/Wpt/tests.txt and reports the pass rate.
 *
 *   php tools/wpt.php                   compare with the list
 *   php tools/wpt.php --update          rewrite the list and docs/wpt-results.md
 *   php tools/wpt.php --root=<clone> --tests=<file of paths>   any tests; prints each result
 *
 * --details prints why each test did not pass. Needs pdftoppm (poppler-utils).
 */

require dirname(__DIR__).'/vendor/autoload.php';

use Papyrus\Tests\Wpt\Pages;
use Papyrus\Tests\Wpt\Runner;
use Papyrus\Tests\Wpt\TestList;

$options = getopt('', ['update', 'details', 'root:', 'tests:']);
if (! Pages::available()) {
    fwrite(STDERR, "pdftoppm is missing (poppler-utils).\n");
    exit(2);
}
ini_set('memory_limit', '512M');

$other = isset($options['tests']);
$listed = $other
    ? array_fill_keys(file(is_string($options['tests']) ? $options['tests'] : '', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], '?')
    : TestList::read();
$runner = new Runner(is_string($options['root'] ?? null) ? $options['root'] : TestList::ROOT);

$results = [];
$changed = 0;
foreach ($listed as $path => $expected) {
    $result = $runner->run($path);
    $outcome = $results[$path] = $result->outcome->value;
    if ($other || isset($options['details']) && $outcome !== 'pass') {
        echo "$outcome $path {$result->detail}\n";
    }
    if (! $other && $outcome !== $expected) {
        $changed++;
        if (! isset($options['update'])) {
            echo "$expected -> $outcome $path {$result->detail}\n";
        }
    }
}
$counts = array_count_values($results);
ksort($counts);
echo implode(', ', array_map(static fn (string $name, int $n): string => "$n $name", array_keys($counts), $counts)),
    '; '.count($results)." tests\n";

if (! $other && isset($options['update'])) {
    TestList::write($results);
    file_put_contents(TestList::REPORT, TestList::report($results));
    echo "$changed changed; wrote the list and docs/wpt-results.md\n";
    exit(0);
}
exit($changed === 0 ? 0 : 1);
