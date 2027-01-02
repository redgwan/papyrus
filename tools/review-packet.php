<?php

declare(strict_types=1);

/*
 * Writes the two files for an external review, which work without access to the repository:
 * the prompt (docs/review/request.md with the focus of docs/review/focus.md, the design documents,
 * all earlier findings and the evidence from running the checks), and the source to review.
 *
 *   composer review -- [--base=origin/main]
 *
 * Without --base it compares with the commit of the newest report. Writes
 * papyrus-review-prompt-<date>.md and papyrus-source-<date>.md to build/review/.
 * See docs/review/README.md.
 */

$root = dirname(__DIR__);
$options = getopt('', ['base:']);
/** What a chat can still read as one attachment, in bytes */
const SOURCE_LIMIT = 450_000;
$date = gmdate('Y-m-d');
$reports = glob("$root/docs/review/reports/*.md") ?: [];
$newest = $reports === [] ? '' : (string) file_get_contents($reports[count($reports) - 1]);
$base = match (true) {
    is_string($options['base'] ?? null) => $options['base'],
    preg_match('/^- Commit: `?([0-9a-f]{40})/m', $newest, $match) === 1 => $match[1],
    default => 'origin/main',
};
$focus = (string) file_get_contents("$root/docs/review/focus.md");
[$topic, $focus] = [trim(ltrim((string) strtok($focus, "\n"), '# ')), trim(substr($focus, (int) strpos($focus, "\n")))];
if (preg_match('/^Files:\n\n((?:- `[^`]+`\n?)+)/m', $focus, $match) !== 1) {
    fwrite(STDERR, "docs/review/focus.md needs a list \"Files:\" with the source to review.\n");
    exit(2);
}
preg_match_all('/`([^`]+)`/', $match[1], $match);
$wanted = $match[1];

/** @return array{int, string} */
$run = static function (string $command) use ($root): array {
    exec('cd '.escapeshellarg($root)." && $command 2>&1", $output, $status);

    // Without colours and progress lines
    return [$status, trim((string) preg_replace('/\e\[[\d;]*m/', '', implode("\n", $output)))];
};
$last = static fn (string $text, int $lines): string => implode("\n", array_slice(array_filter(explode("\n", $text), static fn (string $l): bool => trim($l) !== ''), -$lines));

[$status, $commit] = $run('git rev-parse HEAD');
if ($status !== 0) {
    fwrite(STDERR, "This needs a git checkout.\n");
    exit(2);
}
[$status, $baseCommit] = $run('git rev-parse --verify --quiet '.escapeshellarg("$base^{commit}"));
if ($status !== 0) {
    fwrite(STDERR, "Unknown base \"$base\".\n");
    exit(2);
}
$range = escapeshellarg("$base...HEAD");
if ($run('git branch -r --contains HEAD')[1] === '') {
    echo "Warning: this commit is not pushed, so its links do not work yet.\n";
}
$packet = "# Evidence\n\n";
$packet .= "- Collected: $date\n"."- Commit: `$commit`\n- Compared with: `$base`\n- PHP: ".PHP_VERSION."\n";
if ($run('git status --porcelain')[1] !== '') {
    $packet .= "- **Warning:** the checkout has changes that are not committed.\n";
}

echo "Running the checks; this takes about a minute.\n";
$checks = [
    'Unit tests' => ['vendor/bin/phpunit --no-progress --testsuite unit', 2],
    'Other tests' => ['vendor/bin/phpunit --no-progress --exclude-testsuite unit,performance', 2],
    'Static analysis' => ['composer analyse -- --no-progress', 1],
];
$running = [];
foreach ($checks as $name => [$command, $lines]) {
    // A file takes any amount of output without blocking the check.
    $output = tmpfile();
    $process = $output === false ? false : proc_open($command, [['file', '/dev/null', 'r'], $output, $output], $pipes, $root);
    if ($output === false || $process === false) {
        fwrite(STDERR, "Cannot run \"$command\".\n");
        exit(2);
    }
    $running[$name] = [$process, $output, $lines];
}
$packet .= "\n## Checks\n\n| Check | Result | Last lines |\n|---|---|---|\n";
$row = static function (string $name, int $status, string $output, int $lines) use ($last): string {
    $output = (string) preg_replace('/\e\[[\d;]*m/', '', $output);
    // Which tests failed, at most ten of them
    $failed = $status === 0 ? [] : array_slice(preg_grep('/^\d+\) /', explode("\n", $output)) ?: [], 0, 10);
    $text = implode("\n", [...array_map(static fn (string $line): string => mb_strimwidth($line, 0, 200, '...'), $failed), $last($output, $lines)]);

    return "| $name | ".($status === 0 ? 'Passed' : '**Failed**').' | '.str_replace(["\n", '|'], ['<br>', '\|'], $text)." |\n";
};
foreach ($running as $name => [$process, $output, $lines]) {
    $status = proc_close($process);
    rewind($output);
    $packet .= $row($name, $status, (string) stream_get_contents($output), $lines);
}
// On its own, so that nothing else slows it down
[$status, $output] = $run('vendor/bin/phpunit --no-progress --testsuite performance');
$packet .= $row('Benchmark', $status, $output, 6);
$packet .= "\nThe memory in the test rows is that of the whole run with all its tests, not of one PDF. The benchmark renders each document in a fresh process with `memory_limit=128M`.\n\nCI runs the tests on every supported PHP version.\n";

