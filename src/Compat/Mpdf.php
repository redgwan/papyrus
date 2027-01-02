<?php

declare(strict_types=1);

namespace Papyrus\Compat;

use Papyrus\Budget;
use Papyrus\Document;
use Papyrus\Limits;
use Papyrus\PapyrusException;
use Papyrus\PdfResult;

/**
 * The common part of mPDF's interface on top of Document, written from its public user
 * documentation. Whatever is not listed here throws, so that nothing is lost without notice.
 * See docs/migrating-from-mpdf.md.
 *
 * HTML is collected and rendered by Output().
 */
final class Mpdf
{
    /** A watermark set with SetWatermarkText() is only drawn if this is true. */
    public bool $showWatermarkText = false;

    /** Likewise for SetWatermarkImage(). */
    public bool $showWatermarkImage = false;

    public float $watermarkTextAlpha = 0.2;

    public float $watermarkImageAlpha = 0.2;

    public float $watermarkAngle = 45.0;

    /** Font family of the text watermark */
    public string $watermark_font = 'sans-serif';

    public bool $watermarkImgBehind = false;

    private const array CONFIG = [
        'mode' => 'utf-8', 'format' => 'A4', 'orientation' => 'P',
        'margin_left' => 15, 'margin_right' => 15, 'margin_top' => 16, 'margin_bottom' => 16,
        'margin_header' => 9, 'margin_footer' => 9,
        'default_font' => '', 'default_font_size' => 0, 'tempDir' => null,
    ];

    /** Tags that mPDF gives a meaning of its own and HTML does not have */
    private const array MPDF_TAGS = [
        'annotation', 'bookmark', 'columnbreak', 'columns', 'dottab', 'formfeed', 'htmlpagefooter',
        'htmlpageheader', 'indexentry', 'indexinsert', 'newcolumn', 'pagefooter', 'pageheader',
        'sethtmlpagefooter', 'sethtmlpageheader', 'setpagefooter', 'setpageheader', 'textcircle',
        'tocentry', 'tocpagebreak', 'watermarkimage', 'watermarktext',
    ];

    /** What to use instead of a method or property that is missing here; keys in lower case */
    private const array ALTERNATIVES = [
        'addfont' => 'Declare the font with @font-face in CSS, with its file under the base directory.',
        'addfontdirectory' => 'Declare each font with @font-face in CSS.',
        'addpagebyarray' => 'Use AddPage() and CSS @page rules.',
        'autolangtofont' => 'Remove it: Papyrus picks a font for each script by itself.',
        'autoscripttolang' => 'Remove it: Papyrus recognises scripts by itself.',
        'bookmark' => 'Headings h1 to h6 become bookmarks.',
        'image' => 'Use an <img> element.',
        'importpage' => 'Use Papyrus\Document::letterhead(), prepend() or append().',
        'outputbinarydata' => 'Use Output() with Destination::STRING_RETURN.',
        'outputfile' => 'Use Output() with Destination::FILE.',
        'outputhttpdownload' => 'Use Output() with Destination::DOWNLOAD.',
        'outputhttpinline' => 'Use Output() with Destination::INLINE.',
        'setbasepath' => 'Give the folder as the second argument of the constructor.',
        'setcolumns' => 'Columns are not supported.',
        'setcompression' => 'Remove it: Papyrus compresses by itself.',
        'setdirectionality' => 'Right-to-left text is not supported yet.',
        'setdisplaymode' => 'Remove it: how a viewer opens the file cannot be set.',
        'setdoctemplate' => 'Use Papyrus\Document::letterhead().',
        'setimportuse' => 'Use Papyrus\Document::letterhead(), prepend() or append().',
        'setmargins' => 'Give margin_left and the like to the constructor, or use a CSS @page rule.',
        'setprotection' => 'Passwords and permissions are not supported.',
        'setsourcefile' => 'Use Papyrus\Document::letterhead(), prepend() or append().',
        'tocpagebreak' => 'Tables of contents are not supported yet.',
        'toc_entry' => 'Tables of contents are not supported yet.',
        'usetemplate' => 'Use Papyrus\Document::letterhead(), prepend() or append().',
        'writebarcode' => 'Use a <barcode> element: see docs/css-support.md.',
        'writecell' => 'Use HTML and CSS with WriteHTML().',
        'writefixedposhtml' => 'Positioning is not supported yet.',
        'writehtmlcell' => 'Use HTML and CSS with WriteHTML().',
    ];

    private const string PAGE_BREAK = '<div style="display:block!important;break-before:page!important;'
        .'height:0!important;margin:0!important;padding:0!important;border:0!important"></div>';

    /** Elements that show nothing by themselves */
    private const array UNSEEN_TAGS = ['html', 'head', 'body', 'meta', 'link', 'base'];

    private const array BARCODE_ATTRIBUTES = ['type', 'value', 'error', 'text', 'alt', 'id', 'class', 'style', 'title', 'lang', 'dir', 'hidden'];

    /**
     * For the boxes around headers and footers: no selector of the document's names their elements,
     * and "all" takes away what "*" and the like would give them.
     */
    private const string BOX = 'all:unset!important;';

    /** Bytes of HTML and CSS that may be written; an image in a data: URL counts too */
    private const int MAX_WRITTEN = 48 * 1024 * 1024;

    private const int MAX_TEXT_BAND = 64 * 1024;

    private const int MAX_HTML_BAND = 8 * 1024 * 1024;

    private const int MAX_DATE_FORMAT = 64;

    /** Bytes of the attributes of one <barcode>, whose value holds far less */
    private const int MAX_BARCODE_ATTRIBUTES = 64 * 1024;

