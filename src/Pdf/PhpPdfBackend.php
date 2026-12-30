<?php

declare(strict_types=1);

namespace Papyrus\Pdf;

use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Import\PageForm;
use Papyrus\Import\PageLink;
use Papyrus\Paint\GradientFill;
use Papyrus\Paint\Bookmark;
use Papyrus\Paint\Command;
use Papyrus\Paint\DrawBarcode;
use Papyrus\Paint\Destination;
use Papyrus\Paint\DrawGlyphs;
use Papyrus\Paint\DrawImage;
use Papyrus\Paint\Drawing;
use Papyrus\Paint\Matrix;
use Papyrus\Paint\DrawText;
use Papyrus\Paint\FillPolygon;
use Papyrus\Paint\FillRect;
use Papyrus\Paint\Image;
use Papyrus\Paint\Link;
use Papyrus\Paint\Page;
use Papyrus\Paint\StrokeLine;
use Papyrus\Paint\TileImage;
use Papyrus\PapyrusException;
use Papyrus\Pdf\Engine\Document;
use Papyrus\Pdf\Engine\Image\PdfImage;
use Papyrus\Pdf\Engine\PdfAConfig;
use Papyrus\Pdf\Engine\Page as PdfPage;
use Papyrus\Pdf\Engine\PdfFont;
use Papyrus\Pdf\Engine\Style\PaperSize;
use Papyrus\Style\Color;
use Papyrus\Svg\PathData;
use Papyrus\Text\Clusters;

/** Writes pages through php-pdf. One instance makes one document. */
final class PhpPdfBackend implements PdfBackend
{
    private const PT_PER_PX = 0.75;

    /** Scripts that php-pdf shapes or reorders, so their glyphs cannot be placed one by one. */
    private const COMPLEX_SCRIPT = '/[\x{0590}-\x{0DFF}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFF}]/u';

    private readonly Document $document;

    /** @var \WeakMap<PhpPdfFont, PdfFont> */
    private \WeakMap $fonts;

    /** @var \WeakMap<Image, PdfImage|false> */
    private \WeakMap $images;

    /** @var list<array{page: PdfPage, x: float, y: float, width: float, height: float, name: string, section: int}> */
    private array $internalLinks = [];

    private bool $finished = false;

    /** @var \WeakMap<Drawing, DrawingForm> */
    private \WeakMap $drawings;

    /** @var array<int, array{PdfPage, float}> The first page of each section and its height in points */
    private array $tops = [];

    /** The longest string that PDF/A allows (ISO 19005-2 §6.1.13) */
    private const PDFA_STRING = 32767;

    /** Each rendered document is a section: its anchors are its own. */
    private int $section = 1;

    private int $sectionPages = 0;

    /** @var array{PageForm, PageForm}|null for the first page of the section and for the others */
    private ?array $letterhead = null;

    /** @var list<Stamped> */
    private array $sectionStamps = [];

    /** @var list<Stamped> on every page of the file */
    private array $stamps = [];

    /** @var array<int, array<int, PdfPage>> imported pages by copy and source page number */
    private array $imported = [];

    /** @var list<array{PdfPage, PageLink, int}> page, link and copy */
    private array $importedLinks = [];

    private bool $warnedSize = false;

    /** @var \WeakMap<GradientFill, array{Engine\PdfShading, Engine\PdfExtGState|null}|null> */
    private \WeakMap $gradients;

    public function __construct(
        private readonly Warnings $warnings,
        private readonly int $maxPages = PHP_INT_MAX,
        private readonly Archive $archive = new Archive(),
    )
    {
        $this->document = Document::new();
        $this->gradients = new \WeakMap();
        $this->fonts = new \WeakMap();
        $this->images = new \WeakMap();
        $this->drawings = new \WeakMap();
    }

