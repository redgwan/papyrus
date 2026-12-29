<?php

declare(strict_types=1);

// Renders many shapes of document, each in a fresh PHP process with memory_limit=128M, and checks
// that every one ends in a complete PDF or a PapyrusException. Prints a Markdown table.
//
//   php tests/Performance/measure-shapes.php [name ...]
//
// Needs pdftotext (poppler-utils) and qpdf.

require dirname(__DIR__, 2).'/vendor/autoload.php';

use Papyrus\PapyrusException;
use Papyrus\Tests\Performance\Shapes;

/** @var list<string> $args */
$args = array_slice($_SERVER['argv'], 1);

if (($args[0] ?? '') === '--one') {
    [, $name, $dir] = $args;
    $shape = Shapes::all()[$name];
    $start = hrtime(true);
    try {
        $result = $shape->document($dir)->render();
        file_put_contents("$dir/out.pdf", $result->bytes());
        $report = ['outcome' => 'pdf', 'pages' => $result->pageCount(), 'warnings' => array_slice($result->warnings(), 0, 3)];
    } catch (PapyrusException $exception) {
        $report = ['outcome' => 'exception', 'message' => $exception->getMessage()];
    }
    echo json_encode($report + [
        'seconds' => (hrtime(true) - $start) / 1e9,
        'megabytes' => memory_get_peak_usage(true) / 1048576,
    ]);
    exit(0);
}

/**
 * @param  list<string>  $command
 * @return array{int, string}
 */
function runShape(array $command): array
{
    // One file for both streams, so that neither pipe can fill up and stall the process.
    $log = tmpfile();
    $process = $log === false ? false : proc_open($command, [1 => $log, 2 => $log], $pipes);
    if ($log === false || $process === false) {
        return [-1, 'could not start'];
    }
    $status = proc_close($process);
    rewind($log);

    return [$status, (string) stream_get_contents($log)];
}

$all = Shapes::all();
$names = $args === [] ? array_keys($all) : $args;
$failed = 0;
echo "| Shape | What it is | Outcome | Pages | Time | Peak memory |\n|---|---|---|---:|---:|---:|\n";
foreach ($names as $name) {
    $shape = $all[$name] ?? exit("Unknown shape $name\n");
    $dir = sys_get_temp_dir().'/papyrus-shapes-'.bin2hex(random_bytes(6));
    mkdir($dir);
    $shape->prepare($dir);
    [$status, $output] = runShape([PHP_BINARY, '-d', 'memory_limit=128M', '-d', 'display_errors=stderr', __FILE__, '--one', $name, $dir]);
    $report = json_decode($output, true);
    $pages = $time = $memory = '–';
    if ($status !== 0 || ! is_array($report)) {
        $outcome = '**FATAL** '.trim(substr(trim($output), 0, 200));
        $failed++;
    } else {
        $time = sprintf('%.1f s', $report['seconds']);
        $memory = sprintf('%.0f MB', $report['megabytes']);
        if ($report['outcome'] === 'exception') {
            $outcome = 'exception: '.$report['message'];
        } else {
            $pages = (string) $report['pages'];
            [$problem] = [$shape->check($dir, runShape(...))];
            $outcome = $problem === null ? 'complete PDF' : "**$problem**";
            $failed += $problem === null ? 0 : 1;
            if ($report['warnings'] !== []) {
                $outcome .= ' (warns: '.$report['warnings'][0].')';
            }
        }
    }
    printf("| `%s` | %s | %s | %s | %s | %s |\n", $name, $shape->what, str_replace('|', '\\|', $outcome), $pages, $time, $memory);
    array_map(unlink(...), glob("$dir/*") ?: []);
    rmdir($dir);
}
echo "\n", $failed === 0 ? "No fatal errors and no lost content.\n" : "$failed shape(s) failed.\n";
exit($failed === 0 ? 0 : 1);