    /** Bytes that the dates of one header or footer may add up to */
    private const int MAX_DATES = 64 * 1024;

    /**
     * What follows a tag name, up to the ">". Like every pattern below it ends at the end of the
     * input too: a match that failed there would be tried again from each "<", in quadratic time.
     */
    private const string ATTRIBUTES = '(?:[^>=]++|=\s*+(?:"[^"]*+(?:"|\z)|\'[^\']*+(?:\'|\z))?+)*+(?:>|\z)';

    private const string COMMENT = '<!--(?:-?>|(?:[^-]++|-(?!-!?>))*+(?:--!?>|\z))';

    /** A tag that really ends: its quotes are closed and a ">" follows them */
    private const string CLOSED_TAG = '~\A<(?:[^>=]++|=\s*+(?:"[^"]*+"|\'[^\']*+\'|(?![\s"\'])))*+>~';

    /**
     * Comments, doctypes, elements whose content is text, and tags. Attributes are consumed with
     * their tag, so that nothing written inside one is taken for markup.
     */
    private const string MARKUP = '~'.self::COMMENT
        .'|<[!?][^>]*+(?:>|\z)'
        // As a whole: inside, "<style/>" and "<title/>" close themselves, unlike in HTML.
        .'|<(?<foreign>svg|math)(?=[\s/>])'.self::ATTRIBUTES.'(?<!/>)'
        .'(?:[^<]++|<(?!/\k<foreign>[\s/>]))*+(?<last></\k<foreign>'.self::ATTRIBUTES.')?+'
        .'|<(?<raw>style|script|textarea|title|template|xmp|iframe|noembed|noframes)(?=[\s/>])'.self::ATTRIBUTES
        .'(?:[^<]++|<(?!/\k<raw>[\s/>]))*+(?<end></\k<raw>'.self::ATTRIBUTES.')?+'
        .'|<(?<slash>/?+)(?<name>[a-z][^\s/>]*+)(?<attributes>'.self::ATTRIBUTES.')~i';

    /** @var array<string, mixed> */
    private readonly array $config;

    /** @var string|array{string, string} */
    private readonly string|array $size;

    private readonly bool $landscape;

    /** HTML in the order written */
    private string $body = '';

    /** The style and link elements in it, for headers and footers */
    private string $styles = '';

    private int $pageBreaks = 0;

    private int $openTables = 0;

    /** What the last WriteHTML() left open, so that it would swallow what follows */
    private ?string $leftOpen = null;

    /** @var array<string, true> Warnings of the render, such as about a watermark */
    private array $renderNotes = [];

    /** @var array<string, true> Warnings of the adapter's own */
    private array $notes = [];

    private readonly Limits $limits;

    private bool $hasContent = false;

    private int $addedPages = 0;

    /** @var array{bool, string}|null true for HTML, false for the "left|center|right" form */
    private ?array $header = null;

    /** @var array{bool, string}|null */
    private ?array $footer = null;

    /** @var array<string, string> */
    private array $metadata = [];

    private string $watermarkText = '';

    /** @var array{string, string}|null source, size */
    private ?array $watermarkImage = null;

    private ?PdfResult $result = null;

    private string $resultState = '';

    /**
     * @param  mixed  $config  An array with any of: mode, format, orientation, margin_left, margin_right,
     *                         margin_top, margin_bottom, margin_header, margin_footer (millimetres),
     *                         default_font, default_font_size (points), tempDir. As in mPDF, "orientation"
     *                         applies to the default format and to a [width, height]; a named
     *                         format says it by itself, as in "A4-L".
     * @param  string|null  $baseDir  Where relative URLs in the HTML are read from; null reads no files
     */
    public function __construct(mixed $config = [], private readonly ?string $baseDir = null, ?Limits $limits = null)
    {
        $this->limits = $limits ?? new Limits();
        if (! is_array($config)) {
            throw new PapyrusException('Mpdf takes its configuration as an array, such as ["format" => "A4-L"]; the positional arguments of old mPDF versions are not supported.');
        }
        foreach (array_keys($config) as $key) {
            if (! array_key_exists($key, self::CONFIG)) {
                $hint = self::ALTERNATIVES[strtolower((string) $key)] ?? 'Supported: '.implode(', ', array_keys(self::CONFIG)).'.';
                throw new PapyrusException("Mpdf: the configuration key \"$key\" is not supported. $hint");
            }
        }
        $named = array_key_exists('format', $config);
        $turned = array_key_exists('orientation', $config);
        $config += self::CONFIG;
        if (! in_array(is_string($config['mode']) ? strtolower($config['mode']) : null, ['', 'utf-8', 'utf8'], true)) {
            throw new PapyrusException('Mpdf: only the mode "utf-8" is supported; text is always read as UTF-8 and fonts are embedded.');
        }
        foreach (['margin_left', 'margin_right', 'margin_top', 'margin_bottom', 'margin_header', 'margin_footer', 'default_font_size'] as $key) {
            $value = $config[$key];
            if (! is_numeric($value) || ! is_finite((float) $value) || (float) $value < 0 || (float) $value > 10000) {
                throw new PapyrusException("Mpdf: \"$key\" must be a number from 0 to 10000.");
            }
            $config[$key] = (float) $value;
        }
        $font = $config['default_font'];
        if (! is_string($font) || preg_match('/^[A-Za-z0-9 _-]*$/D', $font) !== 1) {
            throw new PapyrusException('Mpdf: "default_font" must be the name of a font family.');
        }
        $orientation = is_string($config['orientation']) ? strtoupper($config['orientation']) : '';
        if (! in_array($orientation, ['P', 'L', 'PORTRAIT', 'LANDSCAPE', ''], true)) {
            throw new PapyrusException('Mpdf: "orientation" must be "P" or "L".');
        }
        $landscape = str_starts_with($orientation, 'L');
        $format = $config['format'];
        if (is_string($format)) {
            if ($named) {
                // mPDF documents "orientation" as ignored beside a named format; either guess would surprise.
                if ($landscape && ! str_ends_with(strtoupper($format), '-L')) {
                    throw new PapyrusException("Mpdf: \"orientation\" does not apply to a named format; write \"$format-L\".");
                }
                $suffix = str_ends_with(strtoupper($format), '-L');
                if ($turned && $suffix && $orientation !== '' && ! $landscape) {
                    $this->notes['Ignored "orientation": the format ends in "-L", which is landscape'] = true;
                }
                $landscape = $suffix;
            }
            $this->size = preg_replace('/-[LP]$/iD', '', $format) ?? $format;
        } elseif (is_array($format) && array_is_list($format) && count($format) === 2 && is_numeric($format[0]) && is_numeric($format[1])) {
            $this->size = [sprintf('%.4Fmm', $format[0]), sprintf('%.4Fmm', $format[1])];
        } else {
            throw new PapyrusException('Mpdf: "format" must be a name such as "A4" or "A4-L", or [width, height] in millimetres.');
        }
        $this->landscape = $landscape;
        $this->config = $config;
        // Fails here, not in Output(), for a wrong size, margin or folder.
        $this->page(new Document('', $baseDir));
    }

