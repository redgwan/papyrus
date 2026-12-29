<?php

declare(strict_types=1);

namespace Papyrus;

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
use Papyrus\Html\FontFaces;
use Papyrus\Html\HtmlLoader;
use Papyrus\Html\LoadedDocument;
use Papyrus\Layout\Box;
use Papyrus\Paged\PageRenderer;
use Papyrus\Paged\PageSetup;
use Papyrus\Paged\PageStyles;
use Papyrus\Paged\Stamp;
use Papyrus\Pdf\Archive;
use Papyrus\Pdf\Metadata;
use Papyrus\Pdf\PhpPdfBackend;
use Papyrus\Pdf\PhpPdfFont;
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

    /** @var list<array{family: string, path: string, weight: int, italic: bool}> */
    private array $fonts = [];

    private ?string $title = null;

    private ?string $author = null;

    private ?string $subject = null;

    private ?string $keywords = null;

    private ?string $language = null;

    private ?\DateTimeImmutable $created = null;

    private ?string $baseUrl = null;

    private Limits $limits;

    private ?PdfA $pdfA = null;

    /** @var list<Attachment> */
    private array $attachments = [];

    private ?FacturX $invoice = null;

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

    /** Adds a font file to the families that the document may use. A family the document defines wins over a bundled one of the same name. */
    public function font(string $family, string $path, int $weight = 400, bool $italic = false): self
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
        $this->fonts[] = ['family' => $family, 'path' => $path, 'weight' => $weight, 'italic' => $italic];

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

    public function render(): PdfResult
    {
        return Budget::run($this->limits->maxSeconds, $this->produce(...));
    }

    private function produce(): PdfResult
    {
        // Before the layout, so that a wrong invoice or file fails at once.
        $archive = $this->archive();
        $warnings = new Warnings();
        $budget = new FontBudget();
        $fonts = new FontRegistry($warnings, static fn (string $source, bool $isBytes): PhpPdfFont => PhpPdfFont::load($source, $isBytes, $budget));
        foreach ($this->fonts as $font) {
            $fonts->addFile($font['family'], $font['path'], $font['weight'], $font['italic']);
        }
        $assets = new AssetLoader($this->baseDir, $this->limits, $warnings);
        $media = $this->media();
        $ua = new StyleSheet();
        (new Parser($warnings, $this->limits, $media))->parse((string) file_get_contents(dirname(__DIR__).'/resources/ua.css'), $ua);

        $doc = (new HtmlLoader($assets, $warnings, $this->limits, $media))->load($this->html, $this->css);
        // Before any layout, so that the header and footer can use the same faces.
        (new FontFaces($doc->styles, $assets, $fonts, $warnings, $this->limits))->register();

        // The content width is needed before the tree can be built: its viewport is the page.
        $styles = new PageStyles($this->setup($doc->styles->pages, new ComputedStyle()), new Warnings());
        $first = $styles->page(1);
        $width = $styles->contentWidth();
        $height = $first->height - $first->marginTop - $first->marginBottom;
        $box = $this->box($doc, $ua, $assets, $warnings, $width, $height);

        // Root style: @page margins may use var() and em, so the page is set up again from it.
        $checked = (new PageStyles($this->setup($doc->styles->pages, $box->style), new Warnings()))->contentWidth();
        if (abs($checked - $width) > 0.01) {
            $width = $checked;
            $box = $this->box($doc, $ua, $assets, $warnings, $width, $height);
        }

        $header = $this->band($this->header, $ua, $assets, $warnings, $width, $height);
        $footer = $this->band($this->footer, $ua, $assets, $warnings, $width, $height);
        $setup = $this->setup($doc->styles->pages, $box->style, $header, $footer);

        $backend = new PhpPdfBackend($warnings, $archive);
        $pages = (new PageRenderer($fonts, $warnings, $assets))->render($box, $setup, $backend);
        $bytes = $backend->finish(new Metadata(
            title: $this->title ?? self::nonEmpty($doc->title),
            author: $this->author ?? self::nonEmpty($doc->author),
            subject: $this->subject ?? self::nonEmpty($doc->description),
            keywords: $this->keywords ?? self::nonEmpty($doc->keywords),
            language: $this->language ?? self::nonEmpty($doc->language),
            created: $this->created,
        ));

        return new PdfResult($bytes, $pages, $warnings->all());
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
        foreach ($attachments as $file) {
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
        );
    }

    private function media(): MediaContext
    {
        return new MediaContext($this->width, $this->height);
    }

    private function box(LoadedDocument $loaded, StyleSheet $ua, AssetLoader $assets, Warnings $warnings, float $width, float $height): Box
    {
        $cascade = new Cascade($loaded->document, $ua, $loaded->styles, $warnings, $width, $height, $this->limits);

        return (new BoxBuilder($assets, $warnings, $this->limits, $this->baseUrl))->build($loaded->document, $cascade);
    }

    private function band(?string $html, StyleSheet $ua, AssetLoader $assets, Warnings $warnings, float $width, float $height): ?Box
    {
        if ($html === null) {
            return null;
        }
        $loaded = (new HtmlLoader($assets, $warnings, $this->limits, $this->media()))->load($html, [self::HEADER_CSS, ...$this->css]);

        return Stamp::withoutPageBackground($this->box($loaded, $ua, $assets, $warnings, $width, $height));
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
