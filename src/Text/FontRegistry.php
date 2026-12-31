<?php

declare(strict_types=1);

namespace Papyrus\Text;

use Papyrus\Diagnostics\Warnings;

/** The fonts a document may use: the bundled ones and those added to it. System fonts are never read. */
final class FontRegistry implements FontProvider
{
    private const DEFAULT_FAMILY = 'noto sans';

    private const ALIASES = [
        'sans-serif' => 'noto sans',
        'system-ui' => 'noto sans',
        'arial' => 'noto sans',
        'helvetica' => 'noto sans',
        'serif' => 'noto serif',
        'times' => 'noto serif',
        'times new roman' => 'noto serif',
        'georgia' => 'noto serif',
        'monospace' => 'noto sans mono',
        'courier' => 'noto sans mono',
        'courier new' => 'noto sans mono',
        'consolas' => 'noto sans mono',
        'menlo' => 'noto sans mono',
    ];

    /** Upright and italic faces; families without italics are drawn upright. */
    private const SANS_FACES = ['Regular' => [400, false], 'Bold' => [700, false], 'Italic' => [400, true], 'BoldItalic' => [700, true]];

    /** File prefix and faces of each bundled family */
    private const BUNDLED = [
        'noto sans' => ['NotoSans', self::SANS_FACES],
        'noto serif' => ['NotoSerif', self::SANS_FACES],
        'noto sans mono' => ['NotoSansMono', ['Regular' => [400, false], 'Bold' => [700, false]]],
        'noto sans bengali' => ['NotoSansBengali', ['Regular' => [400, false], 'Bold' => [700, false]]],
        'noto serif bengali' => ['NotoSerifBengali', ['Regular' => [400, false], 'Bold' => [700, false]]],
        'noto naskh arabic' => ['NotoNaskhArabic', ['Regular' => [400, false], 'Bold' => [700, false]]],
        'noto sans hebrew' => ['NotoSansHebrew', ['Regular' => [400, false], 'Bold' => [700, false]]],
        'noto nastaliq urdu' => ['NotoNastaliqUrdu', ['Regular' => [400, false], 'Bold' => [700, false]]],
        'noto sans devanagari' => ['NotoSansDevanagari', ['Regular' => [400, false], 'Bold' => [700, false]]],
        'noto serif devanagari' => ['NotoSerifDevanagari', ['Regular' => [400, false], 'Bold' => [700, false]]],
    ];

    /** Bundled families that look alike and complete each other's scripts */
    private const COMPANIONS = [
        'noto sans' => ['noto sans bengali', 'noto sans devanagari'],
        'noto serif' => ['noto serif bengali', 'noto serif devanagari'],
    ];

    /** @var array<string, list<array{source: string, isBytes: bool, key: string, weight: int, italic: bool, bundled: bool, face?: int|string}>> */
    private array $families = [];

    /** @var array<string, Font|false> Opened faces; false for one that could not be read */
    private array $fonts = [];

    /** A document may name any number of families, so the caches below start again when they are full. */
    private const CACHE_MAX = 512;

    /** @var array<string, Font> First fonts by families, weight and style */
    private array $primaries = [];

    /** @var array<string, Font|false> Closest faces by family, weight and style; false if there is none */
    private array $faces = [];

    /**
     * @param \Closure(string, bool, int|string=): Font $factory Takes a path, or the file's bytes when the flag
     *        is true, and for a face of a font collection other than the first, its number or name
     */
    public function __construct(private readonly Warnings $warnings, private readonly \Closure $factory)
    {
        $directory = dirname(__DIR__, 2).'/resources/fonts/';
        foreach (self::BUNDLED as $family => [$file, $faces]) {
            foreach ($faces as $style => [$weight, $italic]) {
                $this->families[$family][] = [
                    'source' => $directory.$file.'-'.$style.'.ttf',
                    'isBytes' => false,
                    'key' => $directory.$file.'-'.$style.'.ttf',
                    'weight' => $weight,
                    'italic' => $italic,
                    'bundled' => true,
                ];
            }
        }
    }