    /**
     * Adds HTML. With HTMLParserMode::HEADER_CSS the string is CSS, or HTML of which only the
     * style and link elements are used.
     */
    public function WriteHTML(string $html, int $mode = HTMLParserMode::DEFAULT_MODE, bool $init = true, bool $close = true): void
    {
        if ($mode !== HTMLParserMode::DEFAULT_MODE && $mode !== HTMLParserMode::HEADER_CSS && $mode !== HTMLParserMode::HTML_BODY) {
            throw new PapyrusException("Mpdf::WriteHTML(): mode $mode is not supported; use HTMLParserMode::DEFAULT_MODE, HEADER_CSS or HTML_BODY.");
        }
        $this->bounded(fn () => $this->write($html, $mode === HTMLParserMode::HEADER_CSS));
        $this->result = null;
    }

    /**
     * Starts a new page. The orientation may only repeat that of the document, and the other
     * arguments mPDF has must be left empty.
     */
    public function AddPage(?string $orientation = '', mixed ...$others): void
    {
        $wanted = strtoupper((string) $orientation);
        if ($wanted !== '' && ! in_array($wanted, $this->landscape ? ['L', 'LANDSCAPE'] : ['P', 'PORTRAIT'], true)) {
            throw new PapyrusException('Mpdf::AddPage(): all pages of a document have one size and orientation. For other pages use Papyrus\Document::append().');
        }
        foreach ($others as $value) {
            if ($value !== '' && $value !== null) {
                throw new PapyrusException('Mpdf::AddPage(): only the orientation is supported. For page margins use a CSS @page rule.');
            }
        }
        $this->bounded(function (): void {
            $this->checkPlace('AddPage', $this->openTables, $this->leftOpen);
            $this->countPageBreak();
            Budget::need(strlen($this->body) + strlen(self::PAGE_BREAK));
            $this->body .= self::PAGE_BREAK;
        });
        $this->addedPages++;
        $this->result = null;
    }

    /**
     * A header in the form "left|center|right", or one string, which stands at the right.
     * {PAGENO}, {nb}, {nbpg} and {DATE format} are replaced.
     */
    public function SetHeader(mixed $content = '', string $side = '', bool $write = false): void
    {
        $this->header = $this->band('SetHeader', false, $content, $side, $this->header, $write);
        $this->result = null;
    }

    /** See SetHeader(). */
    public function SetFooter(mixed $content = '', string $side = ''): void
    {
        $this->footer = $this->band('SetFooter', false, $content, $side, $this->footer, null);
        $this->result = null;
    }

    public function SetHTMLHeader(mixed $html = '', string $side = '', bool $write = false): void
    {
        $this->header = $this->band('SetHTMLHeader', true, $html, $side, $this->header, $write);
        $this->result = null;
    }

    public function SetHTMLFooter(mixed $html = '', string $side = ''): void
    {
        $this->footer = $this->band('SetHTMLFooter', true, $html, $side, $this->footer, null);
        $this->result = null;
    }

    public function SetTitle(string $title): void
    {
        $this->describe('title', $title);
    }

    public function SetAuthor(string $author): void
    {
        $this->describe('author', $author);
    }

    public function SetSubject(string $subject): void
    {
        $this->describe('subject', $subject);
    }

    public function SetKeywords(string $keywords): void
    {
        $this->describe('keywords', $keywords);
    }

    /**
     * Drawn only if $showWatermarkText is true. An empty text removes it. An opacity given here is
     * put in $watermarkTextAlpha.
     *
     * @param  mixed  $text  A string; the WatermarkText objects of mPDF are not supported
     */
    public function SetWatermarkText(mixed $text = '', ?float $alpha = -1): void
    {
        $text ??= '';
        if (! is_string($text)) {
            throw new PapyrusException('Mpdf::SetWatermarkText(): the text may be only a string; set $watermarkTextAlpha, $watermarkAngle and $watermark_font for its look.');
        }
        $alpha = $alpha === null || $alpha === -1.0 ? null : self::opacity('SetWatermarkText', $alpha);
        if ($text !== '') {
            $text = $this->utf8($text);
            (new Document(''))->watermark($text);
        }
        $this->watermarkText = $text;
        $this->watermarkTextAlpha = $alpha ?? $this->watermarkTextAlpha;
        $this->result = null;
    }

