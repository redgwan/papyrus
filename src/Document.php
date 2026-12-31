<?php

declare(strict_types=1);

namespace Papyrus;

use Dom\Element;
use Papyrus\Asset\AssetLoader;
use Papyrus\Css\Cascade;
use Papyrus\Css\MediaContext;
use Papyrus\Css\PageRule;
use Papyrus\Css\Parser;
use Papyrus\Css\StyleSheet;
use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\EInvoice\FacturX;
use Papyrus\EInvoice\FacturXProfile;
use Papyrus\Html\BoxBuilder;
use Papyrus\Html\Contents;
use Papyrus\Html\FontFaces;
use Papyrus\Html\FootnoteMode;
use Papyrus\Html\HeadingLabels;
use Papyrus\Html\HeadingSetting;
use Papyrus\Html\HtmlLoader;
use Papyrus\Html\LoadedDocument;
use Papyrus\Html\PartStarts;
use Papyrus\Html\TableOfContents;
use Papyrus\Import\Composer;
use Papyrus\Import\PageRanges;
use Papyrus\Import\WatermarkSpec;
use Papyrus\Layout\Box;
use Papyrus\Paged\PageRenderer;
use Papyrus\Paged\PageSetup;
use Papyrus\Paged\PageStyles;
use Papyrus\Paged\Stamp;
use Papyrus\Pdf\Archive;
use Papyrus\Pdf\Metadata;
use Papyrus\Pdf\PhpPdfBackend;
use Papyrus\Pdf\PhpPdfFont;
use Papyrus\Style\Color;
use Papyrus\Style\ComputedStyle;
use Papyrus\Text\FontBudget;
use Papyrus\Text\FontRegistry;

/**
 * A document to render. Setters only record choices; the HTML is parsed by render(), which
 * may be called again with the same result.
 */
final class Document
{
    /** Applied before the document's extra CSS, so that the user's rules win. */
    private const string HEADER_CSS = 'body { margin: 0; font-size: 9pt }';

    /** Largest page a PDF can have, in CSS pixels */
    private const float MAX_SIZE = 19200.0;

    private const int MAX_HEADING_SETTINGS = 100;

    /** Sizes in millimetres */
    private const array SIZES = [
        'a3' => [297, 420], 'a4' => [210, 297], 'a5' => [148, 210], 'b4' => [250, 353],
        'b5' => [176, 250], 'letter' => [215.9, 279.4], 'legal' => [215.9, 355.6], 'ledger' => [279.4, 431.8],
    ];

    private float $width = 210 * 96 / 25.4;

    private float $height = 297 * 96 / 25.4;

    private float $marginTop = 20 * 96 / 25.4;

    private float $marginRight = 20 * 96 / 25.4;

    private float $marginBottom = 20 * 96 / 25.4;

    private float $marginLeft = 20 * 96 / 25.4;

    private ?string $header = null;

    private ?string $footer = null;

    /** @var list<string> */
    private array $css = [];

    /** @var list<array{family: string, path: string, weight: int, italic: bool, face: int|string}> */
    private array $fonts = [];

    private ?string $title = null;

    private ?string $author = null;

    private ?string $subject = null;

    private ?string $keywords = null;

    private ?string $language = null;

    private ?\DateTimeImmutable $created = null;

    private ?string $baseUrl = null;

    private Limits $limits;

    /** Heading levels in the table of contents; null for none */
    private ?int $tocDepth = null;

    private ?PdfA $pdfA = null;

    /** @var list<HeadingSetting> */
    private array $headings = [];

    private ?PageNumbering $numbering = null;

    /** @var list<Attachment> */
    private array $attachments = [];

    private ?FacturX $invoice = null;

    /** @var array{PdfSource, int, PdfSource, int}|null PDF and page for the first page, then for the others */
    private ?array $letterhead = null;

    /** @var list<WatermarkSpec> */
    private array $watermarks = [];