    public function addPage(Page $page): void
    {
        $height = $page->height * self::PT_PER_PX;
        $width = $page->width * self::PT_PER_PX;
        if ($this->archive->level !== null && min($width, $height) < 3) {
            throw new PapyrusException('PDF/A needs pages of at least 3pt in each direction.');
        }
        $pdf = $this->newPage($width, $height);

        $this->tops[$this->section] ??= [$pdf, $height];
        if ($this->letterhead !== null) {
            $this->placeLetterhead($pdf, $this->letterhead[$this->sectionPages === 0 ? 0 : 1], $width, $height);
        }
        $this->sectionPages++;
        $this->stamp($pdf, $width, $height, behind: true, local: true);

        $effects = new EffectDrawer($pdf, $height, $this->gradients);
        foreach ($page->commands as $command) {
            Budget::check();
            if (! $effects->draw($command)) {
                $this->draw($pdf, $effects->place($command), $height);
            }
        }
        $this->stamp($pdf, $width, $height, behind: false, local: true);
    }

    /** Whether the file claims PDF/A. */
    public function isArchival(): bool
    {
        return $this->archive->level !== null;
    }

    /** The number of pages so far. */
    public function pageCount(): int
    {
        return $this->document->pageCount();
    }

    /**
     * Starts the pages of the next rendered document.
     *
     * @param  array{PageForm, PageForm}|null  $letterhead
     * @param  list<Stamped>  $stamps  counted from its first page
     */
    public function section(?array $letterhead, array $stamps): void
    {
        if ($this->sectionPages > 0) {
            $this->section++;
        }
        $this->sectionPages = 0;
        $this->letterhead = $letterhead;
        $this->sectionStamps = $stamps;
    }

    /** @param list<Stamped> $stamps for every page of the file, imported ones included */
    public function stampAll(array $stamps): void
    {
        $this->stamps = $stamps;
    }

    /**
     * A page taken from an existing PDF.
     *
     * @param  int  $copy  Links lead to pages added with the same number
     * @param  list<PageLink>  $links
     */
    public function addImportedPage(PageForm $form, int $number, int $copy, array $links): void
    {
        [$width, $height] = [$form->page->width, $form->page->height];
        $pdf = $this->newPage($width, $height);
        $this->imported[$copy][$number] ??= $pdf;
        $this->stamp($pdf, $width, $height, behind: true, local: false);
        $pdf->placeForm($form, [1.0, 0.0, 0.0, 1.0, 0.0, 0.0], behind: true);
        $this->stamp($pdf, $width, $height, behind: false, local: false);
        foreach ($links as $link) {
            $this->importedLinks[] = [$pdf, $link, $copy];
        }
    }

    /**
     * A drawing of the given size in CSS pixels, to stamp on pages.
     *
     * @param  list<Command>  $commands
     */
    public function canvasForm(float $width, float $height, array $commands): CanvasForm
    {
        $canvas = new PdfPage(PaperSize::A4, customDimensionsPt: [$width * self::PT_PER_PX, $height * self::PT_PER_PX]);
        foreach ($commands as $command) {
            Budget::check();
            if ($command instanceof DrawImage && ($this->images[$command->image] ??= $this->decode($command->image)) === false) {
                throw new PapyrusException('The watermark image could not be embedded.');
            }
            $this->draw($canvas, $command, $height * self::PT_PER_PX);
        }

        return new CanvasForm($canvas, $width * self::PT_PER_PX, $height * self::PT_PER_PX);
    }

    private function newPage(float $width, float $height): PdfPage
    {
        if ($this->document->pageCount() >= $this->maxPages) {
            throw new PapyrusException('The document has more pages than Limits::$maxPages.');
        }

        return $this->document->addPage(customDimensionsPt: [$width, $height]);
    }

    /** Scaled to fit and centred when its size differs from the page's. */
    private function placeLetterhead(PdfPage $pdf, PageForm $form, float $width, float $height): void
    {
        $scale = min($width / $form->page->width, $height / $form->page->height);
        $x = ($width - $scale * $form->page->width) / 2;
        $y = ($height - $scale * $form->page->height) / 2;
        // A point of difference is rounding, not another paper size.
        if (!$this->warnedSize && (abs($scale - 1) > 0.005 || $x > 1.5 || $y > 1.5)) {
            $this->warnedSize = true;
            $this->warnings->add('The letterhead has another size than the page, so it was scaled to fit and centred');
        }
        $pdf->placeForm($form, [$scale, 0.0, 0.0, $scale, $x, $y], behind: true);
    }

