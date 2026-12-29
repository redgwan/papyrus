<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Papyrus\Asset\AssetLoader;
use Papyrus\Css\Declaration;
use Papyrus\Css\StyleSheet;
use Papyrus\Css\Token;
use Papyrus\Css\Values;
use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Text\FontRegistry;

/**
 * Registers the faces declared with @font-face. A face takes the first readable source that is
 * a TrueType or OpenType file or collection; local() and other formats are skipped. The fragment
 * of a URL picks a face of a collection, by number from 0 or by PostScript name.
 */
final class FontFaces
{
    private const array FORMATS = ['truetype', 'opentype', 'collection'];

    private const string TOO_MUCH = 'Skipped a font file: @font-face loads too much (Limits::$maxFontBytes)';

    private int $faces = 0;

    /** @var array<string, string|null> What each file gave */
    private array $paths = [];

    /** @var array<string, string|null> What each URL gave, so that a file is read once */
    private array $read = [];

    /** @var array<string, string> One copy of each font file, by its hash */
    private array $files = [];

    private int $bytes = 0;

    public function __construct(
        private readonly StyleSheet $sheet,
        private readonly AssetLoader $assets,
        private readonly FontRegistry $fonts,
        private readonly Warnings $warnings,
        private readonly Limits $limits = new Limits(),
    ) {
    }

    public function register(): void
    {
        foreach ($this->sheet->fontFaces as $face) {
            Budget::check();
            if ($this->faces >= $this->limits->maxFontFaces) {
                $this->warnings->add("Ignored @font-face rules beyond the first {$this->limits->maxFontFaces} (Limits::\$maxFontFaces)");

                return;
            }
            $this->face($face['declarations'], $face['directory']);
        }
    }

    /** @param list<Declaration> $declarations */
    private function face(array $declarations, string $directory): void
    {
        $family = null;
        $weight = 400;
        $italic = false;
        $source = [];
        foreach ($declarations as $declaration) {
            if ($declaration->name === 'font-family') {
                $family = self::family($declaration->value);
            } elseif ($declaration->name === 'font-weight') {
                $weight = $this->weight($declaration->value);
            } elseif ($declaration->name === 'font-style') {
                $italic = $this->style($declaration->value);
            } elseif ($declaration->name === 'src') {
                $source = $declaration->value;
            }
        }
        if ($family === null) {
            $this->warnings->add('Ignored @font-face rule without a usable font-family');

            return;
        }
        [$bytes, $number] = $this->source($source, $directory, $family) ?? [null, 0];
        if ($bytes === null) {
            $this->warnings->add("Ignored @font-face rule for \"$family\": no usable src");

            return;
        }
        $this->faces++;
        $this->fonts->addBytes($family, $bytes, $weight, $italic, $number);
    }

    /**
     * The first comma-separated source that can be read, in order.
     *
     * @param  list<Token>  $value
     * @return array{string, int|string}|null The file and the face of a collection it names
     */
    private function source(array $value, string $directory, string $family): ?array
    {
        foreach (self::entries($value) as $entry) {
            Budget::check();
            $parts = array_values(array_filter($entry, static fn (Token $token): bool => $token->type !== 'ws'));
            $url = self::url($parts);
            if ($url === null) {
                continue;
            }
            $format = self::format($parts);
            if ($format !== null && ! in_array($format, self::FORMATS, true)) {
                $this->warnings->add("Skipped the \"$format\" source of @font-face \"$family\": only TrueType and OpenType fonts are supported");

                continue;
            }
            [$url, $fragment] = explode('#', $url, 2) + [1 => ''];
            $bytes = $this->file($url, $directory);
            if ($bytes !== null) {
                return [$bytes, str_starts_with($bytes, 'ttcf') ? self::collectionFace($fragment) : 0];
            }
        }

        return null;
    }

    private static function collectionFace(string $fragment): int|string
    {
        $fragment = rawurldecode($fragment);
        if (preg_match('/^[0-9]{0,4}$/D', $fragment) === 1) {
            return (int) $fragment;
        }

        return $fragment;
    }

