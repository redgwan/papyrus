<?php

declare(strict_types=1);

/*
 * Runs Unicode's conformance files against Papyrus\Text\Bidi\Bidi.
 *
 * Usage: php tools/bidi-conformance.php BidiTest.txt|BidiCharacterTest.txt...
 * With --sample=N it prints every Nth case instead, which is how tests/fixtures/bidi is made.
 */

require dirname(__DIR__).'/vendor/autoload.php';
require __DIR__.'/BidiConformance.php';

$options = getopt('', ['sample::'], $rest);
$sample = isset($options['sample']) ? max(1, (int) $options['sample']) : 0;
$files = array_slice($argv, $rest);
if ($files === []) {
    fwrite(STDERR, "usage: php tools/bidi-conformance.php [--sample=N] <test file>...\n");
    exit(1);
}
$failed = 0;
foreach ($files as $file) {
    if ($sample > 0) {
        Papyrus\Tools\BidiConformance::sample($file, $sample);
        continue;
    }
    [$run, $failures] = Papyrus\Tools\BidiConformance::run($file);
    $failed += count($failures);
    echo basename($file), ": $run cases, ", count($failures), " failed\n";
    foreach (array_slice($failures, 0, 10) as $failure) {
        echo "  $failure\n";
    }
}
exit($failed === 0 ? 0 : 1);