    /** @param bool $local Whether the page belongs to the section */
    private function stamp(PdfPage $pdf, float $width, float $height, bool $behind, bool $local): void
    {
        $total = $this->document->pageCount();
        $sets = [[$this->stamps, $total]];
        if ($local) {
            array_unshift($sets, [$this->sectionStamps, $this->sectionPages]);
        }
        foreach ($sets as [$stamps, $number]) {
            foreach ($stamps as $stamp) {
                if ($stamp->behind === $behind && ($stamp->pages === null || $stamp->pages->has($number))) {
                    $pdf->placeForm($stamp->form, $stamp->matrix($width, $height), $stamp->opacity, $behind);
                }
            }
        }
    }

    public function finish(Metadata $metadata): string
    {
        if ($this->finished) {
            throw new \LogicException('The document is already finished.');
        }
        $this->finished = true;

        $destinations = $this->document->namedDestinations();
        foreach ($this->internalLinks as $link) {
            $anchor = $link['name'];
            $name = self::anchor($anchor, $link['section']);
            $top = $this->tops[$link['section']] ?? null;
            if ($top !== null && ! isset($destinations[$name]) && in_array(strtolower($anchor), ['', 'top'], true)) {
                // "#" and "#top" lead to the start of the document, as in HTML.
                $name = self::anchor('#top', $link['section']);
                if (! isset($destinations[$name])) {
                    $this->document->registerDestination($name, $top[0], 0.0, $top[1]);
                    $destinations = $this->document->namedDestinations();
                }
            }
            if (isset($destinations[$name])) {
                $link['page']->addInternalLink($link['x'], $link['y'], $link['width'], $link['height'], $name);
            } else {
                $this->warnings->add('Link to a missing anchor: #'.$anchor);
            }
        }
        $this->linkImportedPages();

        $level = $this->archive->level;
        $clean = static function (?string $value) use ($level): ?string {
            if ($value === null) {
                return null;
            }
            $value = mb_scrub($value, 'UTF-8');
            if ($level === null) {
                return $value;
            }
            // The XMP copy must say the same as /Info, and XML cannot hold these.
            $value = trim((string) preg_replace('/[\p{Cc}\x{FFFE}\x{FFFF}]+/u', ' ', $value));
            if (strlen($value) > self::PDFA_STRING >> 2) {
                throw new PapyrusException('A title, author, subject or keyword list is too long for PDF/A.');
            }

            return $value === '' ? null : $value;
        };
        $this->document->metadata(
            title: $clean($metadata->title),
            author: $clean($metadata->author),
            subject: $clean($metadata->subject),
            keywords: $clean($metadata->keywords),
            producer: 'Papyrus',
            creationDate: $created = $metadata->created ?? new \DateTimeImmutable(),
        );
        if ($metadata->language !== null && $metadata->language !== '') {
            $this->document->setLang($metadata->language);
        }
        foreach ($this->archive->attachments as $file) {
            $this->document->attachFile(
                $file->name,
                $file->contents,
                $file->mimeType,
                $file->description,
                $file->relationship->value,
                $file->modified ?? $created,
            );
        }
        if ($level !== null) {
            foreach (array_keys($destinations) as $name) {
                if (strlen((string) $name) > self::PDFA_STRING) {
                    throw new PapyrusException('An element id is too long for PDF/A.');
                }
            }
            $utc = $created->setTimezone(new \DateTimeZone('UTC'));
            $this->document->metadata(custom: ['ModDate' => 'D:'.$utc->format('YmdHis').'+00\'00\'']);
            $this->document->enablePdfA(new PdfAConfig(
                iccProfilePath: dirname(__DIR__, 2).'/resources/icc/sRGB.icc',
                lang: $clean($metadata->language) ?? '',
                part: $level->part(),
                conformance: $level->conformance(),
                xmpExtra: $this->archive->xmp,
            ));
        }

        return PhpPdfFont::guarded(fn (): string => $this->document->toBytes());
    }

    /** Anchor names of the first section stay as written. */
    private static function anchor(string $name, int $section): string
    {
        return $section === 1 ? $name : "\x01$section:$name";
    }