    /**
     * A PNG or JPEG file, drawn only if $showWatermarkImage is true. A relative path starts from
     * the working directory, as in Document::watermarkImage(). An opacity given here is put in
     * $watermarkImageAlpha.
     *
     * @param  mixed  $src  The path; the WatermarkImage objects of mPDF are not supported
     * @param  mixed  $size  "D" for the image's own size at 96 dpi, "P" to fit the page
     * @param  mixed  $position  Only "P", the middle of the page
     */
    public function SetWatermarkImage(mixed $src, ?float $alpha = -1, mixed $size = 'D', mixed $position = 'P'): void
    {
        if (! is_string($src)) {
            throw new PapyrusException('Mpdf::SetWatermarkImage(): the image may be only the path of a file.');
        }
        if (! in_array($size, ['D', 'P'], true) || $position !== 'P') {
            throw new PapyrusException('Mpdf::SetWatermarkImage(): the size may be "D" or "P" and the position "P". For another width use Papyrus\Document::watermarkImage().');
        }
        $alpha = $alpha === null || $alpha === -1.0 ? null : self::opacity('SetWatermarkImage', $alpha);
        // Refuses URLs and unreadable files before anything else looks at the path.
        (new Document(''))->watermarkImage($src);
        $this->watermarkImage = [$src, $size];
        $this->watermarkImageAlpha = $alpha ?? $this->watermarkImageAlpha;
        $this->result = null;
    }

    /**
     * @param  string|null  $name  File name, or for "F" the path; "doc.pdf" if empty
     * @param  string|null  $dest  "I" shows in the browser (the default, with a name too), "D"
     *                             downloads, "F" saves to a file, "S" returns the bytes
     * @return string|null the PDF for "S", otherwise null
     */
    public function Output(?string $name = '', ?string $dest = ''): ?string
    {
        $name ??= '';
        $dest = $dest === null || $dest === '' ? Destination::INLINE : strtoupper($dest);
        if (! in_array($dest, ['I', 'D', 'F', 'S'], true)) {
            throw new PapyrusException("Mpdf::Output(): unknown destination; use \"I\", \"D\", \"F\" or \"S\".");
        }
        if ($dest === 'S') {
            return $this->result()->bytes();
        }
        $name = $name === '' ? 'doc.pdf' : $name;
        if (preg_match('/[\x00-\x1F\x7F]/', $name) === 1) {
            throw new PapyrusException('Mpdf::Output(): the file name holds control characters.');
        }
        if ($dest === 'F') {
            // No "phar://", "php://" and the like, and no UNC path, which would reach another machine.
            if (preg_match('~^(?:[a-z][a-z0-9+.-]+:|[\\\\/]{2})~i', $name) === 1) {
                throw new PapyrusException('Mpdf::Output(): a file can only be written to a local path.');
            }
            $this->result()->save($name);

            return null;
        }
        $this->send($name, $dest === 'D' ? 'attachment' : 'inline');

        return null;
    }

    /** Pages of the document; renders it if needed. Not part of mPDF. */
    public function pageCount(): int
    {
        return $this->result()->pageCount();
    }

    /**
     * What Papyrus ignored; renders the document if needed. Not part of mPDF.
     *
     * @return list<string>
     */
    public function warnings(): array
    {
        $warnings = $this->result()->warnings();

        return [...array_keys($this->notes + $this->renderNotes), ...$warnings];
    }

    /** @param array<mixed> $arguments */
    public function __call(string $method, array $arguments): never
    {
        self::unsupported("method $method()", $method);
    }

    public function __get(string $name): never
    {
        self::unsupported("property \$$name", $name);
    }

    public function __set(string $name, mixed $value): void
    {
        self::unsupported("property \$$name", $name);
    }

    private static function unsupported(string $what, string $name): never
    {
        $hint = self::ALTERNATIVES[strtolower($name)] ?? 'See docs/migrating-from-mpdf.md.';

        throw new PapyrusException("Mpdf: the $what is not supported. $hint");
    }

    private function describe(string $field, string $value): void
    {
        $this->metadata[$field] = $this->utf8($value);
        $this->result = null;
    }

