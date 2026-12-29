<?php

declare(strict_types=1);

namespace Papyrus\Import;

use Papyrus\Budget;
use Papyrus\PapyrusException;
use Papyrus\Pdf\Engine\FormXObject;
use Papyrus\Pdf\Engine\Page;
use Papyrus\Pdf\Engine\Writer;

/**
 * The content of an imported page as a form XObject that covers [0, 0, width, height].
 *
 * @internal
 */
final class PageForm implements FormXObject
{
    private const array RESOURCES = ['Font', 'XObject', 'ExtGState', 'ColorSpace', 'Pattern', 'Shading', 'Properties', 'ProcSet'];

    public function __construct(private readonly Source $source, public readonly ImportedPage $page)
    {
    }

    public function canvas(): ?Page
    {
        return null;
    }

    public function register(Writer $writer, string $resources): int
    {
        return $this->source->guard(function () use ($writer): int {
            $reader = $this->source->reader;
            $copier = $this->source->copier($writer);
            [$content, $filter] = $this->content($copier);
            $own = $reader->resolve($this->page->resources);
            $kept = $own instanceof PdfDict ? array_intersect_key($own->items, array_flip(self::RESOURCES)) : [];
            $group = $reader->resolve($this->page->dict->get('Group'));
            $body = '<< /Type /XObject /Subtype /Form /BBox ['.implode(' ', array_map(Copier::number(...), $this->page->box)).']'
                .' /Matrix ['.implode(' ', array_map(Copier::number(...), $this->page->matrix)).']'
                .' /Resources '.$copier->dictionary($kept)
                .($group instanceof PdfDict ? ' /Group '.$copier->value($group) : '')
                .$filter.' /Length '.strlen($content)." >>\nstream\n".$content."\nendstream";
            Budget::need(2 * strlen($body));
            $id = $writer->addObject($body);
            $copier->flush();

            return $id;
        });
    }

    /**
     * The content and the filter entries for it. A single stream is copied as it is; several
     * are unpacked and joined.
     *
     * @return array{string, string}
     */
    private function content(Copier $copier): array
    {
        $reader = $this->source->reader;
        $contents = $reader->resolve($this->page->dict->get('Contents'));
        $contents = is_array($contents) ? $contents : [$contents];
        $streams = [];
        foreach ($contents as $entry) {
            $stream = $reader->resolve($entry);
            if ($stream instanceof PdfStream) {
                $streams[] = $stream;
            } elseif ($stream !== null) {
                throw new PapyrusException('The imported PDF has a page whose content is not a stream.');
            }
            if (count($streams) > 10_000) {
                throw new PapyrusException('The imported PDF has a page with too many content streams.');
            }
        }
        if (count($streams) === 1) {
            [$filters, $parameters] = $reader->filtersOf($streams[0]->dict);
            if (! $streams[0]->dict->has('F') && array_diff($filters, Filters::DECODABLE) === []) {
                $copier->check($streams[0]);
                $filter = $filters === [] ? '' : ' /Filter ['.implode(' ', array_map(Copier::name(...), $filters)).']';
                if (array_filter($parameters) !== []) {
                    $filter .= ' /DecodeParms ['.implode(' ', array_map(
                        static fn (?PdfDict $p): string => $p === null ? 'null' : $copier->value($p),
                        $parameters,
                    )).']';
                }

                return [$streams[0]->raw(), $filter];
            }
        }
        $joined = '';
        foreach ($streams as $stream) {
            $data = $reader->streamData($stream);
            if (strlen($joined) + strlen($data) > $reader->meter->limits->maxImportStreamBytes) {
                throw new PapyrusException('A page of the imported PDF is too large when unpacked (Limits::$maxImportStreamBytes).');
            }
            Budget::need(2 * strlen($data));
            $joined .= $data."\n";
        }

        return [(string) gzcompress($joined, 6), ' /Filter /FlateDecode'];
    }
}
