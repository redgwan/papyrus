<?php

declare(strict_types=1);

namespace Papyrus\Import;

use Papyrus\Budget;
use Papyrus\PapyrusException;

/**
 * Narrows resources to what content draws with. Files often give all their pages one
 * resource dictionary; copying it whole would carry pictures and fonts of pages that were
 * not asked for into the new file.
 *
 * Every name in the content counts, without reading its operators: a resource can only be
 * used by naming it, so this never leaves out too much. It also refuses content on a layer
 * that is switched off, which would otherwise become visible.
 *
 * @internal
 */
final class ResourceUse
{
    private const array CATEGORIES = ['Font', 'XObject', 'ExtGState', 'ColorSpace', 'Pattern', 'Shading', 'Properties'];

    /** Colour spaces that are used without being named */
    private const array IMPLICIT = ['DefaultGray', 'DefaultRGB', 'DefaultCMYK'];

    private const string DELIMITERS = "\x00\t\n\f\r ()<>[]{}/%";

    private const int MAX_NAMES = 65_536;

    /** @var \WeakMap<PdfStream, array<array-key, true>|false> */
    private \WeakMap $read;

    /** @var array<int, true>|null numbers of the layers that are switched off */
    private ?array $off = null;

    public function __construct(private readonly Source $source)
    {
        $this->read = new \WeakMap();
    }

    /**
     * Adds the names found in unpacked content.
     *
     * @param  array<array-key, true>  $names
     */
    public static function collect(string $data, array &$names): void
    {
        for ($at = strpos($data, '/'), $found = 1; $at !== false; $at = strpos($data, '/', $at + 1 + $length), $found++) {
            if (($found & 4095) === 0) {
                Budget::check();
            }
            $length = strcspn($data, self::DELIMITERS, $at + 1);
            if ($length > 1024) {
                continue;
            }
            $name = substr($data, $at + 1, $length);
            if (str_contains($name, '#')) {
                $name = (string) preg_replace_callback('/#([0-9A-Fa-f]{2})/', static fn (array $m): string => chr((int) hexdec($m[1])), $name);
            }
            $names[$name] = true;
            if (count($names) > self::MAX_NAMES) {
                throw new PapyrusException('The imported PDF has content that names too many things.');
            }
        }
    }

    /**
     * The names in a content stream; null if it cannot be unpacked.
     *
     * @return array<array-key, true>|null
     */
    public function namesIn(PdfStream $stream): ?array
    {
        if (! isset($this->read[$stream])) {
            $reader = $this->source->reader;
            [$filters] = $reader->filtersOf($stream->dict);
            $names = [];
            $readable = ! $stream->dict->has('F') && array_diff($filters, Filters::DECODABLE) === [];
            if ($readable) {
                self::collect($reader->streamData($stream), $names);
            }
            $this->read[$stream] = $readable ? $names : false;
        }
        $names = $this->read[$stream];

        return $names === false ? null : $names;
    }

    /**
     * The entries of a resource dictionary that content with these names uses, by category.
     *
     * @param  array<array-key, true>|null  $names  null keeps everything, with a warning
     * @return array<string, array<array-key, mixed>>
     */
    public function prune(mixed $resources, ?array $names): array
    {
        $reader = $this->source->reader;
        $own = $reader->resolve($resources);
        if (! $own instanceof PdfDict) {
            return [];
        }
        $categories = [];
        foreach (self::CATEGORIES as $category) {
            $entries = $reader->resolve($own->get($category));
            if ($entries instanceof PdfDict) {
                $categories[$category] = $entries->items;
            }
        }
        $names = $names === null ? null : $this->follow($categories, $names);
        if ($names === null) {
            $this->source->warnings->add($this->source->name.': some content cannot be read, so resources it may not use were copied too');
            foreach ($categories as $category => $entries) {
                foreach (array_keys($entries) as $name) {
                    $this->children($category, $entries[$name]);
                }
            }

            return $categories;
        }
        $kept = [];
        foreach ($categories as $category => $entries) {
            foreach ($category === 'ColorSpace' ? [...array_keys($names), ...self::IMPLICIT] : array_keys($names) as $name) {
                if (isset($entries[$name])) {
                    $kept[$category][$name] = $entries[$name];
                }
            }
        }

        return $kept;
    }