    /** @var list<array{PdfSource|Document, PageRanges|null}> */
    private array $before = [];

    /** @var list<array{PdfSource|Document, PageRanges|null}> */
    private array $after = [];

    public function __construct(private readonly string $html, private readonly ?string $baseDir = null)
    {
        if ($baseDir !== null && ! is_dir($baseDir)) {
            throw new PapyrusException("The base directory \"$baseDir\" does not exist.");
        }
        $this->limits = new Limits();
    }

    /**
     * @param  string|array<mixed>  $size  A name (A3, A4, A5, B4, B5, letter, legal, ledger) or [width, height]
     * @param  string|array<mixed>|null  $margin  One length for all sides, or [top, right, bottom, left]
     */
    public function page(string|array $size = 'A4', string|array|null $margin = null, bool $landscape = false): self
    {
        [$width, $height] = $this->pageSize($size);
        if ($landscape) {
            [$width, $height] = [$height, $width];
        }
        $sides = match (true) {
            $margin === null => [20 * 96 / 25.4, 20 * 96 / 25.4, 20 * 96 / 25.4, 20 * 96 / 25.4],
            is_string($margin) => array_fill(0, 4, self::length($margin, 'margin')),
            count($margin) === 4 && array_is_list($margin) => array_map(
                static fn (mixed $value): float => self::length(self::text($value, 'margin'), 'margin'),
                $margin,
            ),
            default => throw new PapyrusException('A margin array must hold four lengths: [top, right, bottom, left].'),
        };
        [$top, $right, $bottom, $left] = $sides;
        if ($top + $bottom > $height - 1 || $left + $right > $width - 1) {
            throw new PapyrusException('The page margins leave no room for content.');
        }

        [$this->width, $this->height] = [$width, $height];
        [$this->marginTop, $this->marginRight, $this->marginBottom, $this->marginLeft] = [$top, $right, $bottom, $left];

        return $this;
    }

    /**
     * HTML repeated on every page; "{page}" and "{pages}" are replaced in its text. The
     * backgrounds of its html and body elements are not painted.
     */
    public function header(string $html): self
    {
        $this->header = $html;

        return $this;
    }

    /** HTML repeated on every page at the bottom; see header(). */
    public function footer(string $html): self
    {
        $this->footer = $html;

        return $this;
    }

    /** Author CSS applied after the document's own, and to the header and footer. Can be called repeatedly. */
    public function css(string $css): self
    {
        $this->css[] = $css;

        return $this;
    }

    /**
     * Adds a font file to the families that the document may use. A family the document defines wins over a bundled one of the same name.
     * In a font collection (.ttc, .otc), $face picks the face: its number from 0, or its PostScript name.
     */
    public function font(string $family, string $path, int $weight = 400, bool $italic = false, int|string $face = 0): self
    {
        $family = trim($family);
        if ($family === '') {
            throw new PapyrusException('A font needs a family name.');
        }
        if ($weight < 1 || $weight > 1000) {
            throw new PapyrusException("The font weight $weight is outside 1 to 1000.");
        }
        if (! is_file($path) || ! is_readable($path)) {
            throw new PapyrusException("The font file \"$path\" cannot be read.");
        }
        $this->fonts[] = ['family' => $family, 'path' => $path, 'weight' => $weight, 'italic' => $italic, 'face' => $face];

        return $this;
    }

