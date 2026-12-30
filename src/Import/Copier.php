<?php

declare(strict_types=1);

namespace Papyrus\Import;

use Papyrus\Budget;
use Papyrus\PapyrusException;
use Papyrus\Pdf\Engine\ContentStream;
use Papyrus\Pdf\Engine\Writer;

/**
 * Copies what a page draws with from an imported file into the new one. Only what a page
 * needs to be drawn gets in: actions, scripts, annotations, attached files, references to
 * other files and the page tree are replaced by null, wherever they are found.
 *
 * @internal
 */
final class Copier
{
    private const array BANNED_TYPES = ['Catalog', 'Pages', 'Page', 'Annot', 'Action', 'Filespec', 'EmbeddedFile', 'Sig', 'Outlines', 'XRef', 'ObjStm'];

    private const array ACTIONS = [
        'JavaScript', 'Launch', 'SubmitForm', 'ImportData', 'ResetForm', 'URI', 'GoTo', 'GoToR', 'GoToE', 'GoToDp', 'Named',
        'Sound', 'Movie', 'Rendition', 'Hide', 'SetOCGState', 'Thread', 'Trans', 'GoTo3DView', 'RichMediaExecute',
    ];

    /**
     * Entries of any dictionary that hold private data, name other files or point back into
     * the old document
     */
    private const array PRIVATE_KEYS = ['Metadata', 'PieceInfo', 'LastModified', 'SpiderInfo', 'OPI', 'Ref', 'AF', 'AA', 'StructParent', 'StructParents', 'Alternates'];

    /** Entries of a stream that are about how it was packed, or about things left behind */
    private const array DROPPED = ['FFilter', 'FDecodeParms', 'PS', 'Subtype2', 'DL', 'Length', 'OC', 'Resources'];

    /** Dictionaries whose keys are names the file chose, such as glyphs and inks */
    private const array BY_NAME = ['CharProcs', 'Colorants'];

    /** @var array<int, int> number in the source => id in the new file */
    private array $ids = [];

    /** @var list<int> numbers whose body is still to be written */
    private array $queue = [];

    private int $objects = 0;

    public function __construct(private readonly Source $source, private readonly Writer $writer)
    {
    }

    /** The PDF text of a value. What it refers to is written by flush(). */
    public function value(mixed $value, int $depth = 0): string
    {
        if ($depth > 64) {
            throw new PapyrusException('The imported PDF is nested too deeply.');
        }
        if ($value instanceof PdfRef) {
            return $this->reference($value->number);
        }
        if ($value instanceof PdfName) {
            return self::name($value->value);
        }
        if ($value instanceof PdfString) {
            Budget::need(4 * strlen($value->bytes));

            return '<'.bin2hex($value->bytes).'>';
        }
        if ($value instanceof PdfDict) {
            return $this->banned($value) ? 'null' : $this->dictionary($value->items, $depth);
        }
        if (is_array($value)) {
            $items = [];
            foreach ($value as $item) {
                $items[] = $this->value($item, $depth + 1);
            }

            return '['.implode(' ', $items).']';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            return self::number($value);
        }

        return 'null';
    }

    /** @param array<array-key, mixed> $items */
    public function dictionary(array $items, int $depth = 0): string
    {
        $out = '<<';
        foreach (array_diff_key($items, array_flip(self::PRIVATE_KEYS)) as $key => $item) {
            $key = (string) $key;
            if ($key === 'Resources') {
                // Only a Type 3 font, besides streams, draws with resources of its own.
                if (isset($items['CharProcs'])) {
                    $out .= ' /Resources '.$this->resources($this->source->use->prune($item, $this->glyphNames(new PdfDict($items))));
                }

                continue;
            }
            $named = in_array($key, self::BY_NAME, true) ? $this->source->reader->resolve($item) : null;
            $out .= ' '.self::name($key).' '.($named instanceof PdfDict
                ? $this->named($named->items, $depth + 1)
                : $this->value($item, $depth + 1));
        }

        return $out.' >>';
    }

    /**
     * A resource dictionary, as ResourceUse narrowed it.
     *
     * @param  array<string, array<array-key, mixed>>  $categories
     */
    public function resources(array $categories): string
    {
        $out = '<<';
        foreach ($categories as $category => $entries) {
            $out .= ' '.self::name($category).' '.$this->named($entries, 1);
        }

        return $out.' >>';
    }

    /** @param array<array-key, mixed> $items */
    private function named(array $items, int $depth): string
    {
        $out = '<<';
        foreach ($items as $key => $item) {
            $out .= ' '.self::name((string) $key).' '.$this->value($item, $depth + 1);
        }

        return $out.' >>';
    }

    /** @return array<array-key, true>|null */
    private function glyphNames(PdfDict $font): ?array
    {
        $names = [];
        foreach ($this->source->use->glyphs($font) as $glyph) {
            $more = $this->source->use->namesIn($glyph);
            if ($more === null) {
                return null;
            }
            $names += $more;
        }

        return $names;
    }

    public static function name(string $name): string
    {
        return '/'.preg_replace_callback(
            '/[^\x21-\x7E]|[#()<>\[\]{}\/%]/',
            static fn (array $m): string => sprintf('#%02x', ord($m[0])),
            $name,
        );
    }