    private function linkImportedPages(): void
    {
        foreach ($this->importedLinks as $n => [$page, $link, $copy]) {
            Budget::check();
            [$x, $y, $width, $height] = $link->rect;
            if ($link->uri !== null) {
                $page->addExternalLink($x, $y, $width, $height, $link->uri);
            } elseif ($link->target !== null && isset($this->imported[$copy][$link->target[0]])) {
                $name = "\x01link$n";
                $this->document->registerDestination($name, $this->imported[$copy][$link->target[0]], $link->target[1], $link->target[2]);
                $page->addInternalLink($x, $y, $width, $height, $name);
            } else {
                $this->warnings->add('A link of an imported PDF leads to a page that was not taken and was not copied');
            }
        }
    }

    /** @param float $pageHeight In points */
    private function draw(PdfPage $pdf, Command $command, float $pageHeight): void
    {
        $x = static fn (float $px): float => $px * self::PT_PER_PX;
        $y = static fn (float $px): float => $pageHeight - $px * self::PT_PER_PX;

        switch (true) {
            case $command instanceof DrawText:
                $this->drawText($pdf, $command, $x($command->x), $y($command->y));
                break;

            case $command instanceof DrawGlyphs:
                $this->drawGlyphs($pdf, $command, $x($command->x), $y($command->y));
                break;

            case $command instanceof FillRect:
                $c = $command->color;
                $this->withAlpha($pdf, $c, static fn () => $pdf->fillRect(
                    $x($command->x),
                    $y($command->y + $command->height),
                    $x($command->width),
                    $x($command->height),
                    $c->red,
                    $c->green,
                    $c->blue,
                ));
                break;

            case $command instanceof DrawBarcode:
                $path = '';
                foreach ($command->symbol->runs() as [$column, $row, $width, $height]) {
                    $path .= "$column $row $width $height re\n";
                }
                $c = $command->color;
                // The path is in modules, from the top left of the grid downwards.
                $this->withAlpha($pdf, $c, static fn () => $pdf->fillPath(
                    $x($command->moduleWidth),
                    -$x($command->moduleHeight),
                    $x($command->x),
                    $y($command->y),
                    $path,
                    $c->red,
                    $c->green,
                    $c->blue,
                ));
                break;

            case $command instanceof FillPolygon:
                $c = $command->color;
                $points = array_map(static fn (array $p): array => [$x($p[0]), $y($p[1])], $command->points);
                $this->withAlpha($pdf, $c, static fn () => $pdf->fillPolygon($points, $c->red, $c->green, $c->blue));
                break;

            case $command instanceof StrokeLine:
                // PDF draws a zero width as the thinnest line the device can.
                if ($command->width <= 0) {
                    break;
                }
                $c = $command->color;
                $dash = array_sum($command->dash) > 0 ? array_map($x, $command->dash) : [];
                $this->withAlpha($pdf, $c, static fn () => $pdf->strokeDashedLine(
                    $x($command->x1),
                    $y($command->y1),
                    $x($command->x2),
                    $y($command->y2),
                    $x($command->width),
                    $c->red,
                    $c->green,
                    $c->blue,
                    $dash,
                    lineCap: $command->roundCaps ? 1 : 0,
                ));
                break;

            case $command instanceof DrawImage:
                if ($command->image->drawing !== null) {
                    $this->place($pdf, $command->image->drawing, $command->x, $command->y, $command->width, $command->height, $pageHeight);
                    break;
                }
                $image = $this->images[$command->image] ??= $this->decode($command->image);
                if ($image !== false) {
                    $pdf->drawImage(
                        $image,
                        $x($command->x),
                        $y($command->y + $command->height),
                        $x($command->width),
                        $x($command->height),
                    );
                }
                break;

            case $command instanceof TileImage:
                $drawing = $command->image->drawing;
                $image = $drawing === null ? $this->images[$command->image] ??= $this->decode($command->image) : false;
                if ($drawing !== null) {
                    $pdf->withClipRect(
                        $x($command->clipX),
                        $y($command->clipY + $command->clipHeight),
                        $x($command->clipWidth),
                        $x($command->clipHeight),
                        function () use ($pdf, $drawing, $command, $pageHeight): void {
                            for ($row = 0; $row < $command->rows; $row++) {
                                for ($column = 0; $column < $command->columns; $column++) {
                                    Budget::check();
                                    $this->place(
                                        $pdf,
                                        $drawing,
                                        $command->x + $column * $command->width,
                                        $command->y + $row * $command->height,
                                        $command->width,
                                        $command->height,
                                        $pageHeight,
                                    );
                                }
                            }
                        },
                    );
                }
                if ($image !== false) {
                    $pdf->withClipRect(
                        $x($command->clipX),
                        $y($command->clipY + $command->clipHeight),
                        $x($command->clipWidth),
                        $x($command->clipHeight),
                        static function () use ($pdf, $image, $command, $x, $y): void {
                            for ($row = 0; $row < $command->rows; $row++) {
                                $bottom = $y($command->y + ($row + 1) * $command->height);
                                for ($column = 0; $column < $command->columns; $column++) {
                                    $pdf->drawImage(
                                        $image,
                                        $x($command->x + $column * $command->width),
                                        $bottom,
                                        $x($command->width),
                                        $x($command->height),
                                    );
                                }
                            }
                        },
                    );
                }
                break;

            case $command instanceof Link:
                $this->link($pdf, $command, $x($command->x), $y($command->y + $command->height));
                break;

            case $command instanceof Destination:
                // The first element with a name wins, as with duplicate HTML ids.
                $name = self::anchor($command->name, $this->section);
                if (!isset($this->document->namedDestinations()[$name])) {
                    $this->document->registerDestination($name, $pdf, $x($command->x), $y($command->y));
                }
                break;

            case $command instanceof Bookmark:
                $this->document->registerOutlineEntry(
                    max(1, $command->level),
                    mb_scrub($command->title, 'UTF-8'),
                    $pdf,
                    $x($command->x),
                    $y($command->y),
                );
                break;

            default:
                throw new \LogicException('Unknown paint command: '.$command::class);
        }
    }