    private function file(string $url, string $directory): ?string
    {
        $key = hash('xxh128', "$directory\0$url");
        if (array_key_exists($key, $this->read)) {
            return $this->read[$key];
        }
        // By the file, not the URL, which can be spelled in any number of ways.
        $path = $this->assets->path($url, $directory);
        if ($path !== null && array_key_exists($path, $this->paths)) {
            return $this->read[$key] = $this->paths[$path];
        }
        $bytes = null;
        if ($path !== null && @filesize($path) > $this->limits->maxFontBytes - $this->bytes) {
            $this->warnings->add(self::TOO_MUCH);
        } else {
            $bytes = $this->assets->read($url, $directory);
        }
        if ($bytes !== null) {
            $hash = hash('xxh128', $bytes);
            if (isset($this->files[$hash])) {
                $bytes = $this->files[$hash];
            } elseif ($this->bytes + strlen($bytes) > $this->limits->maxFontBytes) {
                $this->warnings->add(self::TOO_MUCH);
                $bytes = null;
            } else {
                $this->bytes += strlen($bytes);
                $this->files[$hash] = $bytes;
            }
        }
        if ($path !== null) {
            $this->paths[$path] = $bytes;
        }

        return $this->read[$key] = $bytes;
    }

    /**
     * The URL of a url() source. A local() source has none and is skipped.
     *
     * @param  list<Token>  $parts  without whitespace
     */
    private static function url(array $parts): ?string
    {
        $first = $parts[0] ?? null;
        if ($first === null) {
            return null;
        }
        if ($first->type === 'url') {
            return $first->value;
        }
        if ($first->type === 'function' && $first->value === 'url' && ($parts[1] ?? null)?->type === 'string') {
            return $parts[1]->value;
        }

        return null;
    }

    /**
     * The lowercase format() of a source, or null when it has none.
     *
     * @param  list<Token>  $parts  without whitespace
     */
    private static function format(array $parts): ?string
    {
        foreach ($parts as $index => $token) {
            if ($token->type === 'function' && $token->value === 'format') {
                $argument = $parts[$index + 1] ?? null;

                return $argument !== null && ($argument->type === 'string' || $argument->type === 'ident')
                    ? strtolower($argument->value)
                    : '';
            }
        }

        return null;
    }

    /**
     * Each comma-separated entry of a src value.
     *
     * @param  list<Token>  $value
     * @return list<list<Token>>
     */
    private static function entries(array $value): array
    {
        $entries = [[]];
        $depth = 0;
        foreach ($value as $token) {
            if ($depth === 0 && $token->type === ',') {
                $entries[] = [];

                continue;
            }
            if ($token->type === 'function' || $token->type === '(') {
                $depth++;
            } elseif ($token->type === ')') {
                $depth--;
            }
            $entries[array_key_last($entries)][] = $token;
        }

        return $entries;
    }

    /**
     * A quoted name, or identifiers joined by single spaces. Only the first family counts.
     *
     * @param  list<Token>  $value
     */
    private static function family(array $value): ?string
    {
        $name = [];
        foreach ($value as $token) {
            if ($token->type === 'ws') {
                continue;
            }
            if ($token->type === 'string' && $name === []) {
                return trim($token->value) === '' ? null : $token->value;
            }
            if ($token->type === ',') {
                break;
            }
            if ($token->type !== 'ident') {
                return null;
            }
            $name[] = $token->value;
        }

        return $name === [] ? null : implode(' ', $name);
    }

    /**
     * A keyword or a single number. A range keeps its lower bound, with a warning.
     *
     * @param  list<Token>  $value
     */
    private function weight(array $value): int
    {
        $parts = Values::components($value);
        $first = $parts[0][0] ?? null;
        if ($first?->isIdent('normal') === true) {
            return 400;
        }
        if ($first?->isIdent('bold') === true) {
            return 700;
        }
        if ($first?->type === 'number' && $first->number >= 1 && $first->number <= 1000) {
            if (count($parts) > 1) {
                $this->warnings->add('A font-weight range in @font-face is reduced to its lower bound');
            }

            return (int) round($first->number);
        }
        $this->warnings->add('Ignored an invalid font-weight in @font-face');

        return 400;
    }

    /** @param list<Token> $value */
    private function style(array $value): bool
    {
        $keyword = Values::keyword(Values::components($value)[0] ?? []);
        if ($keyword === 'normal' || $keyword === null) {
            return false;
        }
        if ($keyword === 'italic' || $keyword === 'oblique') {
            return true;
        }
        $this->warnings->add('Ignored an invalid font-style in @font-face');

        return false;
    }
}