    /**
     * @param  array{bool, string}|null  $old
     * @param  bool|null  $write  null for a footer
     * @return array{bool, string}|null
     */
    private function band(string $method, bool $isHtml, mixed $content, string $side, ?array $old, ?bool $write): ?array
    {
        // mPDF documents null and an empty array as ways to clear, beside the empty string.
        $content = $content === [] ? '' : $content;
        if ($content !== null && ! is_string($content)) {
            throw new PapyrusException("Mpdf::$method(): only a string is supported; arrays and header objects are not. Use SetHTMLHeader() or SetHTMLFooter() for a layout of your own.");
        }
        if (! in_array(strtoupper($side), ['', 'O', 'BLANK'], true)) {
            throw new PapyrusException("Mpdf::$method(): separate headers and footers for even pages are not supported.");
        }
        $content = (string) $content;
        $max = $isHtml ? self::MAX_HTML_BAND : self::MAX_TEXT_BAND;
        if (strlen($content) > $max) {
            throw new PapyrusException("Mpdf::$method(): the text is longer than $max bytes.");
        }
        $content = $this->utf8($content);
        if (preg_match('/\{DATE [^{}]{'.(self::MAX_DATE_FORMAT + 1).',}+\}/', $content) === 1) {
            throw new PapyrusException("Mpdf::$method(): a {DATE} format is longer than ".self::MAX_DATE_FORMAT.' bytes.');
        }
        if ($isHtml) {
            $this->bounded(function () use (&$content, $method): void {
                Budget::need(4 * strlen($content));
                $content = self::scan(self::uncomment($content), function (array $match) use ($method): string {
                    $this->checkMpdfMarkup($match, $method);
                    if (strtolower($match['name'] ?? '') === 'pagebreak') {
                        throw new PapyrusException("Mpdf::$method(): a header or footer cannot hold <pagebreak>.");
                    }

                    return self::closeBarcode($match);
                });
            });
        }
        if (str_contains($content, '{colsum') || str_contains($content, '{iteration ')) {
            throw new PapyrusException("Mpdf::$method(): {colsum} and {iteration} are not supported.");
        }
        if (! $isHtml && ! in_array(substr_count($content, '|'), [0, 2], true)) {
            throw new PapyrusException("Mpdf::$method(): write the text as \"left|center|right\", or without any \"|\".");
        }
        $new = $content === '' ? null : [$isHtml, $content];
        // A header is printed when its page starts, a footer when it ends.
        $late = $this->hasContent || $this->addedPages > ($write === false ? 0 : 1);
        if ($late && $new !== $old) {
            throw new PapyrusException("Mpdf::$method(): every page has the same header and footer, so set them before the first WriteHTML() or AddPage().");
        }

        return $new;
    }

    /**
     * Preprocessing runs before Document's limits apply, so it has its own.
     *
     * @param  \Closure(): mixed  $work
     */
    private function bounded(\Closure $work): mixed
    {
        return Budget::run($this->limits->maxSeconds, $work);
    }

    private function write(string $html, bool $isCss): void
    {
        $this->checkSize(strlen($html));
        // The text, the copies that the patterns make, and the longer collected string.
        Budget::need(4 * strlen($html) + strlen($this->body) + strlen($this->styles));
        $html = self::uncomment($this->utf8($html));
        if ($isCss) {
            // CSS may mention "<style>" in a comment or a string: only markup starts with "<".
            $styles = str_starts_with(ltrim($html), '<') ? self::stylesIn($html) : '';
            $html = $styles !== '' ? $styles : '<style>'.str_ireplace('</style', '<\/style', $html).'</style>';
            $styles = $html;
            $this->checkPlace('WriteHTML', 0, $this->leftOpen);
        } else {
            [$html, $openTables, $leftOpen, $seen] = $this->translate($html);
            $styles = self::stylesIn($html);
        }
        $this->checkSize(strlen($html));
        $this->body .= $html;
        $this->styles .= $styles;
        if (! $isCss) {
            [$this->openTables, $this->leftOpen] = [$openTables, $leftOpen];
            $this->hasContent = $this->hasContent || $seen;
        }
    }

    /** Refuses what would be lost or moved without notice where the next HTML lands. */
    private function checkPlace(string $method, int $openTables, ?string $leftOpen): void
    {
        if ($leftOpen !== null) {
            throw new PapyrusException("Mpdf::$method(): an earlier WriteHTML() left $leftOpen open, which would swallow what follows. Close it in the same call.");
        }
        if ($openTables > 0) {
            throw self::insideTable("$method()");
        }
    }

    private static function insideTable(string $call): PapyrusException
    {
        return new PapyrusException("Mpdf::$call: a page cannot be broken inside an open table. Close the table first, or use CSS \"break-before: page\" on a row.");
    }

    private static function isClosed(string $tag): bool
    {
        return preg_match(self::CLOSED_TAG, $tag) === 1;
    }

    private function checkSize(int $added): void
    {
        if (strlen($this->body) + $added > self::MAX_WRITTEN) {
            throw new PapyrusException('Mpdf::WriteHTML(): more than '.self::MAX_WRITTEN.' bytes were written.');
        }
    }

    private function countPageBreak(): void
    {
        if (++$this->pageBreaks > $this->limits->maxPages) {
            throw new PapyrusException("Mpdf: more than {$this->limits->maxPages} page breaks (Limits::\$maxPages).");
        }
    }

    /**
     * Calls $visit for each comment, raw text element and tag, and puts what it returns in place.
     *
     * @param  \Closure(array<int|string, string>): string  $visit
     */
    private static function scan(string $html, \Closure $visit): string
    {
        $result = preg_replace_callback(self::MARKUP, static function (array $match) use ($visit): string {
            Budget::check();

            return $visit($match);
        }, $html);

        return $result ?? throw new PapyrusException('Mpdf: the HTML could not be read.');
    }

    /** @param array<int|string, string> $match */
    private function checkMpdfMarkup(array $match, string $method): void
    {
        $tag = strtolower($match['name'] ?? '');
        if (in_array($tag, self::MPDF_TAGS, true)) {
            throw new PapyrusException("Mpdf::$method(): the mPDF tag <$tag> is not supported. See docs/migrating-from-mpdf.md.");
        }
        if (($tag === 'table' || $tag === 'img') && $match['slash'] === '') {
            $this->noteAttributes($tag, $match['attributes']);
        }
        if ($tag !== 'barcode' || ($match['slash'] ?? '') !== '') {
            return;
        }
        if (strlen($match['attributes'] ?? '') > self::MAX_BARCODE_ATTRIBUTES) {
            throw new PapyrusException("Mpdf::$method(): the attributes of a <barcode> are longer than ".self::MAX_BARCODE_ATTRIBUTES.' bytes.');
        }
        preg_match_all('~([^\s/>=]++)(?:\s*+=\s*+(?:"[^"]*+"?|\'[^\']*+\'?|[^\s>]++))?~', $match['attributes'] ?? '', $found);
        foreach (array_map(strtolower(...), $found[1]) as $attribute) {
            if ($attribute === 'code') {
                throw new PapyrusException("Mpdf::$method(): write <barcode type=\"qr\" value=\"...\"></barcode>; the attribute \"code\" of mPDF is not supported.");
            }
            if (! in_array($attribute, self::BARCODE_ATTRIBUTES, true) && count($this->notes) < 20) {
                $this->notes['Ignored the <barcode> attribute "'.mb_strcut(mb_scrub($attribute, 'UTF-8'), 0, 30, 'UTF-8').'"; size it with CSS width and height'] = true;
            }
        }
    }