    /**
     * Shows a drawing in a box given in CSS pixels, stored once however often it is shown.
     *
     * @param float $pageHeight In points
     */
    private function place(PdfPage $pdf, Drawing $drawing, float $x, float $y, float $width, float $height, float $pageHeight): void
    {
        if ($width <= 0 || $height <= 0) {
            return;
        }
        $form = $this->drawings[$drawing] ??= $this->form($drawing);
        $map = $drawing->viewBox === null
            ? new Matrix(e: $x, f: $y)
            : Drawing::fit($drawing->viewBox, $x, $y, $width, $height, $drawing->align, $drawing->slice);
        $number = static fn (float $value): string => PathData::number($value, 8);
        $name = $pdf->useForm($form);
        // From the drawing's units, y downwards, to points, y upwards. The form starts with what is in
        // force here, and was written for the initial state.
        $pdf->rawContentStream()->raw('q '.implode(' ', array_map($number, [
            $x * self::PT_PER_PX, $pageHeight - ($y + $height) * self::PT_PER_PX, $width * self::PT_PER_PX, $height * self::PT_PER_PX,
        ]))." re W n\n0 g 0 G 0 Tc 1 w 0 J 0 j 10 M [] 0 d\n".implode(' ', array_map($number, [
            $map->a * self::PT_PER_PX, -$map->b * self::PT_PER_PX, $map->c * self::PT_PER_PX, -$map->d * self::PT_PER_PX,
            $map->e * self::PT_PER_PX, $pageHeight - $map->f * self::PT_PER_PX,
        ]))." cm\n/$name Do\nQ\n");
    }

    private function form(Drawing $drawing): DrawingForm
    {
        $canvas = new PdfPage(PaperSize::A4, customDimensionsPt: [1.0, 1.0]);
        $drawer = new DrawingDrawer($canvas, $this->gradients);
        foreach ($drawing->commands as $command) {
            Budget::check();
            if (! $drawer->draw($command)) {
                $this->draw($canvas, $command, 0.0);
            }
        }

        return new DrawingForm($canvas);
    }

