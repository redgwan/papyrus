<?php

declare(strict_types=1);

namespace Papyrus\Asset;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Paint\Image;
use Papyrus\Paint\ImageSource;
use Papyrus\PapyrusException;
use Papyrus\Svg\SvgImages;

/**
 * Loads the files and data: URLs a document refers to. The document is untrusted:
 * nothing outside the base directory is read and no stream wrapper is ever used.
 */
final class AssetLoader implements ImageSource
{
    private const string NOT_FOUND = 'file not found or not allowed';
    private const string SPACE = " \t\r\n\f";
    /** Below this a reduced image is no longer worth showing. */
    private const int MIN_REDUCED_PIXELS = 10_000;

    private readonly ?string $root;

    /** @var array<string, Image|null> */
    private array $images = [];

    private int $decodedCost = 0;

    /** @var (\Closure(): SvgImages)|null Makes what draws SVG, which most documents never need */
    public ?\Closure $makeSvg = null;

    private ?SvgImages $svg = null;

    public function __construct(
        ?string $baseDir,
        private readonly Limits $limits,
        private readonly Warnings $warnings,
        private readonly bool $useGd = true,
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

    public function svg(): ?SvgImages
    {
        return $this->svg ??= $this->makeSvg === null ? null : ($this->makeSvg)();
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

    /** The file a URL reads, or null when it names none that may be read. */
    public function path(string $url, string $directory = ''): ?string
    {
        return $this->isData($url) ? null : $this->resolve($url, $directory);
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
            $this->warn($url, 'file is too large (over Limits::maxAssetBytes); make it smaller');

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
            $this->warn($url, 'file is too large (over Limits::maxAssetBytes); make it smaller');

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
            $this->warn($url, 'data is too large (over Limits::maxAssetBytes); make it smaller');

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
                $this->warn($url, 'data is too large (over Limits::maxAssetBytes); make it smaller');

                return null;
            }
            $payload = base64_decode($payload, true);
            if ($payload === false) {
                $this->warn($url, 'invalid base64 data');

                return null;
            }
        }
        if (strlen($payload) > $max) {
            $this->warn($url, 'data is too large (over Limits::maxAssetBytes); make it smaller');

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
        if ($type === null && $this->makeSvg !== null && SvgImages::is($bytes)) {
            return $this->svg()?->file($bytes, fn (string $why) => $this->warn($url, $why));
        }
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
            $this->warn($url, 'image has too many pixels (over Limits::maxImagePixels); make it smaller');

            return null;
        }
        if ($type === IMAGETYPE_PNG) {
            $bytes = $this->checkPng($bytes, $width, $height, $url);
        }

        return $bytes === null ? null : new Image($bytes, $width, $height);
    }

    /** The PNG to hand to the PDF backend, or null plus a warning if it is unsafe or too costly. */
    private function checkPng(string $png, int $width, int $height, string $url): ?string
    {
        $info = $this->inspectPng($png, $width, $height);
        if ($info === null) {
            $this->warn($url, 'corrupt image');

            return null;
        }
        // Other PNGs are embedded as they are and cost nothing to speak of.
        $unpacked = $info['interlaced'] || $info['alpha'];
        // Deinterlacing doubles the work per byte; splitting pixels and rows add to it.
        $cost = $unpacked ? $this->unpackingCost($info['size'] * ($info['interlaced'] ? 2 : 1), $width, $height) : 0;
        $remaining = $this->limits->maxTotalDecodedImageCost - $this->decodedCost;
        $limit = match (true) {
            $cost > $this->limits->maxDecodedImageCost => 'maxDecodedImageCost',
            $cost > $remaining => 'maxTotalDecodedImageCost',
            $unpacked && !$this->fitsInMemory($this->backendMemory($info, $width, $height)) => 'memory_limit',
            default => null,
        };
        if ($limit !== null && !($this->useGd && function_exists('imagecreatefromstring'))) {
            $remedy = $info['interlaced'] ? 'save it without interlacing, ' : '';
            $problem = $limit === 'memory_limit'
                ? 'not enough memory to embed the image (see memory_limit)'
                : "image is too slow to embed (over Limits::$limit)";
            $this->warn($url, "$problem; {$remedy}make it smaller or enable the gd extension");

            return null;
        }
        if (!$this->inflatesTo($png, $info['data'], $info['size'])) {
            $this->warn($url, 'corrupt image');

            return null;
        }
        if ($limit === null) {
            $this->decodedCost += $cost;

            return $png;
        }

        return $this->convert($png, $width, $height, $info['alpha'], $limit, $url);
    }

    private function unpackingCost(int $bytes, int $width, int $height): int
    {
        return $bytes + intdiv($width * $height, 2) + $height * 2;
    }