    /** Attributes of mPDF's own that change the look of a table or image; HTML has no such ones. */
    private function noteAttributes(string $tag, string $attributes): void
    {
        if (preg_match('~autosize|rotate|repeat_header~i', $attributes) !== 1) {
            return;
        }
        // Without the values, so that a word in one is not taken for an attribute.
        $names = (string) preg_replace('~=\s*+(?:"[^"]*+"?|\'[^\']*+\'?|[^\s>]++)~', ' ', $attributes);
        foreach (['autosize', 'rotate', 'repeat_header'] as $name) {
            if (preg_match('~(?<![^\s/])'.$name.'(?![^\s/>])~i', $names) === 1) {
                $this->notes["Ignored the mPDF attribute \"$name\" of <$tag>"] = true;
            }
        }
    }

    /**
     * mPDF reads what stands in "<!--mpdf ... mpdf-->", which hides its tags from browsers.
     */
    private static function uncomment(string $html): string
    {
        if (! str_contains($html, '<!--mpdf')) {
            return $html;
        }

        return self::scan($html, static fn (array $match): string => strlen($match[0]) >= 15
            && str_starts_with($match[0], '<!--mpdf') && str_ends_with($match[0], 'mpdf-->')
            ? trim(substr($match[0], 8, -7)) : $match[0]);
    }

    /**
     * mPDF's <barcode /> has no content, but the HTML parser ignores the "/" and would put what
     * follows inside it. A "</barcode>" that the document has itself is then ignored.
     *
     * @param  array<int|string, string>  $match
     */
    private static function closeBarcode(array $match): string
    {
        $opens = strtolower($match['name'] ?? '') === 'barcode' && $match['slash'] === '' && self::isClosed($match[0]);

        return $opens ? $match[0].'</barcode>' : $match[0];
    }

    /**
     * mPDF's own markup: a plain <pagebreak> is translated, the rest is refused.
     *
     * @return array{string, int, string|null, bool} the HTML, the tables and anything else left open, and whether anything shows
     */
    private function translate(string $html): array
    {
        $tables = $this->openTables;
        $open = null;
        $this->checkPlace('WriteHTML', 0, $this->leftOpen);
        $result = self::scan($html, function (array $match) use (&$tables, &$open): string {
            $this->checkMpdfMarkup($match, 'WriteHTML');
            $raw = strtolower($match['raw'] ?? '');
            $name = strtolower($match['name'] ?? '');
            $slash = $match['slash'] ?? '';
            $foreign = strtolower($match['foreign'] ?? '');
            if ($raw !== '' || $foreign !== '') {
                $last = $raw !== '' ? $match['end'] ?? '' : $match['last'] ?? '';
                $open = self::isClosed($match[0]) && self::isClosed($last) ? $open : '<'.($raw ?: $foreign).'>';
            } elseif (str_starts_with($match[0], '<!--')) {
                $open = preg_match('/--!?>$/D', $match[0]) === 1 ? $open : 'a comment';
            } elseif (str_starts_with($match[0], '<!') || str_starts_with($match[0], '<?')) {
                // These end at the first ">", quoted or not.
                $open = str_ends_with($match[0], '>') ? $open : 'a tag';
            } elseif (! self::isClosed($match[0])) {
                $open = 'a tag';
            }
            if ($name === 'table') {
                $tables = max(0, $tables + ($slash === '' ? 1 : -1));
            }
            if ($name !== 'pagebreak') {
                return self::closeBarcode($match);
            }
            if ($slash !== '') {
                return '';
            }
            if (trim($match['attributes'] ?? '', " \t\r\n\f/>") !== '') {
                throw new PapyrusException('Mpdf::WriteHTML(): attributes of <pagebreak> are not supported. For page margins use a CSS @page rule.');
            }
            if ($tables > 0) {
                throw self::insideTable('WriteHTML(): <pagebreak>');
            }
            $this->countPageBreak();

            return self::PAGE_BREAK;
        });
        // Left as text rather than refused: the text may be a customer's name.
        $text = self::scan($result, static function (array $match): string {
            // The page break is a box, and boxes count as content.
            return $match[0] === self::PAGE_BREAK ? 'x' : ' ';
        });
        $kinds = [
            '{PAGENO}' => '\{PAGENO\}', '{nb}' => '\{nbp?g?\}', '{DATE}' => '\{DATE [^{}<>]*+\}', '{colsum}' => '\{colsum\d*+\}',
        ];
        foreach ($kinds as $kind => $pattern) {
            if (preg_match("/$pattern/", $text) === 1) {
                $this->notes["$kind is only replaced in headers and footers, if at all; in the body it was left as text"] = true;
            }
        }
        $shown = self::scan($result, static function (array $match): string {
            $unseen = in_array(strtolower($match['raw'] ?? ''), ['style', 'script', 'title', 'template'], true)
                || in_array(strtolower($match['name'] ?? ''), self::UNSEEN_TAGS, true)
                || str_starts_with($match[0], '<!') || str_starts_with($match[0], '<?');

            return $unseen ? '' : $match[0];
        });

        return [$result, $tables, $open, trim($shown) !== ''];
    }

