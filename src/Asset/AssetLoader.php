<?php

declare(strict_types=1);

namespace Papyrus\Asset;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Paint\Image;
use Papyrus\PapyrusException;

/**
 * Loads the files and data: URLs a document refers to. The document is untrusted:
 * nothing outside the base directory is read and no stream wrapper is ever used.
 */
final class AssetLoader
{
    private const string NOT_FOUND = 'file not found or not allowed';
    private const string SPACE = " \t\r\n\f";

    private readonly ?string $root;

    /** @var array<string, Image|null> */
    private array $images = [];

    public function __construct(
        ?string $baseDir,
        private readonly Limits $limits,
        private readonly Warnings $warnings,
    ) {
        if ($baseDir === null) {
            $this->root = null;

            return;
        }
        // realpath('') is the working directory, which nobody asked to expose.
        $root = $baseDir === '' || str_contains($baseDir, "\0") ? false : realpath($baseDir);
        if ($root === false || !is_dir($root)) {
            throw new PapyrusException('The asset base directory does not exist.');
        }
        $this->root = rtrim($root, '/\\') . DIRECTORY_SEPARATOR;
    }

    /** @param string $directory relative to the base directory */
    public function read(string $url, string $directory = ''): ?string
    {
        $url = trim($url, self::SPACE);
        if ($this->isData($url)) {
            return $this->decode($url);
        }
        $path = $this->resolve($url, $directory);

        return $path === null ? null : $this->readFile($path, $url);
    }

    /** @param string $directory relative to the base directory */
    public function image(string $url, string $directory = ''): ?Image
    {
        $url = trim($url, self::SPACE);
        if ($this->isData($url)) {
            $key = 'data:' . hash('sha256', $url);
            $path = null;
        } else {
            $path = $this->resolve($url, $directory);
            if ($path === null) {
                return null;
            }
            $key = $path;
        }
        if (!array_key_exists($key, $this->images)) {
            $bytes = $path === null ? $this->decode($url) : $this->readFile($path, $url);
            $this->images[$key] = $bytes === null ? null : $this->toImage($bytes, $url);
        }

        return $this->images[$key];
    }

    /** The folder, relative to the base directory, that URLs inside the file at $url start from. */
    public function directoryOf(string $url, string $directory = ''): string
    {
        $url = trim($url, self::SPACE);
        $path = $this->isData($url) ? null : $this->localPath($url);
        if ($path === null) {
            return $directory;
        }
        $parent = dirname($this->join($directory, $path));

        return $parent === '.' ? '' : $parent;
    }

    private function isData(string $url): bool
    {
        return strncasecmp($url, 'data:', 5) === 0;
    }

    /** The decoded relative path named by $url, or null if it is anything else. */
    private function localPath(string $url): ?string
    {
        if (preg_match('/[\x00-\x1f\x7f]/', $url) === 1) {
            return null;
        }
        $path = rawurldecode(substr($url, 0, strcspn($url, '?#')));

        return $this->isRelative($path) ? $path : null;
    }

    private function isRelative(string $path): bool
    {
        // Spaces are removed first so that "ph ar:" is still seen as a scheme.
        $compact = str_replace(' ', '', $path);

        return preg_match('/[\x00-\x1f\x7f\\\\]/', $path) === 0
            && preg_match('/^[a-z][a-z0-9+.\-]*:/i', $compact) === 0
            && !str_starts_with($compact, '/');
    }

    private function join(string $directory, string $path): string
    {
        return $directory === '' ? $path : rtrim($directory, '/') . '/' . $path;
    }

    private function resolve(string $url, string $directory): ?string
    {
        if ($this->root === null) {
            $this->warn($url, 'file access is disabled');

            return null;
        }
        $path = $this->localPath($url);
        if ($path === null || !$this->isRelative($directory)) {
            $this->warn($url, 'only data: URLs and relative paths are allowed');

            return null;
        }
        // The root prefix is absolute, so the result can never name a stream wrapper.
        $full = $this->root . $this->join($directory, $path);
        $real = strlen($full) > PHP_MAXPATHLEN ? false : @realpath($full);
        if ($real === false || !str_starts_with($real, $this->root) || !is_file($real)) {
            $this->warn($url, self::NOT_FOUND);

            return null;
        }

        return $real;
    }

    private function readFile(string $path, string $url): ?string
    {
        $max = $this->limits->maxAssetBytes;
        clearstatcache(true, $path);
        if (@filesize($path) > $max) {
            $this->warn($url, 'file is too large');

            return null;
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            $this->warn($url, self::NOT_FOUND);

            return null;
        }
        // Read in chunks: the file may grow after the size check.
        $bytes = '';
        while (strlen($bytes) <= $max) {
            $chunk = @fread($handle, max(1, min(65536, $max - strlen($bytes) + 1)));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $bytes .= $chunk;
        }
        fclose($handle);
        if (strlen($bytes) > $max) {
            $this->warn($url, 'file is too large');

            return null;
        }

        return $bytes;
    }