    /**
     * Rewrites a PNG with gd so that it is cheap enough to embed: without
     * interlacing, and with fewer pixels if it has transparency to unpack.
     */
    private function convert(string $png, int $width, int $height, bool $alpha, string $limit, string $url): ?string
    {
        $named = $limit === 'memory_limit' ? $limit : "Limits::$limit";
        $refusal = $limit === 'memory_limit'
            ? 'not enough memory to embed the image (see memory_limit); make it smaller'
            : "image is too slow to embed (over $named); make it smaller";
        // gd's own time, which shrinking the result does not save.
        $overhead = intdiv($width * $height, 4);
        $available = min($this->limits->maxDecodedImageCost, $this->limits->maxTotalDecodedImageCost - $this->decodedCost - $overhead);
        [$toWidth, $toHeight, $cost] = [$width, $height, 0];
        if ($alpha) {
            // An 8-bit RGBA pixel costs 4.5; rows add a little.
            // The backend then needs about 14 bytes per 8-bit RGBA pixel.
            $pixels = min(max(0, $available) / 4.6, max(0, $this->freeMemory()) / 14);
            $scale = min(1.0, sqrt($pixels / ($width * $height)));
            $toWidth = max(1, (int) ($width * $scale));
            $toHeight = max(1, (int) ($height * $scale));
            $cost = $this->unpackingCost($toHeight * (1 + 4 * $toWidth), $toWidth, $toHeight);
        }
        $reduced = $toWidth !== $width || $toHeight !== $height;
        if ($available < 0 || $cost > $available || ($reduced && $toWidth * $toHeight < self::MIN_REDUCED_PIXELS)) {
            $this->warn($url, $refusal);

            return null;
        }
        if (!$this->fitsInMemory(9 * ($width * $height + $toWidth * $toHeight))) {
            $this->warn($url, 'not enough memory to convert the image (see memory_limit); make it smaller');

            return null;
        }
        $this->decodedCost += $overhead + $cost;

        $result = $this->redraw($png, $toWidth, $toHeight, $alpha);
        // gd may express a transparent colour in a way that needs unpacking again.
        $info = $result === null ? null : $this->inspectPng($result, $toWidth, $toHeight);
        if ($info === null || $info['interlaced'] || ($info['alpha'] && !$alpha)) {
            $this->warn($url, 'image cannot be converted; save it without interlacing or make it smaller');

            return null;
        }
        if ($reduced) {
            $this->warnings->add(sprintf(
                'Image "%s" was reduced from %dx%d to %dx%d pixels (%s)',
                $this->shorten($url),
                $width,
                $height,
                $toWidth,
                $toHeight,
                $named,
            ));
        }

        return $result;
    }

    /**
     * the PDF engine's peak while unpacking, as measured: a multiple of the scanline
     * bytes, plus per-pixel palette alpha and per-row strings when interlaced.
     *
     * @param array{interlaced: bool, palette: bool, size: int, ...} $info
     */
    private function backendMemory(array $info, int $width, int $height): int
    {
        return ($info['interlaced'] ? 5 * $info['size'] + 80 * $height : intdiv(13 * $info['size'], 4))
            + ($info['palette'] ? 3 * $width * $height : 0);
    }

