<?php

declare(strict_types=1);

namespace Papyrus\Import;

use Papyrus\Budget;
use Papyrus\PapyrusException;

/**
 * The objects and pages of one PDF file: cross-reference tables and streams, hybrid files,
 * object streams (ISO 32000-1, 7.5) and the page tree (7.7.3). The structure follows
 * XrefReader, ReaderDocument and PageTree of php-pdf 1.30.2 (MIT, see THIRD_PARTY_NOTICES.md).
 *
 * Nothing is repaired: a file whose cross-reference is wrong is refused.
 *
 * @internal
 */
final class PdfReader
{
    private const int MAX_SECTIONS = 256;

    private const int MAX_TREE_DEPTH = 64;

    /** A stream may need its /Length, and that an object stream; real files go no further. */
    private const int MAX_RESOLVE_DEPTH = 16;

    public readonly Filters $filters;

    public readonly PdfDict $catalog;

    /** Where "%PDF-" is; offsets count from there */
    private readonly int $base;

    /** @var array<int, int> object number => offset */
    private array $offsets = [];

    /** @var array<int, array{int, int}> object number => [object stream, index] */
    private array $compressed = [];

    /** @var array<int, true> numbers that a newer section has spoken for */
    private array $claimed = [];

    private int $entries = 0;

    /** @var array<int, mixed> */
    private array $cache = [];

    /** @var array<int, true> */
    private array $resolving = [];

    /** @var array<int, array{string, list<array{int, int}>, int}> data, [number, offset] pairs, first */
    private array $objectStreams = [];

    private int $scanned = 0;

    /** @var list<array{number: int|null, dict: PdfDict, inherited: array<string, mixed>}>|null */
    private ?array $pages = null;

    /** @var array<int, int>|null object number => position in the pages */
    private ?array $pageNumbers = null;

    /** @var array<int, true> objects of the page tree, which are never copied */
    private array $treeObjects = [];

    public function __construct(private readonly string $data, public readonly Meter $meter)
    {
        $this->filters = new Filters($meter);
        $base = strpos(substr($data, 0, 1024), '%PDF-');
        if ($base === false) {
            throw new PapyrusException('The imported file is not a PDF.');
        }
        $this->base = $base;
        $trailer = $this->crossReference();
        // Anything looked up while the cross-reference was incomplete is looked up again.
        $this->cache = [];
        if ($trailer->has('Encrypt')) {
            throw new PapyrusException('The imported PDF is encrypted, which is not supported. Save a copy without protection first.');
        }
        $catalog = $this->resolve($trailer->get('Root'));
        if (! $catalog instanceof PdfDict) {
            throw self::damaged('it has no document catalog');
        }
        $this->catalog = $catalog;
    }

    private static function damaged(string $why): PapyrusException
    {
        return new PapyrusException("The imported PDF is damaged: $why.");
    }

    /** @return PdfDict the newest trailer, with /Encrypt if any trailer has one */
    private function crossReference(): PdfDict
    {
        $at = strrpos($this->data, 'startxref');
        if ($at === false) {
            throw self::damaged('it does not end with a cross-reference (is it cut off?)');
        }
        $pending = [(new Parser($this->data, $at + 9, $this->meter))->integer()];
        $seen = [];
        $trailer = null;
        $encrypt = null;
        do {
            $offset = array_shift($pending);
            if (isset($seen[$offset])) {
                continue;
            }
            $seen[$offset] = true;
            if (count($seen) > self::MAX_SECTIONS) {
                throw self::damaged('its chain of cross-reference sections is too long');
            }
            $parser = new Parser($this->data, $this->base + $offset, $this->meter);
            $parser->skip();
            $start = $parser->position();
            if (substr($this->data, $start, 4) === 'xref') {
                [$used, $free, $dict] = $this->table($parser);
                // In a hybrid file the table calls the compressed objects free.
                $hybrid = $dict->get('XRefStm');
                if (is_int($hybrid) && ! isset($seen[$hybrid])) {
                    $seen[$hybrid] = true;
                    [$more, $compressed, $stream] = $this->xrefStream($hybrid);
                    $encrypt ??= $stream->get('Encrypt');
                    $this->claim($used, []);
                    $this->claim($more, $compressed);
                } else {
                    $this->claim($used, []);
                }
                $this->claimed += $free;
            } else {
                [$used, $compressed, $dict, $free] = $this->xrefStream($offset);
                $this->claim($used, $compressed);
                $this->claimed += $free;
            }
            $trailer ??= $dict;
            $encrypt ??= $dict->get('Encrypt');
            $previous = $dict->get('Prev');
            if (is_int($previous)) {
                $pending[] = $previous;
            }
        } while ($pending !== []);

        return $encrypt === null ? $trailer : new PdfDict(['Encrypt' => $encrypt] + $trailer->items);
    }