    private function decode(string $url): ?string
    {
        $comma = strpos($url, ',');
        if ($comma === false) {
            $this->warn($url, 'malformed data: URL');

            return null;
        }
        $max = $this->limits->maxAssetBytes;
        // Percent encoding takes at most three characters per byte.
        if (strlen($url) - $comma - 1 > $max * 3 + 1024) {
            $this->warn($url, 'data is too large');

            return null;
        }
        $isBase64 = preg_match('/;\s*base64\s*$/i', substr($url, 5, $comma - 5)) === 1;
        $payload = substr($url, $comma + 1);
        if ($isBase64) {
            $payload = substr($payload, 0, strcspn($payload, '#'));
        }
        $payload = rawurldecode($payload);
        if ($isBase64) {
            $payload = str_replace([' ', "\t", "\r", "\n", "\f"], '', $payload);
            if (strlen($payload) > (intdiv($max, 3) + 1) * 4) {
                $this->warn($url, 'data is too large');

                return null;
            }
            $payload = base64_decode($payload, true);
            if ($payload === false) {
                $this->warn($url, 'invalid base64 data');

                return null;
            }
        }
        if (strlen($payload) > $max) {
            $this->warn($url, 'data is too large');

            return null;
        }

        return $payload;
    }

    private function toImage(string $bytes, string $url): ?Image
    {
        $type = match (true) {
            str_starts_with($bytes, "\x89PNG\r\n\x1a\n") => IMAGETYPE_PNG,
            str_starts_with($bytes, "\xFF\xD8\xFF") => IMAGETYPE_JPEG,
            default => null,
        };
        if ($type === null) {
            $format = $this->unsupportedFormat($bytes);
            $this->warn($url, ($format === null ? 'unsupported image format' : "$format images are not supported") . ' (use PNG or JPEG)');

            return null;
        }
        // Reads the header only; no pixel is decoded.
        $info = @getimagesizefromstring($bytes);
        if ($info === false || $info[2] !== $type || $info[0] < 1 || $info[1] < 1) {
            $this->warn($url, 'corrupt image');

            return null;
        }
        [$width, $height] = $info;
        if ($width * $height > $this->limits->maxImagePixels) {
            $this->warn($url, 'image has too many pixels');

            return null;
        }
        if ($type === IMAGETYPE_PNG && !$this->hasSoundChunks($bytes)) {
            $this->warn($url, 'corrupt image');

            return null;
        }

        return new Image($bytes, $width, $height);
    }

    /**
     * The size checked above is the one in the leading IHDR. A decoder may honour
     * a later IHDR instead, so there must be exactly one.
     */
    private function hasSoundChunks(string $png): bool
    {
        if (substr($png, 8, 8) !== "\0\0\0\x0DIHDR") {
            return false;
        }
        $length = strlen($png);
        $hasData = false;
        // 33 = signature (8) + IHDR chunk (25).
        for ($at = 33; $at + 8 <= $length; $at += 12 + $size) {
            $size = (ord($png[$at]) << 24) | (ord($png[$at + 1]) << 16) | (ord($png[$at + 2]) << 8) | ord($png[$at + 3]);
            $type = substr($png, $at + 4, 4);
            if ($type === 'IHDR') {
                return false;
            }
            if ($type === 'IEND') {
                break;
            }
            $hasData = $hasData || ($type === 'IDAT' && $size > 0);
        }

        return $hasData;
    }

    private function unsupportedFormat(string $bytes): ?string
    {
        if (str_starts_with($bytes, 'GIF8')) {
            return 'GIF';
        }
        if (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
            return 'WebP';
        }
        $head = ltrim(substr($bytes, 0, 4096), "\xEF\xBB\xBF" . self::SPACE);

        return str_starts_with($head, '<') && stripos($head, '<svg') !== false ? 'SVG' : null;
    }

    private function warn(string $url, string $reason): void
    {
        $shown = mb_scrub(substr($url, 0, 400), 'UTF-8');
        $shown = (string) preg_replace('/[\x00-\x1f\x7f]/', '?', $shown);
        if (mb_strlen($shown, 'UTF-8') > 80 || strlen($url) > 400) {
            $shown = mb_substr($shown, 0, 80, 'UTF-8') . '...';
        }
        $this->warnings->add("Cannot load \"$shown\": $reason");
    }
}