    /** The style and link elements, each closed, so that they can be repeated elsewhere. */
    private static function stylesIn(string $html): string
    {
        $styles = '';
        self::scan($html, static function (array $match) use (&$styles): string {
            // A tag that never ends is dropped by the parser, and here it would swallow what follows.
            if (strtolower($match['raw'] ?? '') === 'style' && self::isClosed($match[0])) {
                $end = $match['end'] ?? '';
                $styles .= self::isClosed($end) ? $match[0] : substr($match[0], 0, strlen($match[0]) - strlen($end)).'</style>';
            } elseif (strtolower($match['name'] ?? '') === 'link' && $match['slash'] === '' && self::isClosed($match[0])) {
                $styles .= $match[0];
            }

            return $match[0];
        });

        return $styles;
    }

    private function utf8(string $text): string
    {
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }
        $encoding = match (substr($text, 0, 2)) {
            "\xFF\xFE" => 'UTF-16LE',
            "\xFE\xFF" => 'UTF-16BE',
            default => null,
        };
        if ($encoding !== null) {
            return mb_convert_encoding(substr($text, 2), 'UTF-8', $encoding);
        }
        if (! mb_check_encoding($text, 'UTF-8')) {
            $this->notes['Some input is not UTF-8, such as Latin-1: those bytes are shown as U+FFFD'] = true;
        }