    public function title(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function author(string $author): self
    {
        $this->author = $author;

        return $this;
    }

    public function subject(string $subject): self
    {
        $this->subject = $subject;

        return $this;
    }

    public function keywords(string $keywords): self
    {
        $this->keywords = $keywords;

        return $this;
    }

    public function language(string $language): self
    {
        $this->language = $language;

        return $this;
    }

    /** The creation date. A fixed one makes the output identical from one render to the next. */
    public function created(\DateTimeImmutable $date): self
    {
        Attachment::checkYear($date);
        $this->created = $date;

        return $this;
    }

    /** Where relative links point. Without it, relative links are dropped with a warning. */
    public function baseUrl(string $url): self
    {
        if (preg_match('~^https?://[^/?#\s]+[^\s]*$~iD', $url) !== 1) {
            throw new PapyrusException('The base URL must be an absolute http or https URL.');
        }
        $this->baseUrl = $url;

        return $this;
    }

    /**
     * Adds a table of contents of the headings h1 to h$depth, with links and page numbers.
     * It replaces the content of the first <toc> element, or else stands at the start, on
     * pages of its own. Headings with data-toc="none" are left out. Style it with the classes
     * papyrus-toc, papyrus-toc-title, papyrus-toc-page and papyrus-toc-level-1 to -6.
     */
    public function tableOfContents(int $depth = 2): self
    {
        if ($depth < 1 || $depth > 6) {
            throw new PapyrusException("The depth of a table of contents is 1 to 6, not $depth.");
        }
        $this->tocDepth = $depth;

        return $this;
    }

    /**
     * Numbers the headings that a selector matches, such as "অধ্যায় ১" above each chapter. The
     * label is the heading's ::before with a CSS counter named after the word ("papyrus-chapter"),
     * so the author's CSS styles it. Of two calls that match one element, the later one wins.
     *
     * @param  string  $selector  A CSS selector
     * @param  BookWord|string  $word  Or your own pattern with "{n}", such as "পাঠ {n}"
     * @param  string|null  $format  A counter style such as "bengali-consonants"; null for the usual one of the language
     * @param  string|null  $language  Such as "bn"; null takes the lang attribute around each element, or language()
     * @param  bool  $inline  Before the title on its line, rather than on a line above it
     *
     * @throws PapyrusException for a selector, word, format or language that cannot be used
     */
    public function numberHeadings(string $selector, BookWord|string $word, ?string $format = null, ?string $language = null, bool $inline = false): self
    {
        if (count($this->headings) >= self::MAX_HEADING_SETTINGS) {
            throw new PapyrusException('A document takes at most '.self::MAX_HEADING_SETTINGS.' calls of numberHeadings().');
        }
        $this->headings[] = new HeadingSetting($selector, $word, $format, $language, $inline);

        return $this;
    }

    /**
     * Numbers the pages of a book in parts, without CSS. It wins over what the stylesheet does
     * to the page counter of an element that starts a part; a style written in the CSS wins over
     * the format of the part.
     */
    public function pageNumbering(PageNumbering $numbering): self
    {
        $this->numbering = $numbering;

        return $this;
    }

    public function limits(Limits $limits): self
    {
        $this->limits = $limits;

        return $this;
    }

    /**
     * Makes a PDF/A file for long-term archives. Rendering throws where PDF/A cannot hold what
     * the document asks for, such as a character that no font has.
     */
    public function pdfA(PdfA $level = PdfA::A2b): self
    {
        $this->pdfA = $level;

        return $this;
    }

    /** Stores a file inside the PDF. A PDF/A document with one must be part 3. */
    public function attach(Attachment $file): self
    {
        $this->attachments[] = $file;

        return $this;
    }

    /**
     * Makes a Factur-X / ZUGFeRD invoice: PDF/A-3b unless pdfA() says otherwise, with the XML
     * attached. Papyrus does not make the XML from the HTML: both must say the same, and the
     * caller sees to that.
     *
     * @param  string  $xml  The invoice as UN/CEFACT Cross Industry Invoice XML
     * @param  AfRelationship|null  $relationship  By default what the profile calls for
     */
    public function facturX(string $xml, FacturXProfile $profile, ?AfRelationship $relationship = null): self
    {
        $this->invoice = new FacturX($xml, $profile, $relationship);

        return $this;
    }

    /**
     * Draws a page of an existing PDF beneath the content of every page of this document. A page
     * of another size is scaled to fit and centred. Its links and form fields are not kept, and
     * a background colour on the html or body element would cover it. What a camera stored inside
     * its images, such as the place, is copied with them.
     *
     * @param  string|PdfSource  $pdf  A path, or PdfSource::bytes()
     * @param  int  $page  The page of the PDF to use, from 1
     * @param  string|PdfSource|null  $rest  Another PDF for the second and later pages
     * @param  int|null  $restPage  The page for those, from 1: of $rest if given, else of $pdf
     */
    public function letterhead(string|PdfSource $pdf, int $page = 1, string|PdfSource|null $rest = null, ?int $restPage = null): self
    {
        if ($page < 1 || ($restPage ?? 1) < 1) {
            throw new PapyrusException('Page numbers start at 1.');
        }
        $first = self::source($pdf);
        $others = $rest === null ? $first : self::source($rest);
        $this->letterhead = [$first, $page, $others, $restPage ?? ($rest === null ? $page : 1)];

        return $this;
    }

    /**
     * Text across the middle of pages. Can be called repeatedly. On the document that render()
     * is called on it covers the whole file, imported pages included; on a document given to
     * prepend() or append() only that document's pages.
     *
     * @param  float  $opacity  Above 0, at most 1
     * @param  float  $angle  Degrees, counterclockwise: 45 rises from left to right
     * @param  string|null  $size  Font size, such as "72pt"; null fits the text to each page
     * @param  string  $color  #rgb or #rrggbb
     * @param  bool  $behind  Beneath the content of the page rather than above it
     * @param  string|array<mixed>|null  $pages  Such as "1", "2-" or "1-3,5"; null means all
     */
    public function watermark(
        string $text,
        float $opacity = 0.15,
        float $angle = 45.0,
        ?string $size = null,
        string $color = '#808080',
        string $family = 'sans-serif',
        int $weight = 700,
        bool $behind = false,
        string|array|null $pages = null,
    ): self {
        $text = trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', mb_scrub($text, 'UTF-8')));
        if ($text === '' || mb_strlen($text, 'UTF-8') > 200) {
            throw new PapyrusException('A watermark needs between 1 and 200 characters of text.');
        }
        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/iD', $color) !== 1) {
            throw new PapyrusException('A watermark colour is written as #rgb or #rrggbb.');
        }
        $hex = strlen($color) === 4 ? $color[1].$color[1].$color[2].$color[2].$color[3].$color[3] : substr($color, 1);
        [$red, $green, $blue] = array_map(static fn (string $pair): float => hexdec($pair) / 255, str_split($hex, 2));
        if ($weight < 1 || $weight > 1000) {
            throw new PapyrusException("The font weight $weight is outside 1 to 1000.");
        }

        return $this->addWatermark(new WatermarkSpec(
            $text,
            null,
            self::watermarkSize($size),
            $angle,
            $opacity,
            $behind,
            $pages === null ? null : PageRanges::parse($pages),
            new Color($red, $green, $blue),
            $family,
            $weight,
        ));
    }

