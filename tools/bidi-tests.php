<?php

declare(strict_types=1);

/*
 * Writes the reduced conformance tests in tests/fixtures/bidi from the files of the Unicode
 * Character Database 18.0.0 (Unicode License v3, https://www.unicode.org/license.txt), as in
 * https://github.com/unicode-org/unicodetools (unicodetools/data/ucd/18.0.0):
 *
 *   php tools/bidi-tests.php DIR          DIR holds BidiTest.txt and BidiCharacterTest.txt
 *   php tools/bidi-tests.php DIR --full   runs the full files instead, and writes nothing
 */

use Papyrus\Tests\Unit\Text\Bidi\Conformance;

require dirname(__DIR__).'/vendor/autoload.php';

$argv = $_SERVER['argv'] ?? [];
if (count($argv) < 2) {
    exit("Usage: php tools/bidi-tests.php DIR [--full]\n");
}
$failures = 0;
foreach (['BidiTest' => ['classes', 40], 'BidiCharacterTest' => ['characters', 12]] as $name => [$method, $every]) {
    $lines = file("$argv[1]/$name.txt", FILE_IGNORE_NEW_LINES) ?: exit("Cannot read $name.txt\n");
    if (in_array('--full', $argv, true)) {
        [$count, $failed] = Conformance::$method($lines);
        echo "$name.txt: $count cases, ", count($failed), " failures\n";
        $failures += count($failed);
        foreach (array_slice($failed, 0, 10) as $case) {
            echo "  $case\n";
        }

        continue;
    }
    $kept = [
        "# Every {$every}th case of $name.txt of the Unicode Character Database 18.0.0",
        '# (c) 2026 Unicode, Inc. Unicode License v3: https://www.unicode.org/license.txt',
    ];
    $case = 0;
    foreach ($lines as $line) {
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        if ($line[0] === '@' || $case++ % $every === 0) {
            $kept[] = $line;
        }
    }
    file_put_contents(dirname(__DIR__)."/tests/fixtures/bidi/$name.txt.gz", gzencode(implode("\n", $kept)."\n", 9));
}
exit($failures > 0 ? 1 : 0);