        return $text;
    }

    private static function opacity(string $method, float $alpha): float
    {
        return $alpha > 0 && $alpha <= 1 ? $alpha : throw new PapyrusException("Mpdf::$method(): the opacity must be above 0 and at most 1.");
    }

    private function page(Document $document): Document
    {
        $margin = [];
        foreach (['margin_top', 'margin_right', 'margin_bottom', 'margin_left'] as $key) {
            $margin[] = sprintf('%.4Fmm', $this->config[$key]);
        }

        return $document->page($this->size, $margin, $this->landscape);
    }

    private function result(): PdfResult
    {
        // The watermark properties are public, so they are compared rather than watched.
        $state = serialize([$this->showWatermarkText, $this->showWatermarkImage, $this->watermarkTextAlpha,
            $this->watermarkImageAlpha, $this->watermarkAngle, $this->watermark_font, $this->watermarkImgBehind]);
        if ($this->result === null || $state !== $this->resultState) {
            $document = null;
            $this->bounded(function () use (&$document): void {
                $document = $this->document();
            });
            $this->result = ($document ?? throw new \LogicException())->render();
            $this->resultState = $state;
        }

        return $this->result;
    }

    private function document(): Document
    {
        $size = $this->config['default_font_size'];
        $family = $this->config['default_font'];
        $defaults = '<style>body{font-size:'.sprintf('%.2F', $size > 0 ? $size : 11).'pt'
            .($family === '' ? '' : ";font-family:\"$family\"").'}</style>';
        $this->renderNotes = [];
        Budget::need(strlen($this->body) + 3 * strlen($this->styles));
        $document = $this->page(new Document('<!DOCTYPE html>'.$defaults.$this->body, $this->baseDir));
        $document->limits($this->limits);
        foreach ($this->metadata as $field => $value) {
            $document->$field($value);
        }

        // Headers have a small type of their own unless the caller chose a size.
        $styles = ($size > 0 ? '<style>html>body{font-size:'.sprintf('%.2F', $size).'pt}</style>' : '')
            .($family === '' ? '' : "<style>html>body{font-family:\"$family\"}</style>")
            .$this->styles;
        // Nor may the document's rules for html and body move the boxes.
        $styles .= '<style>html,body{margin:0!important;padding:0!important;border:0!important;width:auto!important;'
            .'height:auto!important;min-height:0!important;max-height:none!important}</style>';
        if ($this->header !== null) {
            $document->header('<!DOCTYPE html>'.$styles.$this->headerBox($this->content($this->header, 'bottom')));
        }
        if ($this->footer !== null) {
            $document->footer('<!DOCTYPE html>'.$styles.$this->footerBox($this->content($this->footer, 'top')));
        }
        if ($this->showWatermarkText && $this->watermarkText !== '') {
            $document->watermark(
                $this->watermarkText,
                opacity: self::opacity('SetWatermarkText', $this->watermarkTextAlpha),
                angle: $this->watermarkAngle,
                color: '#000000',
                family: $this->watermark_font,
            );
        }
        if ($this->showWatermarkImage && $this->watermarkImage !== null) {
            [$path, $fit] = $this->watermarkImage;
            $document->watermarkImage(
                $path,
                opacity: self::opacity('SetWatermarkImage', $this->watermarkImageAlpha),
                width: $this->imageWidth($path, $fit),
                behind: $this->watermarkImgBehind,
            );
        }

        return $document;
    }

    private function imageWidth(string $path, string $fit): string
    {
        $info = @getimagesize($path);
        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            throw new PapyrusException('Mpdf: the watermark image "'.basename($path).'" must be a PNG or JPEG file.');
        }
        $width = (float) $info[0];
        if ($fit === 'P') {
            [$across, $down] = $this->pageSize();
            $width = min($across, $down * $info[0] / $info[1]);
        }

        // The page in CSS pixels, to tell when the image's own size does not fit on it.
        [$pageWidth, $pageHeight] = $this->pageSize();
        if ($fit === 'D' && ($width > $pageWidth + 0.5 || $info[1] > $pageHeight + 0.5)) {
            $this->renderNotes['The watermark image is larger than the page at its own size, so it is cut off; use the size "P"'] = true;
        }

        return sprintf('%.4Fpx', $width);
    }

    /** @return array{float, float} width and height in CSS pixels */
    private function pageSize(): array
    {
        $sides = is_string($this->size) ? self::millimetres($this->size) : [(float) $this->size[0], (float) $this->size[1]];
        [$across, $down] = $this->landscape ? [$sides[1], $sides[0]] : $sides;

        return [$across * 96 / 25.4, $down * 96 / 25.4];
    }

    /** @return array{float, float} of the names that Document::page() takes */
    private static function millimetres(string $name): array
    {
        return match (strtolower(trim($name))) {
            'a3' => [297.0, 420.0], 'a5' => [148.0, 210.0], 'b4' => [250.0, 353.0], 'b5' => [176.0, 250.0],
            'letter' => [215.9, 279.4], 'legal' => [215.9, 355.6], 'ledger' => [279.4, 431.8],
            default => [210.0, 297.0],
        };
    }

    /**
     * @param  array{bool, string}  $band
     * @param  string  $line  The side of the text form's cells that faces the page content
     */
    private function content(array $band, string $line): string
    {
        [$isHtml, $content] = $band;
        $left = self::MAX_DATES;
        // Dates first, then escaping, so that a format with quotes comes out right.
        $dates = static function (string $text, bool $escape) use (&$left): string {
            return (string) preg_replace_callback('/\{DATE ([^{}]*+)\}/', static function (array $match) use (&$left, $escape): string {
                $date = date($match[1]);
                $left -= strlen($date);
                if ($left < 0) {
                    throw new PapyrusException('Mpdf: the dates of a header or footer are longer than '.self::MAX_DATES.' bytes together.');
                }

                return $escape ? htmlspecialchars($date, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $date;
            }, $text);
        };
        $numbers = ['{PAGENO}' => '{page}', '{nb}' => '{pages}', '{nbpg}' => '{pages}'];
        if ($isHtml) {
            Budget::need(3 * strlen($content));

            return strtr($dates($content, true), $numbers);
        }
        $parts = explode('|', $content);
        $parts = count($parts) === 3 ? $parts : ['', '', $content];
        $cells = '';
        foreach (['left', 'center', 'right'] as $i => $align) {
            // The text is not HTML, but "&copy;" and the like stand for their characters. Read
            // after splitting, so that "&#124;" is a "|" in the text.
            $part = html_entity_decode($parts[$i], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $part = strtr(htmlspecialchars($dates($part, false), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $numbers);
            $cells .= '<papyrus-cell style="'.self::BOX."display:table-cell!important;width:33.33%!important;text-align:$align!important;"
                ."border-$line:1px solid #000!important\">$part</papyrus-cell>";
        }

        return '<papyrus-line style="'.self::BOX.'display:table!important;width:100%!important;table-layout:fixed!important;'
            .'border-collapse:collapse!important;font-size:8pt!important;font-weight:bold!important;font-style:italic!important">'
            ."$cells</papyrus-line>";
    }

    /** As high as the top margin, so that the header starts margin_header below the edge of the page. */
    private function headerBox(string $content): string
    {
        return sprintf(
            '<papyrus-band style="%sdisplay:block!important;box-sizing:border-box!important;'
            .'padding-top:%.4Fmm!important;min-height:%.4Fmm!important">',
            self::BOX,
            $this->config['margin_header'],
            $this->config['margin_top'],
        ).$content.'</papyrus-band>';
    }

    /** As high as the bottom margin, with the footer ending margin_footer above the edge of the page. */
    private function footerBox(string $content): string
    {
        return sprintf(
            '<papyrus-band style="%sdisplay:table!important;width:100%%!important;height:%.4Fmm!important;'
            .'border-collapse:collapse!important"><papyrus-cell style="%sdisplay:table-cell!important;'
            .'vertical-align:bottom!important;padding-bottom:%.4Fmm!important">',
            self::BOX,
            $this->config['margin_bottom'],
            self::BOX,
            $this->config['margin_footer'],
        ).$content.'</papyrus-cell></papyrus-band>';
    }

    private function send(string $name, string $disposition): void
    {
        $bytes = $this->result()->bytes();
        $web = ! in_array(PHP_SAPI, ['cli', 'phpdbg'], true);
        // Every level: an empty buffer may lie on one that holds output.
        $levels = ob_get_status(true);
        if ($web && (headers_sent() || array_any($levels, static fn (array $level): bool => $level['buffer_used'] > 0))) {
            throw new PapyrusException('Mpdf::Output(): the PDF cannot be sent because something was already written to the response.');
        }
        if ($web) {
            $parts = explode('/', str_replace('\\', '/', mb_scrub($name, 'UTF-8')));
            $file = mb_strcut((string) end($parts), 0, 200, 'UTF-8');
            $file = in_array($file, ['', '.', '..'], true) ? 'doc.pdf' : $file;
            $plain = (string) preg_replace('/[^\x20-\x7E]|["\\\\%]/', '_', $file);
            header('Content-Type: application/pdf');
            header("Content-Disposition: $disposition; filename=\"$plain\"; filename*=UTF-8''".rawurlencode($file));
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('X-Content-Type-Options: nosniff');
            // Compression would change the length of what is sent.
            if (in_array(strtolower((string) ini_get('zlib.output_compression')), ['', '0', 'off'], true)
                && array_all($levels, static fn (array $level): bool => $level['name'] === 'default output handler')) {
                header('Content-Length: '.strlen($bytes));
            }
        }
        echo $bytes;
    }
}