    public static function number(float $value): string
    {
        $text = rtrim(rtrim(sprintf('%.6F', ContentStream::within($value)), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }

    private function reference(int $number): string
    {
        if (! isset($this->ids[$number])) {
            if ($this->source->reader->isTreeObject($number)) {
                return 'null';
            }
            if (++$this->objects > $this->source->reader->meter->limits->maxImportObjects) {
                throw new PapyrusException('The imported PDF has too many objects (Limits::$maxImportObjects).');
            }
            $this->ids[$number] = $this->writer->reserveObject();
            $this->queue[] = $number;
        }

        return $this->ids[$number].' 0 R';
    }

    /** Writes everything referred to so far, and what that refers to. */
    public function flush(): void
    {
        for ($i = 0; $i < count($this->queue); $i++) {
            Budget::check();
            $number = $this->queue[$i];
            $value = $this->source->reader->object($number);
            $body = $value instanceof PdfStream ? $this->stream($value) : $this->value($value);
            Budget::need(2 * strlen($body));
            $this->writer->setObject($this->ids[$number], $body);
        }
        $this->queue = [];
    }

    private function banned(PdfDict $dict): bool
    {
        $type = $this->source->reader->resolve($dict->get('Type'));
        $action = $this->source->reader->resolve($dict->get('S'));
        $banned = ($type instanceof PdfName && in_array($type->value, self::BANNED_TYPES, true))
            || ($action instanceof PdfName && in_array($action->value, self::ACTIONS, true))
            || ($dict->has('JS') && $dict->has('S'))
            || ($dict->has('EF') && ($dict->has('F') || $dict->has('UF')));
        if ($banned) {
            $this->source->warnings->add($this->source->name.': actions, annotations or attached files among the page resources were not copied');
        }

        return $banned;
    }

    /** A stream as it is, still packed, once its filters and unpacked size have been checked. */
    private function stream(PdfStream $stream): string
    {
        $reader = $this->source->reader;
        $dict = $stream->dict;
        $subtype = $reader->resolve($dict->get('Subtype'));
        if ($dict->has('F') || PdfReader::isName($subtype, 'PS') || $this->banned($dict)) {
            $this->source->warnings->add($this->source->name.': PostScript or content kept in another file was not copied');

            return 'null';
        }
        if (PdfReader::isName($reader->resolve($dict->get('Type')), 'Metadata')) {
            return 'null';
        }
        $this->check($stream);
        $items = array_diff_key($dict->items, array_flip(self::DROPPED));
        // A form or a tiling pattern: its resources are narrowed to what it draws with.
        $resources = $dict->has('Resources')
            ? ' /Resources '.$this->resources($this->source->use->prune($dict->get('Resources'), $this->source->use->namesIn($stream)))
            : '';
        $raw = $stream->raw();
        Budget::need(2 * strlen($raw));
        $items['Length'] = strlen($raw);

        return substr($this->dictionary($items), 0, -3).$resources.' >>'."\nstream\n".$raw."\nendstream";
    }

    private function pixels(int $width, int $height): void
    {
        if ($width < 1 || $height < 1 || $height > intdiv($this->source->reader->meter->limits->maxImagePixels, $width)) {
            throw new PapyrusException('An image of the imported PDF has too many pixels (Limits::$maxImagePixels).');
        }
    }

    /** Refuses a stream that would unpack to more than the limits, so that no bomb is passed on. */
    private function check(PdfStream $stream): void
    {
        $reader = $this->source->reader;
        [$filters, $parameters] = $reader->filtersOf($stream->dict);
        $known = [...Filters::DECODABLE, ...Filters::IMAGE];
        if (array_diff($filters, $known) !== []) {
            throw new PapyrusException('The imported PDF uses a stream filter that is not supported.');
        }
        $image = PdfReader::isName($reader->resolve($stream->dict->get('Subtype')), 'Image');
        if ($image) {
            $width = $reader->resolve($stream->dict->get('Width'));
            $height = $reader->resolve($stream->dict->get('Height'));
            if (! is_int($width) || ! is_int($height)) {
                throw new PapyrusException('The imported PDF has an image without a size.');
            }
            $this->pixels($width, $height);
            foreach ($filters as $i => $filter) {
                if (in_array($filter, ['DCTDecode', 'DCT', 'JPXDecode'], true)) {
                    Budget::need($stream->length);
                    $data = $i === 0 ? $stream->raw() : $reader->filters->decode($stream->raw(), array_slice($filters, 0, $i), array_slice($parameters, 0, $i));
                    $size = ImageHeader::size($data, $filter)
                        ?? throw new PapyrusException('The imported PDF has a JPEG or JPEG 2000 image whose size cannot be read.');
                    $this->pixels($size[0], $size[1]);

                    break;
                }
            }
        }
        if ($filters !== [] && ! in_array($filters[0], Filters::IMAGE, true)) {
            Budget::need($stream->length);
            // A predictor never makes data longer and is slow in PHP, so it is left out here.
            $parameters = array_map(
                static fn (?PdfDict $p): ?PdfDict => $p === null ? null : new PdfDict(array_diff_key($p->items, ['Predictor' => true])),
                $parameters,
            );
            $reader->filters->decode($stream->raw(), $filters, $parameters, keep: false);
        }
    }
}
