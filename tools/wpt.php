<?php

declare(strict_types=1);

/*
 * Runs the web-platform-tests listed in tests/Wpt/tests.txt and reports the pass rate.
 *
 *   php tools/wpt.php                   compare with the list; fails as CI does
 *   php tools/wpt.php --update          rewrite the list and docs/wpt-results.md; if a pass was
 *                                       lost, only with --allow-lost
 *   php tools/wpt.php --root=<clone> --tests=<file of paths>   any tests; prints each result
 *
 * --details prints why each test did not pass. Needs pdftoppm (poppler-utils).
 */

require dirname(__DIR__).'/vendor/autoload.php';

use Papyrus\Tests\Wpt\Outcome;
use Papyrus\Tests\Wpt\Pages;
use Papyrus\Tests\Wpt\Runner;
use Papyrus\Tests\Wpt\TestList;

$options = getopt('', ['update', 'allow-lost', 'details', 'root:', 'tests:']);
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

$results = $reasons = $lost = $others = [];
foreach ($listed as $path => $before) {
    $result = $runner->run($path);
    $outcome = $results[$path] = $result->outcome->value;
    if ($result->outcome === Outcome::Unsupported) {
        $reasons[$path] = $result->detail;
    }
    if ($other || isset($options['details']) && $outcome !== 'pass') {
        echo "$outcome $path {$result->detail}\n";
    }
    if (! $other && $outcome !== $before) {
        $change = "$before -> $outcome $path {$result->detail}\n";
        if (TestList::isRegression($before, $outcome)) {
            // Lost passes are printed before new errors.
            $before === 'pass' ? array_unshift($lost, $change) : array_push($lost, $change);
        } else {
            $others[] = $change;
        }
    }
}
echo implode('', [...$lost, ...$others]);
$counts = array_count_values($results);
ksort($counts);
echo implode(', ', array_map(static fn (string $name, int $n): string => "$n $name", array_keys($counts), $counts)),
    '; '.count($results)." tests\n";

if ($other) {
    exit(0);
}
if (! isset($options['update'])) {
    exit($lost === [] ? 0 : 1);
}
$passesLost = array_any(
    array_keys($listed),
    static fn (string $path): bool => $listed[$path] === 'pass' && $results[$path] !== 'pass',
);
if ($passesLost && ! isset($options['allow-lost'])) {
    fwrite(STDERR, "Nothing written: a pass was lost. If that is intended, add --allow-lost.\n");
    exit(1);
}
// How many passes prove little: they hold when the test has no CSS of its own.
$bare = count(array_filter(
    array_keys($results, 'pass', true),
    static fn (string $path): bool => $runner->run($path, bare: true)->outcome === Outcome::Pass,
));
TestList::write($results);
file_put_contents(TestList::REPORT, TestList::report($results, $reasons, $bare));
echo count($lost) + count($others), " changed; wrote the list and docs/wpt-results.md\n";