    private function freeMemory(): int
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));

        // The margin covers code loaded later and allocator overhead.
        return $limit <= 0 ? PHP_INT_MAX : $limit - memory_get_usage(true) - 4_000_000;
    }

    /** For gd, count about 9 bytes per pixel of the source and again of the target. */
    private function fitsInMemory(int $bytes): bool
    {
        return $bytes <= $this->freeMemory();
    }

    private function redraw(string $png, int $width, int $height, bool $alpha): ?string
    {
        $image = @imagecreatefromstring($png);
        if ($image === false) {
            return null;
        }
        if ($alpha) {
            $target = imagecreatetruecolor(max(1, $width), max(1, $height));
            if ($target === false || !imagepalettetotruecolor($image)) {
                return null;
            }
            imagealphablending($target, false);
            imagesavealpha($target, true);
            imagecopyresampled($target, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
            $image = $target;
        }
        imageinterlace($image, false);
        ob_start();
        // Unfiltered rows are far quicker for the backend to unpack.
        imagepng($image, null, 6, $alpha ? PNG_NO_FILTER : PNG_ALL_FILTERS);
        $result = (string) ob_get_clean();

        return $result === '' ? null : $result;
    }

    /**
     * What the backend will find in a PNG, or null if it is malformed.
     *
     * @return array{interlaced: bool, alpha: bool, palette: bool, depth: int, size: int, data: list<array{int, int}>}|null
     */
    private function inspectPng(string $png, int $width, int $height): ?array
    {
        // The size checked above is the one in the leading IHDR. A decoder may
        // honour a later IHDR instead, so there must be exactly one.
        if (strlen($png) < 33 || substr($png, 8, 8) !== "\0\0\0\x0DIHDR") {
            return null;
        }
        $depth = ord($png[24]);
        $colorType = ord($png[25]);
        $interlace = ord($png[28]);
        [$channels, $depths] = match ($colorType) {
            0 => [1, [1, 2, 4, 8, 16]],
            2 => [3, [8, 16]],
            3 => [1, [1, 2, 4, 8]],
            4 => [2, [8, 16]],
            6 => [4, [8, 16]],
            default => [0, []],
        };
        if (!in_array($depth, $depths, true) || $png[26] !== "\0" || $png[27] !== "\0" || $interlace > 1) {
            return null;
        }

        $length = strlen($png);
        $data = [];
        $transparency = '';
        // 33 = signature (8) + IHDR chunk (25).
        for ($at = 33; $at + 8 <= $length; $at += 12 + $size) {
            $size = (ord($png[$at]) << 24) | (ord($png[$at + 1]) << 16) | (ord($png[$at + 2]) << 8) | ord($png[$at + 3]);
            $type = substr($png, $at + 4, 4);
            if ($type === 'IHDR') {
                return null;
            }
            if ($type === 'IEND') {
                break;
            }
            if ($type === 'IDAT') {
                $data[] = [$at + 8, min($size, $length - $at - 8)];
            } elseif ($type === 'tRNS') {
                $transparency = substr($png, $at + 8, $size);
            }
        }

        return [
            'interlaced' => $interlace === 1,
            'alpha' => $colorType === 4 || $colorType === 6
                || ($colorType === 3 && strspn($transparency, "\xFF") !== strlen($transparency)),
            'palette' => $colorType === 3,
            'depth' => $depth,
            'size' => $this->scanlineBytes($width, $height, $channels * $depth, $interlace === 1),
            'data' => $data,
        ];
    }

    /** The inflated size of the image data: each row is one filter byte plus its pixels. */
    private function scanlineBytes(int $width, int $height, int $bits, bool $interlaced): int
    {
        // Adam7 passes: x start, y start, x step, y step.
        $passes = $interlaced
            ? [[0, 0, 8, 8], [4, 0, 8, 8], [0, 4, 4, 8], [2, 0, 4, 4], [0, 2, 2, 4], [1, 0, 2, 2], [0, 1, 1, 2]]
            : [[0, 0, 1, 1]];
        $total = 0;
        foreach ($passes as [$x, $y, $dx, $dy]) {
            $columns = intdiv($width - $x + $dx - 1, $dx);
            $rows = intdiv($height - $y + $dy - 1, $dy);
            if ($columns > 0 && $rows > 0) {
                $total += $rows * (1 + intdiv($columns * $bits + 7, 8));
            }
        }

        return $total;
    }

    /**
     * Whether the image data is a complete zlib stream of about $expected bytes.
     * The output is only counted, and small inputs keep each piece of it small.
     *
     * @param list<array{int, int}> $data offset and length of each IDAT payload
     */
    private function inflatesTo(string $png, array $data, int $expected): bool
    {
        $inflater = inflate_init(ZLIB_ENCODING_DEFLATE);
        if ($inflater === false) {
            return false;
        }
        $total = 0;
        foreach ($data as [$offset, $size]) {
            for ($done = 0; $done < $size; $done += 512) {
                $piece = @inflate_add($inflater, substr($png, $offset + $done, min(512, $size - $done)));
                if ($piece === false) {
                    return false;
                }
                $total += strlen($piece);
                if ($total > $expected + 1024) {
                    return false;
                }
                // Input after the end would silently start a new stream.
                if (inflate_get_status($inflater) === ZLIB_STREAM_END) {
                    return $total >= $expected;
                }
            }
        }

        return false;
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
        $this->warnings->add("Cannot load \"{$this->shorten($url)}\": $reason");
    }

    /** At most 100 bytes, so that a whole warning stays under 300. */
    private function shorten(string $url): string
    {
        $cut = strlen($url) > 100;
        $parts = $cut ? [substr($url, 0, 48), substr($url, -48)] : [$url];
        foreach ($parts as $i => $part) {
            $part = (string) preg_replace('/[\x00-\x1f\x7f]/', '?', mb_scrub($part, 'UTF-8'));
            // Scrubbing can lengthen invalid input, so cut again.
            $parts[$i] = $i === 0
                ? mb_strcut($part, 0, $cut ? 48 : 100, 'UTF-8')
                : mb_strcut($part, max(0, strlen($part) - 48), null, 'UTF-8');
        }

        return implode('...', $parts);
    }
}
