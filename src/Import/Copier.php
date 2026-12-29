<?php

declare(strict_types=1);

namespace Papyrus\Import;

use Papyrus\Budget;
use Papyrus\PapyrusException;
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

    /** Entries of a stream that name other files, hold private data or point back into the old document */
    private const array DROPPED = ['FFilter', 'FDecodeParms', 'Ref', 'OPI', 'Metadata', 'PieceInfo', 'StructParent', 'StructParents', 'AF', 'AA', 'PS', 'Subtype2', 'DL', 'Length'];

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
        foreach ($items as $key => $item) {
            $out .= ' '.self::name((string) $key).' '.$this->value($item, $depth + 1);
        }

        return $out.' >>';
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
        $text = rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');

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
        $raw = $stream->raw();
        $items['Length'] = strlen($raw);

        return $this->dictionary($items)."\nstream\n".$raw."\nendstream";
    }

    /** Refuses a stream that would unpack to more than the limits, so that no bomb is passed on. */
    public function check(PdfStream $stream): void
    {
        $reader = $this->source->reader;
        [$filters, $parameters] = $reader->filtersOf($stream->dict);
        $known = [...Filters::DECODABLE, ...Filters::IMAGE];
        if (array_diff($filters, $known) !== []) {
            throw new PapyrusException('The imported PDF uses a stream filter that is not supported.');
        }
        if (PdfReader::isName($reader->resolve($stream->dict->get('Subtype')), 'Image')) {
            $width = $reader->resolve($stream->dict->get('Width'));
            $height = $reader->resolve($stream->dict->get('Height'));
            if (! is_int($width) || ! is_int($height) || $width < 1 || $height < 1
                || $height > intdiv($reader->meter->limits->maxImagePixels, $width)) {
                throw new PapyrusException('An image of the imported PDF has too many pixels (Limits::$maxImagePixels).');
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