    /**
     * A PNG or JPEG file across the middle of pages; see watermark().
     *
     * @param  string|null  $width  Such as "120mm"; null fits the image to each page
     * @param  string|array<mixed>|null  $pages
     */
    public function watermarkImage(
        string $path,
        float $opacity = 0.15,
        float $angle = 0.0,
        ?string $width = null,
        bool $behind = false,
        string|array|null $pages = null,
    ): self {
        if (preg_match('~^(?:[a-z][a-z0-9+.-]+:|[\\\\/]{2})~i', $path) === 1 || str_contains($path, "\0") || ! is_file($path) || ! is_readable($path)) {
            throw new PapyrusException('The watermark image "'.basename($path).'" cannot be read.');
        }

        return $this->addWatermark(new WatermarkSpec(
            null,
            $path,
            self::watermarkSize($width),
            $angle,
            $opacity,
            $behind,
            $pages === null ? null : PageRanges::parse($pages),
        ));
    }

    /**
     * Puts pages of an existing PDF, or another document, before this one. They keep their size
     * and look, and links to web addresses and between the pages taken. Form fields, scripts,
     * attached files, other annotations and bookmarks of a PDF are dropped, with a warning.
     * Calls add up in the order made. What a camera stored inside images, such as the place, is
     * copied with them.
     *
     * Page numbers in headers and footers count within each document.
     *
     * @param  string|PdfSource|Document  $content  A path, PdfSource::bytes() or a document to render
     * @param  string|array<mixed>|null  $pages  Pages of a PDF such as "2-4,1"; null means all
     */
    public function prepend(string|PdfSource|self $content, string|array|null $pages = null): self
    {
        $this->before[] = self::part($content, $pages);

        return $this;
    }

