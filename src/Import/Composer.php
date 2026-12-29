<?php

declare(strict_types=1);

namespace Papyrus\Import;

use Papyrus\Asset\AssetLoader;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\PapyrusException;
use Papyrus\Paint\DrawImage;
use Papyrus\Paint\DrawText;
use Papyrus\Pdf\PhpPdfBackend;
use Papyrus\Pdf\Stamped;
use Papyrus\PdfSource;
use Papyrus\Style\Color;
use Papyrus\Text\Bidi\Bidi;
use Papyrus\Text\FontRegistry;

/**
 * Puts imported pages, letterheads and watermarks into the file being made.
 *
 * @internal
 */
final class Composer
{
    /** The size text watermarks are drawn at before they are scaled */
    private const float TEXT_SIZE = 100.0;

    private readonly Meter $meter;

    /** @var array<string, Source> by the hash of the file, so that a file given twice is stored once */
    private array $sources = [];

    /** @var \WeakMap<PdfSource, Source> */
    private \WeakMap $read;

    private int $copies = 0;

    public function __construct(
        public readonly PhpPdfBackend $backend,
        public readonly Warnings $warnings,
        private readonly Limits $limits,
    ) {
        $this->meter = new Meter($limits);
        $this->read = new \WeakMap();
    }

    private function source(PdfSource $pdf): Source
    {
        if (isset($this->read[$pdf])) {
            return $this->read[$pdf];
        }
        $bytes = $pdf->read($this->limits->maxImportBytes);
        $hash = hash('sha256', $bytes);
        if (! isset($this->sources[$hash])) {
            $this->meter->file(strlen($bytes));
            $this->sources[$hash] = new Source($pdf->name, $bytes, $this->meter, $this->warnings);
        }

        return $this->read[$pdf] = $this->sources[$hash];
    }

    /** Adds pages of an existing PDF. */
    public function addPages(PdfSource $pdf, ?PageRanges $pages): void
    {
        $source = $this->source($pdf);
        $copy = ++$this->copies;
        $source->guard(function () use ($source, $pages, $copy): void {
            $this->reportDropped($source);
            $count = $source->reader->pageCount();
            $links = new PageLinks($source);
            foreach ($pages?->of($count, $this->limits->maxPages) ?? range(1, $count) as $number) {
                $form = $source->form($number);
                if ($form->page->dict->has('AA')) {
                    $links->warn('scripts and actions of pages');
                }
                $this->backend->addImportedPage($form, $number, $copy, $links->of($form->page));
            }
        });
    }

    /** What a document holds beside its pages is not carried over. */
    private function reportDropped(Source $source): void
    {
        $reader = $source->reader;
        $catalog = $reader->catalog;
        $names = $reader->resolve($catalog->get('Names'));
        $names = $names instanceof PdfDict ? $names : new PdfDict([]);
        $outlines = $reader->resolve($catalog->get('Outlines'));
        $dropped = array_keys(array_filter([
            'form fields' => $catalog->has('AcroForm'),
            'scripts and actions' => $catalog->has('OpenAction') || $catalog->has('AA') || $names->has('JavaScript'),
            'attached files' => $catalog->has('AF') || $names->has('EmbeddedFiles'),
            'bookmarks' => $outlines instanceof PdfDict && $outlines->has('First'),
            'accessibility tags' => $catalog->has('StructTreeRoot'),
            'layers (what is visible becomes ordinary content)' => $catalog->has('OCProperties'),
        ]));
        if ($dropped !== []) {
            $this->warnings->add($source->name.': not copied: '.implode(', ', $dropped));
        }
    }

    public function letterhead(PdfSource $pdf, int $page): PageForm
    {
        $source = $this->source($pdf);

        return $source->guard(function () use ($source, $page): PageForm {
            $this->reportDropped($source);
            $form = $source->form($page);
            $annotations = $source->reader->resolve($form->page->dict->get('Annots'));
            if (is_array($annotations) && $annotations !== []) {
                $this->warnings->add($source->name.': links and other annotations of the letterhead were not copied');
            }

            return $form;
        });
    }

    public function watermark(WatermarkSpec $spec, FontRegistry $fonts): Stamped
    {
        if ($spec->text !== null) {
            [$width, $height, $commands] = $this->text($spec->text, $spec, $fonts);
            $scale = $spec->size === null ? null : $spec->size / self::TEXT_SIZE;
        } else {
            $path = (string) $spec->image;
            $name = basename($path);
            $image = (new AssetLoader(dirname($path), $this->limits, $this->warnings))->image(rawurlencode($name));
            if ($image === null) {
                throw new PapyrusException("The watermark image \"$name\" cannot be used: it must be a readable PNG or JPEG file.");
            }
            [$width, $height] = [(float) $image->width, (float) $image->height];
            $commands = [new DrawImage(0.0, 0.0, $width, $height, $image)];
            $scale = $spec->size === null ? null : $spec->size / $width;
        }

        return new Stamped($this->backend->canvasForm($width, $height, $commands), $scale, $spec->angle, $spec->opacity, $spec->behind, $spec->pages);
    }

    /** @return array{float, float, list<DrawText>} a box and one line of text in it */
    private function text(string $text, WatermarkSpec $spec, FontRegistry $fonts): array
    {
        $runs = [];
        foreach (Bidi::visual(mb_scrub($text, 'UTF-8')) as [$part, $rtl]) {
            $inOrder = $fonts->runs($part, [$spec->family], $spec->weight, false);
            foreach ($rtl ? array_reverse($inOrder) : $inOrder as $run) {
                $runs[] = [...$run, 'rtl' => $rtl];
            }
        }
        $ascent = 0.0;
        $descent = 0.0;
        foreach ($runs as $run) {
            $ascent = max($ascent, abs($run['font']->ascent(self::TEXT_SIZE)));
            $descent = max($descent, abs($run['font']->descent(self::TEXT_SIZE)));
        }
        // Room for marks and slanted letters that reach past the metrics.
        $pad = self::TEXT_SIZE / 5;
        $x = $pad;
        $commands = [];
        foreach ($runs as $run) {
            $commands[] = new DrawText($x, $pad + $ascent, $run['text'], $run['font'], self::TEXT_SIZE, $spec->color ?? new Color(0.5, 0.5, 0.5), rtl: $run['rtl']);
            $x += $run['font']->width($run['text'], self::TEXT_SIZE);
        }

        return [$x + $pad, $ascent + $descent + 2 * $pad, $commands];
    }
}
