<?php

declare(strict_types=1);

namespace Papyrus\Import;

use Papyrus\Budget;
use Papyrus\PapyrusException;

/**
 * The links that can be carried over: to web and mail addresses, and to places in the same
 * file. Every other annotation is left out, and reported.
 *
 * @internal
 */
final class PageLinks
{
    private const int MAX_ANNOTATIONS = 10_000;

    private const int MAX_URI = 4096;

    /** @var array<string, mixed>|null named destinations */
    private ?array $names = null;

    public function __construct(private readonly Source $source)
    {
    }

    /** @return list<PageLink> */
    public function of(ImportedPage $page): array
    {
        return $this->source->guard(function () use ($page): array {
            $reader = $this->source->reader;
            $annotations = $reader->resolve($page->dict->get('Annots'));
            if (! is_array($annotations)) {
                return [];
            }
            if (count($annotations) > self::MAX_ANNOTATIONS) {
                throw new PapyrusException('The imported PDF has a page with too many annotations.');
            }
            $links = [];
            foreach ($annotations as $entry) {
                Budget::check();
                $annotation = $reader->resolve($entry);
                if (! $annotation instanceof PdfDict) {
                    continue;
                }
                $subtype = $reader->resolve($annotation->get('Subtype'));
                if (! PdfReader::isName($subtype, 'Link')) {
                    $this->warn(PdfReader::isName($subtype, 'Widget') ? 'form fields' : 'annotations other than links');

                    continue;
                }
                $link = $this->link($page, $annotation);
                if ($link === null) {
                    $this->warn('links other than to web addresses, mail and places in the same file');
                } else {
                    $links[] = $link;
                }
            }

            return $links;
        });
    }

    public function warn(string $what): void
    {
        $this->source->warnings->add($this->source->name.': '.$what.' were not copied');
    }

    private function link(ImportedPage $page, PdfDict $annotation): ?PageLink
    {
        $reader = $this->source->reader;
        $rect = ImportedPage::rectangle($reader, $annotation->get('Rect'));
        if ($rect === null) {
            return null;
        }
        [$ax, $ay] = $page->point($rect[0], $rect[1]);
        [$bx, $by] = $page->point($rect[2], $rect[3]);
        $placed = [min($ax, $bx), min($ay, $by), abs($bx - $ax), abs($by - $ay)];

        $destination = $annotation->get('Dest');
        $action = $reader->resolve($annotation->get('A'));
        if ($action instanceof PdfDict) {
            $type = $reader->resolve($action->get('S'));
            if (PdfReader::isName($type, 'URI')) {
                $uri = $reader->resolve($action->get('URI'));

                return $uri instanceof PdfString && ($uri = self::uri($uri->bytes)) !== null
                    ? new PageLink($placed, $uri, null)
                    : null;
            }
            $destination = PdfReader::isName($type, 'GoTo') ? $action->get('D') : null;
        }
        $target = $this->target($destination);

        return $target === null ? null : new PageLink($placed, null, $target);
    }

    /** The same schemes as for links in HTML. */
    private static function uri(string $uri): ?string
    {
        if (strlen($uri) > self::MAX_URI || preg_match('/^(https?|mailto|tel):[^\x00-\x1F\x7F]*$/iD', $uri) !== 1) {
            return null;
        }

        return (string) preg_replace_callback('/[^\x21-\x7E]+/', static fn (array $m): string => rawurlencode($m[0]), $uri);
    }

    /** @return array{int, float, float}|null */
    private function target(mixed $destination): ?array
    {
        $reader = $this->source->reader;
        $destination = $reader->resolve($destination);
        if ($destination instanceof PdfName || $destination instanceof PdfString) {
            $key = $destination instanceof PdfName ? $destination->value : $destination->bytes;
            $destination = $reader->resolve($this->names()[$key] ?? null);
        }
        if ($destination instanceof PdfDict) {
            $destination = $reader->resolve($destination->get('D'));
        }
        if (! is_array($destination) || ! ($destination[0] ?? null) instanceof PdfRef) {
            return null;
        }
        $number = $reader->pageNumberOf($destination[0]->number);
        if ($number === null) {
            return null;
        }
        $page = $reader->page($number);
        $type = $reader->resolve($destination[1] ?? null);
        $at = static function (int $i) use ($reader, $destination): ?float {
            $value = $reader->resolve($destination[$i] ?? null);

            return (is_int($value) || is_float($value)) && abs($value) <= 1e7 ? (float) $value : null;
        };
        [$x, $y] = match (true) {
            PdfReader::isName($type, 'XYZ') => [$at(2), $at(3)],
            PdfReader::isName($type, 'FitH'), PdfReader::isName($type, 'FitBH') => [null, $at(2)],
            default => [null, null],
        };
        [$x, $y] = $page->point($x ?? $page->box[0], $y ?? $page->box[3]);

        return [$number, max(0.0, min($page->width, $x)), max(0.0, min($page->height, $y))];
    }

    /** @return array<string, mixed> from the /Dests dictionary and the name tree */
    private function names(): array
    {
        if ($this->names !== null) {
            return $this->names;
        }
        $reader = $this->source->reader;
        $this->names = [];
        $old = $reader->resolve($reader->catalog->get('Dests'));
        if ($old instanceof PdfDict) {
            $this->names = $old->items;
        }
        $names = $reader->resolve($reader->catalog->get('Names'));
        $stack = [$names instanceof PdfDict ? $names->get('Dests') : null];
        $seen = [];
        $nodes = 0;
        while ($stack !== []) {
            Budget::check();
            $node = array_pop($stack);
            if ($node instanceof PdfRef) {
                if (isset($seen[$node->number])) {
                    continue;
                }
                $seen[$node->number] = true;
            }
            $node = $reader->resolve($node);
            if (! $node instanceof PdfDict) {
                continue;
            }
            $pairs = $reader->resolve($node->get('Names'));
            $kids = $reader->resolve($node->get('Kids'));
            $nodes += 1 + (is_array($kids) ? count($kids) : 0) + (is_array($pairs) ? count($pairs) : 0);
            if ($nodes > $reader->meter->limits->maxImportObjects) {
                throw new PapyrusException('The imported PDF has too many named destinations.');
            }
            if (is_array($pairs)) {
                for ($i = 0; $i + 1 < count($pairs); $i += 2) {
                    $key = $reader->resolve($pairs[$i] ?? null);
                    if ($key instanceof PdfString) {
                        $this->names[$key->bytes] = $pairs[$i + 1] ?? null;
                    }
                }
            }
            if (is_array($kids)) {
                array_push($stack, ...array_values($kids));
            }
        }

        return $this->names;
    }
}