    /**
     * Like prepend(), after this document.
     *
     * @param  string|PdfSource|Document  $content
     * @param  string|array<mixed>|null  $pages
     */
    public function append(string|PdfSource|self $content, string|array|null $pages = null): self
    {
        $this->after[] = self::part($content, $pages);

        return $this;
    }

    private static function source(string|PdfSource $pdf): PdfSource
    {
        return is_string($pdf) ? PdfSource::file($pdf) : $pdf;
    }

    /**
     * @param  string|array<mixed>|null  $pages
     * @return array{PdfSource|Document, PageRanges|null}
     */
    private static function part(string|PdfSource|self $content, string|array|null $pages): array
    {
        if ($content instanceof self) {
            if ($pages !== null) {
                throw new PapyrusException('Pages can only be selected from a PDF, not from a document.');
            }

            return [$content, null];
        }

        return [self::source($content), $pages === null ? null : PageRanges::parse($pages)];
    }

    private static function watermarkSize(?string $size): ?float
    {
        if ($size === null) {
            return null;
        }
        $length = self::length($size, 'watermark size');

        return $length > 0 && $length <= self::MAX_SIZE ? $length : throw new PapyrusException('A watermark size must be larger than zero and at most 200in.');
    }

    private function addWatermark(WatermarkSpec $spec): self
    {
        if (! ($spec->opacity > 0 && $spec->opacity <= 1) || ! is_finite($spec->angle)) {
            throw new PapyrusException('A watermark needs an opacity above 0 and at most 1, and a finite angle.');
        }
        if (count($this->watermarks) >= 16) {
            throw new PapyrusException('A document can have at most 16 watermarks.');
        }
        $this->watermarks[] = $spec;

        return $this;
    }

    public function render(): PdfResult
    {
        return Budget::run($this->limits->maxSeconds, $this->produce(...));
    }

    private function produce(): PdfResult
    {
        // Before the layout, so that a wrong invoice or file fails at once.
        $archive = $this->archive();
        $warnings = new Warnings();
        $backend = new PhpPdfBackend($warnings, $this->limits->maxPages, $archive);
        $composer = new Composer($backend, $warnings, $this->limits);
        $doc = $this->paint($composer, [$this]);
        $bytes = $backend->finish(new Metadata(
            title: $this->title ?? self::nonEmpty($doc->title),
            author: $this->author ?? self::nonEmpty($doc->author),
            subject: $this->subject ?? self::nonEmpty($doc->description),
            keywords: $this->keywords ?? self::nonEmpty($doc->keywords),
            language: $this->language ?? self::nonEmpty($doc->language),
            created: $this->created,
        ));

        return new PdfResult($bytes, $backend->pageCount(), $warnings->all());
    }