    /**
     * @param  array<int, int>  $used
     * @param  array<int, array{int, int}>  $compressed
     */
    private function claim(array $used, array $compressed): void
    {
        foreach ($used as $number => $offset) {
            if (! isset($this->claimed[$number])) {
                $this->claimed[$number] = true;
                $this->offsets[$number] = $offset;
            }
        }
        foreach ($compressed as $number => $place) {
            if (! isset($this->claimed[$number])) {
                $this->claimed[$number] = true;
                $this->compressed[$number] = $place;
            }
        }
    }

    private function entry(int $number): void
    {
        // Sections of an updated file repeat numbers, so there is room beyond the objects.
        if (++$this->entries > 2 * $this->meter->limits->maxImportObjects || $number > 8 * $this->meter->limits->maxImportObjects) {
            throw new PapyrusException('The imported PDF has too many objects (Limits::$maxImportObjects).');
        }
        if (($this->entries & 1023) === 0) {
            Budget::check();
        }
    }

    /** @return array{array<int, int>, array<int, true>, PdfDict} */
    private function table(Parser $parser): array
    {
        $parser->word();
        $used = [];
        $free = [];
        while (true) {
            $word = $parser->word();
            if ($word === 'trailer') {
                break;
            }
            if (! ctype_digit($word) || strlen($word) > 10) {
                throw self::damaged('its cross-reference table cannot be read');
            }
            $first = (int) $word;
            $count = $parser->integer();
            for ($i = 0; $i < $count; $i++) {
                $this->entry($first + $i);
                $offset = $parser->integer();
                $parser->integer();
                $type = $parser->word();
                if ($type === 'n' && $offset > 0) {
                    $used[$first + $i] = $offset;
                } elseif ($type === 'f' || $type === 'n') {
                    $free[$first + $i] = true;
                } else {
                    throw self::damaged('its cross-reference table cannot be read');
                }
            }
        }
        $trailer = $parser->value();

        return $trailer instanceof PdfDict ? [$used, $free, $trailer] : throw self::damaged('its trailer cannot be read');
    }

    /** @return array{array<int, int>, array<int, array{int, int}>, PdfDict, array<int, true>} */
    private function xrefStream(int $offset): array
    {
        $stream = $this->parseAt($this->base + $offset, null);
        if (! $stream instanceof PdfStream || ! self::isName($stream->dict->get('Type'), 'XRef')) {
            throw self::damaged('the cross-reference is not where the file says (is it cut off?)');
        }
        $dict = $stream->dict;
        $widths = $dict->get('W');
        $size = $dict->get('Size');
        $index = $dict->get('Index') ?? [0, $size];
        if (! is_array($widths) || count($widths) !== 3 || ! is_array($index) || ! is_int($size)
            || array_any($widths, static fn (mixed $w): bool => ! is_int($w) || $w < 0 || $w > 7)
            || array_any($index, static fn (mixed $n): bool => ! is_int($n) || $n < 0) || array_sum($widths) < 1) {
            throw self::damaged('its cross-reference stream is wrong');
        }
        [$w0, $w1, $w2] = array_values($widths);
        $record = $w0 + $w1 + $w2;
        $data = $this->streamData($stream);
        $index = array_values($index);
        $used = [];
        $compressed = [];
        $free = [];
        $at = 0;
        $length = strlen($data);
        for ($k = 0; $k + 1 < count($index); $k += 2) {
            for ($number = $index[$k], $end = $number + $index[$k + 1]; $number < $end && $at + $record <= $length; $number++, $at += $record) {
                $this->entry($number);
                $type = $w0 === 0 ? 1 : self::integerAt($data, $at, $w0);
                $second = self::integerAt($data, $at + $w0, $w1);
                if ($type === 1 && $second > 0) {
                    $used[$number] = $second;
                } elseif ($type === 2) {
                    $compressed[$number] = [$second, self::integerAt($data, $at + $w0 + $w1, $w2)];
                } else {
                    $free[$number] = true;
                }
            }
        }

        return [$used, $compressed, $dict, $free];
    }

    private static function integerAt(string $data, int $at, int $width): int
    {
        $value = 0;
        for ($i = 0; $i < $width; $i++) {
            $value = ($value << 8) | ord($data[$at + $i]);
        }

        return $value;
    }