    public function addFile(string $family, string $path, int $weight = 400, bool $italic = false, int|string $face = 0): void
    {
        $this->add($family, $path, false, $weight, $italic, $face);
    }

    public function addBytes(string $family, string $bytes, int $weight = 400, bool $italic = false, int|string $face = 0): void
    {
        $this->add($family, $bytes, true, $weight, $italic, $face);
    }

    public function runs(string $text, array $families, int $weight, bool $italic, string $indicLetter = ''): array
    {
        $text = mb_scrub($text, 'UTF-8');
        if ($text === '') {
            return [];
        }
        $primary = $this->primary($families, $weight, $italic);
        if ($primary->supports($text)) {
            return [['text' => $text, 'font' => $primary]];
        }

        $names = $this->chain($families);
        $runs = [];
        $missing = [];
        $joiner = '';
        // A base character keeps its combining marks and joiners.
        foreach (Clusters::each($text) as $cluster) {
            $last = array_key_last($runs);
            // Our joiner goes with the letters beside it, so that they are shaped with it.
            if ($cluster === GlyphRun::JOINER && $last === null) {
                $joiner = $cluster;

                continue;
            }
            if ($last !== null && ($cluster === GlyphRun::JOINER || preg_match('/^\p{Cc}+$/u', $cluster) === 1)) {
                $runs[$last]['text'] .= $cluster;

                continue;
            }
            $isDanda = str_starts_with($cluster, '।') || str_starts_with($cluster, '॥');
            $indicLetter = $isDanda ? $indicLetter : self::indicLetter($cluster, $indicLetter);
            $font = ($isDanda && $indicLetter !== '' ? $this->find($names, $weight, $italic, $indicLetter.$cluster) : null)
                ?? $this->find($names, $weight, $italic, $cluster)
                ?? $this->find($names, $weight, $italic, mb_substr($cluster, 0, 1, 'UTF-8'));
            foreach (mb_str_split($cluster, 1, 'UTF-8') as $char) {
                // A missing space is simply drawn as a space.
                if (preg_match('/\p{Z}/u', $char) !== 1 && !($font ?? $primary)->supports($char)) {
                    $missing[sprintf('U+%04X', (int) mb_ord($char, 'UTF-8'))] = true;
                }
            }
            $font ??= $primary;
            $cluster = $joiner.$cluster;
            $joiner = '';
            if ($last !== null && $runs[$last]['font'] === $font) {
                $runs[$last]['text'] .= $cluster;
            } else {
                $runs[] = ['text' => $cluster, 'font' => $font];
            }
        }
        if ($missing !== []) {
            $this->warnings->add('No font has a glyph for '.implode(', ', array_keys($missing)));
        }

        return $runs;
    }

    public function primary(array $families, int $weight, bool $italic): Font
    {
        // Hashed, because the names may be as long as the document.
        $key = hash('xxh128', serialize([$families, $weight, $italic]));
        if (isset($this->primaries[$key])) {
            return $this->primaries[$key];
        }
        $requested = false;
        foreach ($families as $family) {
            $requested = $requested || $this->resolve($family) !== null;
        }
        if (!$requested && $families !== []) {
            $this->warnings->add('Unknown font family: '.implode(', ', $families));
        }
        foreach ($this->chain($families) as $name) {
            $font = $this->face($name, $weight, $italic);
            if ($font !== null) {
                if (count($this->primaries) >= self::CACHE_MAX) {
                    $this->primaries = [];
                }

                return $this->primaries[$key] = $font;
            }
        }

        throw new \RuntimeException('No usable font, not even the bundled ones.');
    }

    private function add(string $family, string $source, bool $isBytes, int $weight, bool $italic, int|string $number): void
    {
        $name = $this->normalize($family);
        // A family defined by the document replaces the bundled one of the same name.
        $faces = array_values(array_filter($this->families[$name] ?? [], static fn (array $face): bool => !$face['bundled']));
        $key = $isBytes ? 'bytes:'.hash('xxh128', $source) : $source;
        $key .= $number === 0 ? '' : "\0$number";
        $faces[] = ['source' => $source, 'isBytes' => $isBytes, 'key' => $key, 'weight' => $weight, 'italic' => $italic, 'bundled' => false, 'face' => $number];
        $this->families[$name] = $faces;
        $this->primaries = $this->faces = [];
    }