    /**
     * Renders this document and what goes around it into the composer's file.
     *
     * @param  non-empty-list<Document>  $chain  The documents that led here, this one last
     */
    private function paint(Composer $composer, array $chain): LoadedDocument
    {
        $warnings = $composer->warnings;
        $budget = new FontBudget();
        $fonts = new FontRegistry($warnings, static fn (string $source, bool $isBytes, int|string $face = 0): PhpPdfFont => PhpPdfFont::load($source, $isBytes, $budget, $face));
        foreach ($this->fonts as $font) {
            $fonts->addFile($font['family'], $font['path'], $font['weight'], $font['italic'], $font['face']);
        }
        $assets = new AssetLoader($this->baseDir, $this->limits, $warnings);
        $media = $this->media();
        $ua = new StyleSheet();
        (new Parser($warnings, $this->limits, $media))->parse((string) file_get_contents(dirname(__DIR__).'/resources/ua.css'), $ua);

        $doc = (new HtmlLoader($assets, $warnings, $this->limits, $media))->load($this->html, $this->css);
        $documentUa = $ua;
        $contents = null;
        if ($this->tocDepth !== null) {
            // Its own stylesheet, so that headers and footers keep the plain one.
            $documentUa = new StyleSheet();
            $parser = new Parser($warnings, $this->limits, $media);
            foreach (['ua', 'toc'] as $name) {
                $parser->parse((string) file_get_contents(dirname(__DIR__)."/resources/$name.css"), $documentUa);
            }
            $contents = TableOfContents::insert($doc->document, $this->tocDepth, $warnings, $this->limits);
        }
        // After the contents are added, so that a selector sees what the stylesheet sees.
        $parts = $this->numbering === null ? null : PartStarts::find($doc->document, $this->numbering, $warnings);
        $labels = $this->headings === [] ? null : HeadingLabels::apply($doc->document, $this->headings, $this->language ?? self::nonEmpty($doc->language), $warnings);
        if ($labels !== null) {
            if ($documentUa === $ua) {
                $documentUa = new StyleSheet();
                (new Parser($warnings, $this->limits, $media))->parse((string) file_get_contents(dirname(__DIR__).'/resources/ua.css'), $documentUa);
            }
            (new Parser($warnings, $this->limits, $media))->parse($labels->css(), $documentUa);
        }
        // Before any layout, so that the header and footer can use the same faces.
        (new FontFaces($doc->styles, $assets, $fonts, $warnings, $this->limits))->register();
        $root = count($chain) === 1;
        $stamps = array_map(static fn (WatermarkSpec $spec) => $composer->watermark($spec, $fonts), $this->watermarks);
        if ($root) {
            $composer->backend->stampAll($stamps);
        }
        $this->addParts($composer, $chain, $this->before);

        // The content width is needed before the tree can be built: its viewport is the page.
        $styles = new PageStyles($this->setup($doc->styles->pages, new ComputedStyle()), new Warnings());
        $first = $styles->page(1);
        $width = $styles->contentWidth();
        $height = $first->height - $first->marginTop - $first->marginBottom;
        $footnotes = $styles->numbersFootnotes() ? FootnoteMode::ByPage : FootnoteMode::Counted;
        $box = $this->box($doc, $documentUa, $assets, $warnings, $width, $height, $contents, $parts, $labels, $footnotes);

        // Root style: @page margins may use var() and em, so the page is set up again from it.
        $checked = (new PageStyles($this->setup($doc->styles->pages, $box->style), new Warnings()))->contentWidth();
        if (abs($checked - $width) > 0.01) {
            $width = $checked;
            $box = $this->box($doc, $documentUa, $assets, $warnings, $width, $height, $contents, $parts, $labels, $footnotes);
        }

        $header = $this->band($this->header, $ua, $assets, $warnings, $width, $height);
        $footer = $this->band($this->footer, $ua, $assets, $warnings, $width, $height);
        $setup = $this->setup($doc->styles->pages, $box->style, $header, $footer);

        $letterhead = null;
        if ($this->letterhead !== null) {
            self::refuseImportIn($composer);
            [$first, $page, $others, $restPage] = $this->letterhead;
            $letterhead = [$composer->letterhead($first, $page), $composer->letterhead($others, $restPage)];
        }
        $composer->backend->section($letterhead, $root ? [] : $stamps);
        (new PageRenderer($fonts, $warnings, $assets))->render($box, $setup, $composer->backend);
        $this->addParts($composer, $chain, $this->after);

        return $doc;
    }