    private function drawGlyphs(PdfPage $pdf, DrawGlyphs $command, float $x, float $baseline): void
    {
        $font = $command->font;
        if (!$font instanceof PhpPdfFont) {
            throw new \LogicException('This backend cannot draw '.$font::class);
        }
        $size = $command->size * self::PT_PER_PX;
        if ($command->run->glyphs === [] || $size <= 0) {
            return;
        }
        foreach ($command->run->glyphs as $glyph) {
            if ($glyph->gid < 0 || $glyph->gid >= $font->glyphCount()) {
                throw new \LogicException("The font has no glyph {$glyph->gid}.");
            }
        }
        $pdfFont = $this->fonts[$font] ??= $this->createFont($font);
        $color = $command->color;
        if ($this->archive->level !== null) {
            foreach ($command->run->glyphs as $glyph) {
                if ($glyph->gid === 0) {
                    throw $this->missingGlyph($command->run->text);
                }
            }
        }
        PhpPdfFont::guarded(fn () => $this->withAlpha($pdf, $color, static fn () => $pdf->showGlyphs(
            $command->run,
            $x,
            $baseline,
            $pdfFont,
            $size,
            $color->red,
            $color->green,
            $color->blue,
            $command->letterSpacing * self::PT_PER_PX,
        )));
    }

    private function drawText(PdfPage $pdf, DrawText $command, float $x, float $baseline): void
    {
        $font = $command->font;
        if (!$font instanceof PhpPdfFont) {
            throw new \LogicException('This backend cannot draw '.$font::class);
        }
        $size = $command->size * self::PT_PER_PX;
        if ($command->text === '' || $size <= 0) {
            return;
        }
        $chunks = Clusters::chunks($command->text);
        // The first chunk of right-to-left text is the rightmost.
        foreach ($command->rtl ? array_reverse(iterator_to_array($chunks, false)) : $chunks as $chunk) {
            Budget::check();
            $this->drawChunk($pdf, $command, $chunk, $x, $baseline);
            if ($chunk !== $command->text) {
                $x += $font->width($chunk, $size, $command->language) + $font->letters($chunk, $command->language) * $command->letterSpacing * self::PT_PER_PX;
            }
        }
    }

    private function drawChunk(PdfPage $pdf, DrawText $command, string $text, float $x, float $baseline): void
    {
        $font = $command->font;
        assert($font instanceof PhpPdfFont);
        $size = $command->size * self::PT_PER_PX;
        $run = $font->glyphs($text, $command->rtl, $command->language);
        if ($run !== null) {
            $this->drawGlyphs($pdf, new DrawGlyphs($command->x, $command->y, $run, $font, $command->size, $command->color, $command->letterSpacing), $x, $baseline);

            return;
        }
        $spacing = $command->letterSpacing * self::PT_PER_PX;
        $pdfFont = $this->fonts[$font] ??= $this->createFont($font);
        $color = $command->color;
        $archival = $this->archive->level !== null;
        $show = function (string $text, float $at, float $tracking) use ($pdf, $pdfFont, $baseline, $size, $color, $archival): void {
            // PDF/A forbids the missing-glyph box (ISO 19005-2 §6.2.11.8).
            if ($archival && in_array(0, array_column($pdfFont->decodeUtf8($text), 'gid'), true)) {
                throw $this->missingGlyph($text);
            }
            $write = static fn (string $shown) => $pdf->showEmbeddedText(
                $shown,
                $at,
                $baseline,
                $pdfFont,
                $size,
                $color->red,
                $color->green,
                $color->blue,
                $tracking,
            );
            if ($color->alpha >= 1) {
                $write($text);

                return;
            }
            // php-pdf does not see that "Q" restores colour and spacing, so an empty
            // string sets both before the state is saved.
            $write('');
            $pdf->withOpacity($color->alpha, $color->alpha, static function () use ($write, $text): void {
                $write($text);
            });
        };

        PhpPdfFont::guarded(static function () use ($font, $text, $show, $x, $size, $spacing): void {
            foreach ($font->segments($text) as $segment) {
                $clusters = $font->clusters($segment);
                $complex = preg_match(self::COMPLEX_SCRIPT, $segment) === 1;
                // php-pdf drops kerning when it applies spacing, so kerned glyphs are placed here.
                $byGlyph = $spacing !== 0.0 && !$complex
                    && array_filter($clusters, static fn (array $c): bool => $c['kern'] !== 0 || $c['length'] > 1) !== [];
                if (!$byGlyph) {
                    $show($segment, $x, $spacing);
                }
                foreach ($clusters as $cluster) {
                    $x -= $cluster['kern'] * $size / 1000;
                    if ($byGlyph) {
                        $show($cluster['text'], $x, 0.0);
                    }
                    $x += $cluster['advance'] * $size / 1000 + $cluster['length'] * $spacing;
                }
            }
        });
    }