    private function normalize(string $family): string
    {
        return mb_strtolower(trim($family, " \t\n\r\"'"), 'UTF-8');
    }

    private function resolve(string $family): ?string
    {
        $name = $this->normalize($family);
        if (isset($this->families[$name])) {
            return $name;
        }

        return self::ALIASES[$name] ?? null;
    }

    /**
     * Requested families, then the default, then every other one.
     *
     * @param  list<string>  $families
     * @return list<string>
     */
    private function chain(array $families): array
    {
        $names = [];
        foreach ($families as $family) {
            $name = $this->resolve($family);
            array_push($names, $name, ...self::COMPANIONS[$name ?? ''] ?? []);
        }
        array_push($names, self::DEFAULT_FAMILY, ...self::COMPANIONS[self::DEFAULT_FAMILY]);
        array_push($names, ...array_map(strval(...), array_keys($this->families)));

        return array_values(array_unique(array_filter($names, static fn (?string $name): bool => $name !== null)));
    }

    /**
     * The last letter or sign of an Indic script in the text, or the one before it. Several scripts
     * share the danda, so it does not count: it is drawn in the font of the letters it follows.
     */
    public static function indicLetter(string $text, string $before = ''): string
    {
        if (!str_contains($text, "\xE0")) {
            return $before;
        }

        // U+0900 to U+0DFF without U+0964 and U+0965, the single and the double danda
        return preg_match('/.*(\xE0(?!\xA5[\xA4\xA5])[\xA4-\xB7][\x80-\xBF])/s', $text, $match) === 1 ? $match[1] : $before;
    }

    /** @param list<string> $names */
    private function find(array $names, int $weight, bool $italic, string $text): ?Font
    {
        foreach ($names as $name) {
            $font = $this->face($name, $weight, $italic);
            if ($font !== null && $font->supports($text)) {
                return $font;
            }
        }

        return null;
    }

    private function face(string $family, int $weight, bool $italic): ?Font
    {
        $key = $family."\0".$weight.($italic ? 'i' : '');
        if (!isset($this->faces[$key])) {
            if (count($this->faces) >= self::CACHE_MAX) {
                $this->faces = [];
            }
            $this->faces[$key] = $this->closestFace($family, $weight, $italic) ?? false;
        }

        return $this->faces[$key] ?: null;
    }

    /** The closest readable face of a family, following CSS Fonts 4 font matching. */
    private function closestFace(string $family, int $weight, bool $italic): ?Font
    {
        // Later definitions win over earlier ones with the same descriptors.
        $faces = array_reverse($this->families[$family] ?? [], true);
        uasort($faces, fn (array $a, array $b): int => [$a['italic'] !== $italic, ...$this->rank($a['weight'], $weight)]
            <=> [$b['italic'] !== $italic, ...$this->rank($b['weight'], $weight)]);

        foreach ($faces as $face) {
            $font = $this->fonts[$face['key']] ??= $this->open($family, $face['source'], $face['isBytes'], $face['face'] ?? 0);
            if ($font !== false) {
                return $font;
            }
        }

        return null;
    }

    /** @return array{int, int} Sorts the preferred weights first */
    private function rank(int $weight, int $desired): array
    {
        if ($desired >= 400 && $desired <= 500) {
            return match (true) {
                $weight >= $desired && $weight <= 500 => [0, $weight],
                $weight < $desired => [1, -$weight],
                default => [2, $weight],
            };
        }
        if ($desired < 400) {
            return $weight <= $desired ? [0, -$weight] : [1, $weight];
        }

        return $weight >= $desired ? [0, $weight] : [1, -$weight];
    }

    private function open(string $family, string $source, bool $isBytes, int|string $face): Font|false
    {
        try {
            return $face === 0 ? ($this->factory)($source, $isBytes) : ($this->factory)($source, $isBytes, $face);
        } catch (\Throwable $error) {
            $this->warnings->add(sprintf('A font of family "%s" could not be read: %s', $family, $error->getMessage()));

            return false;
        }
    }
}