    /**
     * @param  non-empty-list<Document>  $chain
     * @param  list<array{PdfSource|Document, PageRanges|null}>  $parts
     */
    private function addParts(Composer $composer, array $chain, array $parts): void
    {
        foreach ($parts as [$content, $pages]) {
            Budget::check();
            if ($content instanceof PdfSource) {
                self::refuseImportIn($composer);
                $composer->addPages($content, $pages);

                continue;
            }
            if (in_array($content, $chain, true) || count($chain) >= 8) {
                throw new PapyrusException('Documents are appended to each other in a circle or too deeply.');
            }
            // Only the document that render() is called on decides what the file holds.
            if ($content->attachments !== [] || $content->invoice !== null) {
                throw new PapyrusException('A prepended or appended document cannot bring attachments or an invoice; give them to the outer document.');
            }
            if ($content->pdfA !== null && ! $composer->backend->isArchival()) {
                throw new PapyrusException('A prepended or appended document asks for PDF/A; call pdfA() on the outer document.');
            }
            Budget::run($content->limits->maxSeconds, static fn (): LoadedDocument => $content->paint($composer, [...$chain, $content]));
        }
    }

    /** Pages of a file made elsewhere can break any rule of PDF/A, and nothing here checks them. */
    private static function refuseImportIn(Composer $composer): void
    {
        if ($composer->backend->isArchival()) {
            throw new PapyrusException('PDF/A and e-invoices cannot take pages of an existing PDF: letterhead(), prepend() and append() of a PDF are not available with them.');
        }
    }

    private function archive(): Archive
    {
        $level = $this->pdfA;
        $attachments = $this->attachments;
        $xmp = '';
        if ($this->invoice !== null) {
            $level ??= PdfA::A3b;
            array_unshift($attachments, $this->invoice->attachment($this->limits));
            $xmp = $this->invoice->xmp();
        }
        if ($attachments !== [] && $level !== null && $level->part() !== 3) {
            throw new PapyrusException('PDF/A-2 cannot hold attachments or an e-invoice; use PdfA::A3b or PdfA::A3u.');
        }
        if (count($attachments) > $this->limits->maxAttachments) {
            throw new PapyrusException('The document has more than '.$this->limits->maxAttachments.' attachments (Limits::$maxAttachments).');
        }
        $names = [];
        $bytes = 0;
        foreach ($attachments as $index => $file) {
            // Readers pick the invoice by its name, so no other file may carry such a name.
            if ($this->invoice !== null && $index > 0 && in_array(strtolower($file->name), ['factur-x.xml', 'xrechnung.xml'], true)) {
                throw new PapyrusException("The name \"{$file->name}\" is reserved for the invoice that facturX() attaches.");
            }
            // ISO 19005-3 §6.8 is checked with a narrower set of characters than RFC 6838 has.
            if ($level !== null && preg_match('~[!#$&^]~', $file->mimeType) === 1) {
                throw new PapyrusException("PDF/A does not allow the MIME type \"{$file->mimeType}\": use letters, digits, \"_\", \"-\", \"+\" and \".\".");
            }
            if (isset($names[$file->name])) {
                throw new PapyrusException("Two attachments are named \"{$file->name}\".");
            }
            $names[$file->name] = true;
            $bytes += strlen($file->contents);
        }
        if ($bytes > $this->limits->maxAttachmentBytes) {
            throw new PapyrusException('The attachments are larger than '.$this->limits->maxAttachmentBytes.' bytes together (Limits::$maxAttachmentBytes).');
        }

        return new Archive($level, $attachments, $xmp);
    }

    /** @param list<PageRule> $pageRules */
    private function setup(array $pageRules, ComputedStyle $rootStyle, ?Box $header = null, ?Box $footer = null): PageSetup
    {
        return new PageSetup(
            width: $this->width,
            height: $this->height,
            marginTop: $this->marginTop,
            marginRight: $this->marginRight,
            marginBottom: $this->marginBottom,
            marginLeft: $this->marginLeft,
            header: $header,
            footer: $footer,
            pageRules: $pageRules,
            rootStyle: $rootStyle,
            limits: $this->limits,
            pageFormat: $this->numbering?->format,
        );
    }

