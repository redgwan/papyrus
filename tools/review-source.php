<?php

declare(strict_types=1);

/**
 * Collects committed files for a reviewer who cannot open the repository: each with its path
 * and line numbers. Only what is in the commit can end up here, never a local file.
 *
 * @param  list<string>  $wanted  Paths or patterns such as src/Layout/*.php; the most important first
 * @return array{string, list<string>, list<string>} the text, the files in it, and those left out for size
 */
return static function (string $root, string $commit, array $wanted, int $maxBytes): array {
    $git = static function (string $command) use ($root): string {
        exec('git -C '.escapeshellarg($root)." $command", $output, $status);
        if ($status !== 0) {
            throw new RuntimeException("git $command failed");
        }

        return implode("\n", $output);
    };
    $tracked = explode("\n", $git('ls-tree -r --name-only '.escapeshellarg($commit)));
    $paths = [];
    foreach ($wanted as $pattern) {
        $matches = array_filter($tracked, static fn (string $path): bool => fnmatch($pattern, $path));
        if ($matches === []) {
            throw new RuntimeException("No committed file matches \"$pattern\".");
        }
        $paths = [...$paths, ...array_filter($matches, static fn (string $path): bool => preg_match('/\.(php|md|css|json|neon|dist|ya?ml)$/', $path) === 1)];
    }

    $text = '';
    $included = $left = [];
    foreach (array_unique($paths) as $path) {
        $lines = explode("\n", $git('show '.escapeshellarg("$commit:$path")));
        $body = '';
        foreach ($lines as $number => $line) {
            $body .= sprintf("%4d  %s\n", $number + 1, $line);
        }
        // Four backticks, because Markdown files hold fences of three.
        $part = "\n## $path\n\n````text\n$body````\n";
        if (strlen($text) + strlen($part) > $maxBytes) {
            $left[] = $path;

            continue;
        }
        $text .= $part;
        $included[] = $path;
    }

    return [$text, $included, $left];
};