    /** The object with this number, or null if the file has none. */
    public function object(int $number): mixed
    {
        if (array_key_exists($number, $this->cache)) {
            return $this->cache[$number];
        }
        if (isset($this->resolving[$number])) {
            throw self::damaged('an object needs itself to be read');
        }
        if (count($this->resolving) >= self::MAX_RESOLVE_DEPTH) {
            throw self::damaged('its objects need too many others to be read');
        }
        Budget::check();
        $this->resolving[$number] = true;
        try {
            $value = match (true) {
                isset($this->offsets[$number]) => $this->parseAt($this->base + $this->offsets[$number], $number),
                isset($this->compressed[$number]) => $this->fromObjectStream($number, ...$this->compressed[$number]),
                default => null,
            };
        } finally {
            unset($this->resolving[$number]);
        }

        return $this->cache[$number] = $value;
    }

    /** Follows references until a value. */
    public function resolve(mixed $value): mixed
    {
        $steps = 0;
        while ($value instanceof PdfRef) {
            if (++$steps > 32) {
                throw self::damaged('its references go round in circles');
            }
            $value = $this->object($value->number);
        }

        return $value;
    }

    private function parseAt(int $offset, ?int $number): mixed
    {
        $parser = new Parser($this->data, $offset, $this->meter);
        $found = $parser->word();
        $generation = $parser->word();
        if (! ctype_digit($found) || ! ctype_digit($generation) || $parser->word() !== 'obj' || ($number !== null && (int) $found !== $number)) {
            throw self::damaged('an object is not where the cross-reference says (is it cut off?)');
        }
        $value = $parser->value();
        if (! $value instanceof PdfDict) {
            return $value;
        }
        $parser->skip();
        $at = $parser->position();
        if (substr($this->data, $at, 6) !== 'stream') {
            return $value;
        }
        $at += 6;
        $at += ($this->data[$at] ?? '') === "\r" ? 1 : 0;
        $at += ($this->data[$at] ?? '') === "\n" ? 1 : 0;

        return new PdfStream($value, $this->data, $at, $this->streamLength($value, $at));
    }

    /** /Length where it is right, or else the distance to "endstream". */
    private function streamLength(PdfDict $dict, int $start): int
    {
        $length = $this->resolve($dict->get('Length'));
        if (is_int($length) && $length >= 0 && $length <= strlen($this->data) - $start
            && preg_match('/\G[\x00\t\n\f\r ]{0,16}+endstream/', $this->data, $unused, 0, $start + $length) === 1) {
            return $length;
        }
        $end = strpos($this->data, 'endstream', $start);
        if ($end === false) {
            throw self::damaged('a stream has no end (is it cut off?)');
        }
        $this->scanned += $end - $start;
        if ($this->scanned > 2 * strlen($this->data)) {
            throw self::damaged('too many streams have a wrong length');
        }
        if ($end > $start && $this->data[$end - 1] === "\n") {
            $end--;
        }
        if ($end > $start && $this->data[$end - 1] === "\r") {
            $end--;
        }

        return $end - $start;
    }

    private function fromObjectStream(int $number, int $container, int $index): mixed
    {
        if (! isset($this->objectStreams[$container])) {
            // An object stream cannot itself be compressed, so this cannot go round.
            $stream = isset($this->offsets[$container]) ? $this->object($container) : null;
            $count = $stream instanceof PdfStream ? $this->resolve($stream->dict->get('N')) : null;
            $first = $stream instanceof PdfStream ? $this->resolve($stream->dict->get('First')) : null;
            if (! $stream instanceof PdfStream || ! is_int($count) || ! is_int($first) || $count < 0
                || $count > $this->meter->limits->maxImportObjects || $first < 0) {
                throw self::damaged('an object stream is wrong');
            }
            $data = $this->streamData($stream);
            // Kept unpacked while the file is in use.
            Budget::need(strlen($data));
            $parser = new Parser($data, 0, $this->meter);
            $pairs = [];
            for ($i = 0; $i < $count; $i++) {
                $pairs[] = [$parser->integer(), $parser->integer()];
                $this->meter->value();
            }
            $this->objectStreams[$container] = [$data, $pairs, $first];
        }
        [$data, $pairs, $first] = $this->objectStreams[$container];
        if (($pairs[$index][0] ?? null) !== $number) {
            throw self::damaged('an object is not in the object stream that should hold it');
        }

        return (new Parser($data, $first + $pairs[$index][1], $this->meter))->value();
    }