    private function media(): MediaContext
    {
        return new MediaContext($this->width, $this->height);
    }

    /** @param \SplObjectStorage<Element, array{int|null, string}>|null $parts */
    private function box(LoadedDocument $loaded, StyleSheet $ua, AssetLoader $assets, Warnings $warnings, float $width, float $height, ?Contents $contents = null, ?\SplObjectStorage $parts = null, ?HeadingLabels $labels = null, FootnoteMode $footnotes = FootnoteMode::None): Box
    {
        $cascade = new Cascade($loaded->document, $ua, $loaded->styles, $warnings, $width, $height, $this->limits);

        return (new BoxBuilder($assets, $warnings, $this->limits, $this->baseUrl))->build($loaded->document, $cascade, $contents, $parts, $labels, $footnotes);
    }

    private function band(?string $html, StyleSheet $ua, AssetLoader $assets, Warnings $warnings, float $width, float $height): ?Box
    {
        if ($html === null) {
            return null;
        }
        $loaded = (new HtmlLoader($assets, $warnings, $this->limits, $this->media()))->load($html, [self::HEADER_CSS, ...$this->css]);

        $box = $this->box($loaded, $ua, $assets, $warnings, $width, $height);
        if ($box->notes?->needs !== null) {
            $warnings->add('Headers and footers cannot use target-counter() page numbers, string-set, running elements or the page counter');
        }

        return Stamp::withoutPageBackground($box);
    }

    /**
     * @param  string|array<mixed>  $size
     * @return array{float, float}
     */
    private function pageSize(string|array $size): array
    {
        if (is_string($size)) {
            $name = strtolower(trim($size));
            if (! isset(self::SIZES[$name])) {
                throw new PapyrusException("Unknown page size \"$size\": use A3, A4, A5, B4, B5, letter, legal, ledger or [width, height].");
            }

            return [self::SIZES[$name][0] * 96 / 25.4, self::SIZES[$name][1] * 96 / 25.4];
        }
        if (count($size) !== 2 || ! array_is_list($size)) {
            throw new PapyrusException('A page size array must hold a width and a height.');
        }
        $width = self::length(self::text($size[0], 'page size'), 'page size');
        $height = self::length(self::text($size[1], 'page size'), 'page size');
        if ($width <= 0 || $height <= 0 || $width > self::MAX_SIZE || $height > self::MAX_SIZE) {
            throw new PapyrusException('A page size must be larger than zero and at most 200in in each direction.');
        }

        return [$width, $height];
    }

    /** A CSS length as CSS pixels. A number without a unit is in pixels. */
    private static function length(string $value, string $what): float
    {
        if (preg_match('/^\s*(\d+(?:\.\d+)?|\.\d+)\s*(px|pt|pc|in|cm|mm)?\s*$/iD', $value, $match) !== 1) {
            throw new PapyrusException("The $what \"$value\" is not a length. Use a number with px, pt, pc, in, cm or mm, such as 20mm.");
        }
        $number = (float) $match[1];
        $px = match (strtolower($match[2] ?? '')) {
            'pt' => 96 / 72,
            'pc' => 16,
            'in' => 96,
            'cm' => 96 / 2.54,
            'mm' => 96 / 25.4,
            default => 1,
        };
        $length = $number * $px;
        if (! is_finite($length)) {
            throw new PapyrusException("The $what \"$value\" is too large.");
        }

        return $length;
    }

    private static function text(mixed $value, string $what): string
    {
        if (! is_string($value)) {
            throw new PapyrusException("Each $what must be a length string such as 20mm.");
        }

        return $value;
    }

    private static function nonEmpty(string $value): ?string
    {
        return $value === '' ? null : $value;
    }
}
