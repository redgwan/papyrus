<?php

declare(strict_types=1);

/*
 * Checks licences, upkeep and PHP support of Composer packages, and looks for foreign code in ours.
 *
 *   php tools/check-dependencies.php                 what is installed, and our own source
 *   php tools/check-dependencies.php vendor/name     a package we might add, with all it needs
 *
 * Exits with 1 when something breaks a rule of docs/adr/0009-licence-and-dependency-policy.md.
 */

const LICENCES = ['MIT', 'MIT-0', 'ISC', '0BSD', 'BSD-2-Clause', 'BSD-3-Clause', 'Apache-2.0', 'Unlicense'];
/** Those Papyrus requires, and those that every PHP has */
const EXTENSIONS = [
    'ext-dom', 'ext-mbstring', 'ext-zlib',
    'ext-date', 'ext-hash', 'ext-json', 'ext-pcre', 'ext-random', 'ext-reflection', 'ext-spl', 'ext-standard',
];
const PHP_VERSIONS = ['8.4.0', '8.5.0', '8.6.0'];
const STALE_MONTHS = 24;

/** @return array{int, string} */
function run(string $command, string $directory): array
{
    exec('cd '.escapeshellarg($directory)." && $command 2>&1", $output, $status);

    return [$status, implode("\n", $output)];
}

/**
 * @param  array<string, mixed>  $package  An entry of composer.lock or installed.json
 * @return array{list<string>, list<string>} Broken rules and warnings
 */
function examine(array $package, bool $isDev): array
{
    $errors = $warnings = [];
    $licences = (array) ($package['license'] ?? []);
    // Composer lists alternatives: one that we may use is enough.
    if (array_intersect($licences, LICENCES) === []) {
        $errors[] = 'licence '.($licences === [] ? 'unknown' : implode(' or ', $licences));
    }
    if (($package['abandoned'] ?? false) !== false) {
        $errors[] = 'abandoned';
    }
    $time = isset($package['time']) ? new DateTimeImmutable($package['time']) : null;
    if ($time === null || $time < new DateTimeImmutable('-'.STALE_MONTHS.' months')) {
        $warnings[] = 'no release in '.STALE_MONTHS.' months';
    }
    if (! $isDev) {
        foreach (array_map(strval(...), array_keys($package['require'] ?? [])) as $name) {
            if (str_starts_with($name, 'ext-') && ! in_array(strtolower($name), EXTENSIONS, true)) {
                $errors[] = "needs $name";
            }
        }
        if (in_array($package['type'] ?? 'library', ['composer-plugin', 'metapackage'], true)) {
            $errors[] = "type {$package['type']}";
        }
    }

    return [$errors, $warnings];
}

/** @param list<array<string, mixed>> $packages */
function report(array $packages, callable $isDev): int
{
    $failures = 0;
    echo "| Package | Version | Used for | Licence | Released | PHP | Result |\n|---|---|---|---|---|---|---|\n";
    foreach ($packages as $package) {
        $dev = $isDev($package['name']);
        [$errors, $warnings] = examine($package, $dev);
        $failures += count($errors);
        $result = $errors !== [] ? '**Fails:** '.implode(', ', $errors) : 'OK';
        printf(
            "| %s | %s | %s | %s | %s | %s | %s |\n",
            $package['name'],
            $package['version'],
            $dev ? 'development' : 'runtime',
            implode(' or ', (array) ($package['license'] ?? ['?'])),
            substr($package['time'] ?? '?', 0, 10),
            str_replace('|', '\|', $package['require']['php'] ?? '-'),
            $result.($warnings !== [] ? '; '.implode(', ', $warnings) : ''),
        );
    }

    return $failures;
}

/** Names of copyleft licences and of the projects we must not copy from, in our own files. */
function foreignCode(string $root): int
{
    $found = 0;
    foreach (['src', 'tests', 'tools', 'resources', 'examples'] as $folder) {
        if (! is_dir("$root/$folder")) {
            continue;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$folder", FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = substr($file->getPathname(), strlen($root) + 1);
            if ($path === 'tools/check-dependencies.php' || ! preg_match('/\.(php|py|html|css|txt|md|js)$/', $path)) {
                continue;
            }
            $lines = file($file->getPathname()) ?: [];
            foreach (preg_grep('/\b[AL]?GPL|General Public Licen[cs]e|\b(?:mpdf|dompdf|tcpdf|tc-lib|ivopdf)\b/i', $lines) ?: [] as $number => $line) {
                echo '- ', $path, ':', $number + 1, ' `', mb_strcut(trim($line), 0, 120), "`\n";
                $found++;
            }
        }
    }
    echo $found === 0 ? "Nothing found.\n" : "\nA mention is no proof of copying. Look at each one.\n";

    return $found;
}

$root = dirname(__DIR__);
$candidate = $argv[1] ?? null;
$failures = 0;

if ($candidate !== null) {
    if (preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+(?::[^\s]+)?$~i', $candidate) !== 1) {
        fwrite(STDERR, "Give a package name such as vendor/name or vendor/name:^2.0\n");
        exit(2);
    }
    $directory = sys_get_temp_dir().'/papyrus-dependency-'.bin2hex(random_bytes(6));
    mkdir($directory);
    $packages = [];
    echo "# $candidate and everything it needs\n\n";
    foreach (PHP_VERSIONS as $php) {
        // Nothing is downloaded or run: Composer only works out which packages it would install.
        file_put_contents("$directory/composer.json", json_encode(['config' => ['platform' => ['php' => $php]]]));
        @unlink("$directory/composer.lock");
        [$status, $output] = run('composer require --no-install --no-scripts --no-plugins --no-interaction '.escapeshellarg($candidate), $directory);
        echo "- PHP $php: ", $status === 0 ? 'can be installed' : '**cannot be installed**', "\n";
        if ($status !== 0) {
            $failures++;
            echo "\n```\n$output\n```\n\n";

            continue;
        }
        $lock = json_decode((string) file_get_contents("$directory/composer.lock"), true, 512, JSON_THROW_ON_ERROR);
        $packages = $lock['packages'];
    }
    echo "\n";
    $failures += report($packages, static fn (string $name): bool => false);
    if ($packages !== []) {
        [$status, $output] = run('composer audit --locked --no-plugins', $directory);
        $failures += $status === 0 ? 0 : 1;
        echo "\nKnown vulnerabilities: ", $status === 0 ? "none reported.\n" : "\n\n```\n$output\n```\n";
    }
    array_map(unlink(...), glob("$directory/*") ?: []);
    rmdir($directory);
    echo "\nStill to check by hand: open issues, number of maintainers, code quality, where its code comes from,\n",
        "and whether a small piece of our own code would do.\n";
    exit($failures === 0 ? 0 : 1);
}

$installed = json_decode((string) file_get_contents("$root/vendor/composer/installed.json"), true, 512, JSON_THROW_ON_ERROR);
echo "### Installed packages\n\n";
$failures += report($installed['packages'], static fn (string $name): bool => in_array($name, $installed['dev-package-names'], true));

[$status, $output] = run('composer audit --no-plugins', $root);
$failures += $status === 0 ? 0 : 1;
echo "\nKnown vulnerabilities: ", $status === 0 ? "none reported.\n" : "\n\n```\n$output\n```\n";

echo "\n### Mentions of licences or projects we must not copy from\n\n";
foreignCode($root);

exit($failures === 0 ? 0 : 1);