    /**
     * The filters of a stream, with their parameters as direct values.
     *
     * @return array{list<string>, list<PdfDict|null>}
     */
    public function filtersOf(PdfDict $dict): array
    {
        $filter = $this->resolve($dict->get('Filter'));
        $filter = $filter === null ? [] : (is_array($filter) ? array_values($filter) : [$filter]);
        if (count($filter) > Filters::MAX_CHAIN) {
            throw new PapyrusException('The imported PDF has a stream with too many filters.');
        }
        $parameters = $this->resolve($dict->get('DecodeParms'));
        $parameters = is_array($parameters) ? array_values($parameters) : [$parameters];
        $names = [];
        $values = [];
        foreach ($filter as $i => $name) {
            $name = $this->resolve($name);
            if (! $name instanceof PdfName) {
                throw self::damaged('a stream names no filter');
            }
            $names[] = $name->value;
            $parameter = $this->resolve($parameters[$i] ?? null);
            $values[] = $parameter instanceof PdfDict
                ? new PdfDict(array_map($this->resolve(...), $parameter->items))
                : null;
        }

        return [$names, $values];
    }

    public function streamData(PdfStream $stream): string
    {
        if ($stream->dict->has('F')) {
            throw new PapyrusException('The imported PDF keeps page data in another file, which is never read.');
        }
        [$filters, $parameters] = $this->filtersOf($stream->dict);
        if (array_intersect($filters, Filters::IMAGE) !== []) {
            throw self::damaged('a stream that should hold data holds an image');
        }
        if ($filters === []) {
            if ($stream->length > $this->meter->limits->maxImportStreamBytes) {
                throw new PapyrusException('A stream of the imported PDF is too large (Limits::$maxImportStreamBytes).');
            }
            $this->meter->decoded($stream->length);
        }
        Budget::need($stream->length);

        return $this->filters->decode($stream->raw(), $filters, $parameters);
    }

    public static function isName(mixed $value, string $name): bool
    {
        return $value instanceof PdfName && $value->value === $name;
    }

    public function pageCount(): int
    {
        return count($this->tree());
    }

    /** @param int $number from 1 */
    public function page(int $number): ImportedPage
    {
        $leaf = $this->tree()[$number - 1] ?? throw new PapyrusException("The imported PDF has no page $number.");

        return ImportedPage::of($this, $leaf['number'], $leaf['dict'], $leaf['inherited']);
    }

    /** The number, from 1, of the page that is this object. */
    public function pageNumberOf(int $object): ?int
    {
        if ($this->pageNumbers === null) {
            $this->pageNumbers = [];
            foreach ($this->tree() as $position => $leaf) {
                if ($leaf['number'] !== null) {
                    $this->pageNumbers[$leaf['number']] = $position;
                }
            }
        }
        $index = $this->pageNumbers[$object] ?? null;

        return $index === null ? null : $index + 1;
    }

    /** Whether the object is part of the page tree, pages included. */
    public function isTreeObject(int $number): bool
    {
        $this->tree();

        return isset($this->treeObjects[$number]);
    }

    /** @return list<array{number: int|null, dict: PdfDict, inherited: array<string, mixed>}> */
    private function tree(): array
    {
        if ($this->pages !== null) {
            return $this->pages;
        }
        $pages = [];
        $nodes = 0;
        // A stack, the next node last.
        $stack = [[$this->catalog->get('Pages'), [], 0]];
        while ($stack !== []) {
            Budget::check();
            [$node, $inherited, $depth] = array_pop($stack);
            $number = $node instanceof PdfRef ? $node->number : null;
            if ($number !== null) {
                if (isset($this->treeObjects[$number])) {
                    throw self::damaged('its page tree has a loop');
                }
                $this->treeObjects[$number] = true;
            }
            $dict = $this->resolve($node);
            if (! $dict instanceof PdfDict) {
                throw self::damaged('a page is missing');
            }
            if ($depth > self::MAX_TREE_DEPTH || ++$nodes > 2 * $this->meter->limits->maxImportObjects) {
                throw self::damaged('its page tree is too large');
            }
            foreach (['Resources', 'MediaBox', 'CropBox', 'Rotate'] as $key) {
                if ($dict->has($key)) {
                    $inherited[$key] = $dict->get($key);
                }
            }
            $kids = $this->resolve($dict->get('Kids'));
            if (is_array($kids)) {
                if ($nodes + count($stack) + count($kids) > 2 * $this->meter->limits->maxImportObjects) {
                    throw self::damaged('its page tree is too large');
                }
                foreach (array_reverse($kids) as $kid) {
                    $stack[] = [$kid, $inherited, $depth + 1];
                }
            } else {
                if (count($pages) >= $this->meter->limits->maxPages) {
                    throw new PapyrusException('The imported PDF has more pages than Limits::$maxPages.');
                }
                $pages[] = ['number' => $number, 'dict' => $dict, 'inherited' => $inherited];
            }
        }

        return $this->pages = $pages === [] ? throw self::damaged('it has no pages') : $pages;
    }
}