    /**
     * Adds the names used by content that has no resources of its own and so draws with these.
     *
     * @param  array<string, array<array-key, mixed>>  $categories
     * @param  array<array-key, true>  $names
     * @return array<array-key, true>|null
     */
    private function follow(array $categories, array $names): ?array
    {
        $queue = array_keys($names);
        // Many glyphs or forms may share one stream; it is read once.
        /** @var \SplObjectStorage<PdfStream, true> $seen */
        $seen = new \SplObjectStorage;
        for ($i = 0; $i < count($queue); $i++) {
            Budget::check();
            foreach ($categories as $category => $entries) {
                if (! isset($entries[$queue[$i]])) {
                    continue;
                }
                foreach ($this->children($category, $entries[$queue[$i]]) as $child) {
                    Budget::check();
                    if (isset($seen[$child])) {
                        continue;
                    }
                    $seen[$child] = true;
                    $more = $this->namesIn($child);
                    if ($more === null) {
                        return null;
                    }
                    foreach (array_keys(array_diff_key($more, $names)) as $name) {
                        $names[$name] = true;
                        $queue[] = $name;
                    }
                }
            }
        }

        return $names;
    }

    /**
     * Looks at one used resource.
     *
     * @return list<PdfStream> content it has that draws with the resources around it
     */
    private function children(string $category, mixed $entry): array
    {
        $reader = $this->source->reader;
        $value = $reader->resolve($entry);
        if ($category === 'Properties') {
            $this->shown($entry);
        } elseif (($category === 'XObject' || $category === 'Pattern') && $value instanceof PdfStream) {
            if ($value->dict->has('OC')) {
                $this->shown($value->dict->get('OC'));
            }
            $form = $category === 'Pattern' || PdfReader::isName($reader->resolve($value->dict->get('Subtype')), 'Form');

            return $form && ! $value->dict->has('Resources') ? [$value] : [];
        } elseif ($category === 'ExtGState' && $value instanceof PdfDict) {
            $mask = $reader->resolve($value->get('SMask'));
            $group = $mask instanceof PdfDict ? $reader->resolve($mask->get('G')) : null;

            return $group instanceof PdfStream && ! $group->dict->has('Resources') ? [$group] : [];
        } elseif ($category === 'Font' && $value instanceof PdfDict && ! $value->has('Resources')) {
            return $this->glyphs($value);
        }

        return [];
    }

    /**
     * The glyph procedures of a Type 3 font.
     *
     * @return list<PdfStream>
     */
    public function glyphs(PdfDict $font): array
    {
        $reader = $this->source->reader;
        $procedures = $reader->resolve($font->get('CharProcs'));
        $streams = [];
        foreach ($procedures instanceof PdfDict ? $procedures->items : [] as $procedure) {
            $stream = $reader->resolve($procedure);
            if ($stream instanceof PdfStream) {
                $streams[] = $stream;
            }
        }

        return $streams;
    }

    /** Refuses a layer, or a set of layers, that is not shown as the file is opened. */
    private function shown(mixed $entry): void
    {
        $reader = $this->source->reader;
        $value = $reader->resolve($entry);
        if (! $value instanceof PdfDict) {
            return;
        }
        $type = $reader->resolve($value->get('Type'));
        $visible = true;
        if (PdfReader::isName($type, 'OCG')) {
            $visible = $this->on($entry);
        } elseif (PdfReader::isName($type, 'OCMD')) {
            $groups = $reader->resolve($value->get('OCGs'));
            $groups = is_array($groups) ? $groups : [$value->get('OCGs')];
            $on = count(array_filter($groups, $this->on(...)));
            $policy = $reader->resolve($value->get('P'));
            $visible = ! $value->has('VE') && match ($policy instanceof PdfName ? $policy->value : 'AnyOn') {
                'AllOn' => $on === count($groups),
                'AllOff' => $on === 0,
                'AnyOff' => $on < count($groups),
                default => $on > 0,
            };
        }
        if (! $visible) {
            throw new PapyrusException('The imported PDF has a page with content on a layer that is switched off. Flatten or remove the layer first.');
        }
    }

    private function on(mixed $group): bool
    {
        return ! $group instanceof PdfRef || ! isset($this->off()[$group->number]);
    }

    /** @return array<int, true> */
    private function off(): array
    {
        if ($this->off !== null) {
            return $this->off;
        }
        $reader = $this->source->reader;
        $properties = $reader->resolve($reader->catalog->get('OCProperties'));
        $config = $properties instanceof PdfDict ? $reader->resolve($properties->get('D')) : null;
        if (! $properties instanceof PdfDict || ! $config instanceof PdfDict) {
            return $this->off = [];
        }
        $numbers = function (mixed $list) use ($reader): array {
            $list = $reader->resolve($list);
            $numbers = [];
            foreach (is_array($list) ? $list : [] as $group) {
                if ($group instanceof PdfRef) {
                    $numbers[$group->number] = true;
                }
            }

            return $numbers;
        };
        $off = PdfReader::isName($reader->resolve($config->get('BaseState')), 'OFF')
            ? array_diff_key($numbers($properties->get('OCGs')), $numbers($config->get('ON')))
            : [];

        return $this->off = $off + $numbers($config->get('OFF'));
    }
}