[$status, $output] = $run('php tools/check-dependencies.php');
$packet .= "\n## Licences and dependencies\n\nOverall: ".($status === 0 ? 'passed' : '**failed**')."\n\n$output\n";

$packet .= "\n## Decisions\n\n";
foreach (glob("$root/docs/adr/[0-9]*.md") ?: [] as $file) {
    $text = (string) file_get_contents($file);
    preg_match('/^# (.+)$/m', $text, $title);
    preg_match('/^- Status: (.+)$/m', $text, $state);
    $packet .= '- '.($title[1] ?? basename($file)).' ('.($state[1] ?? 'no status').")\n";
}

$packet .= "\n## Test coverage gaps to look at\n\nClasses in `src/` that no test names. Some are covered through others, so this is a hint only.\n\n";
$tests = '';
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/tests", FilesystemIterator::SKIP_DOTS)) as $file) {
    $tests .= $file->getExtension() === 'php' ? file_get_contents($file->getPathname()) : '';
}
$largest = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/src", FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() === 'php') {
        $largest[substr($file->getPathname(), strlen($root) + 1)] = count(file($file->getPathname()) ?: []);
    }
}
ksort($largest);
foreach (array_keys($largest) as $path) {
    $packet .= preg_match('/\b'.basename($path, '.php').'\b/', $tests) === 1 ? '' : "- `$path`\n";
}
arsort($largest);
$packet .= "\n## Largest files\n\n";
foreach (array_slice($largest, 0, 15) as $path => $lines) {
    $packet .= "- `$path`: $lines lines\n";
}

$packet .= "\n## Changed files\n\n```\n".$run("git diff --stat=120 $range")[1]."\n```\n\n## Commits\n\n```\n".$run('git log --no-merges --oneline '.escapeshellarg("$base..HEAD"))[1]."\n```\n";
// Nothing about the machine it ran on.
$packet = str_replace([$root.'/', $root], '', $packet);

$earlier = '';
foreach ($reports as $report) {
    $earlier .= "\n### ".basename($report, '.md')."\n\n";
    // Only the tables, which hold the findings and their verdicts, each under its heading
    foreach (preg_split('/^## /m', (string) file_get_contents($report)) ?: [] as $section) {
        $table = implode("\n", preg_grep('/^\|/', explode("\n", $section)) ?: []);
        $earlier .= $table === '' ? '' : '#### '.strtok($section, "\n")."\n\n$table\n\n";
    }
}
$changed = array_filter(
    explode("\n", $run("git diff --name-only --diff-filter=d $range -- src")[1]),
    // The PDF layer comes from php-pdf; list the files of it that matter in focus.md.
    static fn (string $path): bool => str_ends_with($path, '.php') && ! str_starts_with($path, 'src/Pdf/Engine/'),
);
[$source, $included, $left] = (require __DIR__.'/review-source.php')($root, $commit, [...$wanted, ...$changed], SOURCE_LIMIT);
$sourceName = "papyrus-source-$date.md";
$source = "# Papyrus: source to review\n\nCommit `$commit`. ".count($included).' files, each with its line numbers. It belongs to the prompt `papyrus-review-prompt-'
    .$date."`.\n".($left === [] ? '' : "\nChanged as well, but left out for size: `".implode('`, `', $left)."`.\n").$source;

$design = '';
$documents = ['docs/architecture.md', 'docs/css-support.md'];
// The decisions that the focus names; without any, all that are still proposed
preg_match_all('~docs/adr/[0-9][\w-]+\.md~', $focus, $match);
$named = array_values(array_unique($match[0]));
foreach ($named === [] ? (glob("$root/docs/adr/[0-9]*.md") ?: []) : [] as $file) {
    if (preg_match('/^- Status: Proposed/m', (string) file_get_contents($file)) === 1) {
        $named[] = 'docs/adr/'.basename($file);
    }
}
array_push($documents, ...$named);
foreach ($documents as $path) {
    $design .= "\n## $path\n\n````markdown\n".trim($run('git show '.escapeshellarg("$commit:$path"))[1])."\n````\n";
}

$prompt = strtr((string) file_get_contents("$root/docs/review/request.md"), [
    '{{commit}}' => $commit, '{{base}}' => $baseCommit, '{{date}}' => $date, '{{topic}}' => $topic, '{{focus}}' => $focus,
    '{{source}}' => $sourceName, '{{files}}' => '`'.implode('`, `', $included).'`',
]);
$prompt .= "\n---\n\n# Design documents\n\nIn full, as in the commit.\n$design\n---\n\n# Earlier findings\n".($earlier === '' ? "\nNone: this is the first external review.\n" : $earlier)."\n---\n\n$packet";

$folder = "$root/build/review";
is_dir($folder) || mkdir($folder, 0777, true);
$target = "$folder/papyrus-review-prompt-$date.md";
file_put_contents($target, $prompt);
file_put_contents("$folder/$sourceName", $source);
foreach ([$target, "$folder/$sourceName"] as $file) {
    printf("Wrote %s (%d KB)\n", $file, filesize($file) / 1024);
}