    private function createFont(PhpPdfFont $font): PdfFont
    {
        $pdfFont = $font->createPdfFont();
        // A PDF name has room for 127 bytes, and the subset tag takes seven.
        if ($this->archive->level !== null && strlen($pdfFont->ttf()->postScriptName()) > 120) {
            throw new PapyrusException('A font has a PostScript name too long for PDF/A.');
        }
        $pdfFont->restrictUnicode = $this->archive->level !== null;

        return $pdfFont;
    }

    private function missingGlyph(string $text): PapyrusException
    {
        return new PapyrusException('PDF/A needs a glyph for every character, and no font has one in "'
            .mb_strcut($text, 0, 80).'". Add a font that has it with Document::font().');
    }

    private function link(PdfPage $pdf, Link $link, float $x, float $bottom): void
    {
        $width = $link->width * self::PT_PER_PX;
        $height = $link->height * self::PT_PER_PX;

        $target = mb_scrub($link->target, 'UTF-8');
        // Readers ignore controls and space inside a scheme, so the check does too.
        $bare = preg_replace('/[\p{C}\p{Z}\s]+/u', '', $target) ?? '';
        $target = trim(preg_replace('/\p{Cc}+/u', '', $target) ?? '');

        if (str_starts_with($bare, '#')) {
            $this->internalLinks[] = [
                'page' => $pdf,
                'x' => $x,
                'y' => $bottom,
                'width' => $width,
                'height' => $height,
                'name' => substr((string) strstr($link->target, '#'), 1),
                'section' => $this->section,
            ];
        } elseif (preg_match('/^(https?|mailto|tel):/i', $bare) === 1) {
            // A URI in a PDF is ASCII.
            $uri = preg_replace_callback('/[^\x21-\x7E]+/', static fn (array $m): string => rawurlencode($m[0]), $target);
            if ($this->archive->level !== null && strlen((string) $uri) > self::PDFA_STRING) {
                $this->warnings->add('A link was dropped, PDF/A allows addresses of at most '.self::PDFA_STRING.' bytes.');

                return;
            }
            $pdf->addExternalLink($x, $bottom, $width, $height, (string) $uri);
        } elseif ($bare !== '') {
            $this->warnings->add('A link was dropped, only http, https, mailto, tel and #name are allowed: '.$target);
        }
    }

    private function decode(Image $image): PdfImage|false
    {
        try {
            $decoded = PhpPdfFont::guarded(static fn (): PdfImage => PdfImage::fromBytes($image->bytes));
            // The output intent is RGB, so PDF/A forbids CMYK samples.
            if ($this->archive->level !== null && $decoded->colorSpace === '/DeviceCMYK') {
                $this->warnings->add('A CMYK image was left out: PDF/A output here is RGB. Convert it to RGB.');

                return false;
            }

            return $decoded;
        } catch (PapyrusException $error) {
            $this->warnings->add('An image could not be embedded: '.($error->getPrevious() ?? $error)->getMessage());

            return false;
        }
    }

    /** @param \Closure(): mixed $draw */
    private function withAlpha(PdfPage $pdf, Color $color, \Closure $draw): void
    {
        if ($color->alpha >= 1) {
            $draw();

            return;
        }
        $pdf->withOpacity($color->alpha, $color->alpha, static function () use ($draw): void {
            $draw();
        });
    }
}
