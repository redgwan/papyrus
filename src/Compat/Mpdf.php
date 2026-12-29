<?php

declare(strict_types=1);

namespace Papyrus\Compat;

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

    /**
     * What follows a tag name, up to the ">". Like every pattern below it ends at the end of the
     * input too: a match that failed there would be tried again from each "<", in quadratic time.
     */
    private const string ATTRIBUTES = '(?:[^>=]++|=\s*+(?:"[^"]*+(?:"|\z)|\'[^\']*+(?:\'|\z))?+)*+(?:>|\z)';

    private const string COMMENT = '<!--(?:[^-]++|-(?!->))*+(?:-->|\z)';

    /** Comments, style and script elements, and tags */
    private const string MARKUP = '~'.self::COMMENT
        .'|<(style|script)\b[^<>]*+>(?:[^<]++|<(?!/\1))*+(?:</\1\s*+>|\z)'
        .'|<(/?+)([a-z][a-z0-9_-]*+)(?=[\s/>])('.self::ATTRIBUTES.')~i';

    /** style and link elements */
    private const string STYLES = '~<style\b[^<>]*+>(?:[^<]++|<(?!/style))*+(?:</style\s*+>|\z)|<link\b'.self::ATTRIBUTES.'~i';

    /** @var array<string, mixed> */
    private readonly array $config;

    /** @var string|array{string, string} */
    private readonly string|array $size;

    private readonly bool $landscape;

    /** @var list<string> HTML in the order written */
    private array $chunks = [];

    /** @var list<string> The style and link elements among it, for headers and footers */
    private array $styles = [];

    private bool $hasContent = false;

    private int $addedPages = 0;

    /** @var array{bool, string}|null true for HTML, false for the "left|center|right" form */
    private ?array $header = null;

    /** @var array{bool, string}|null */
    private ?array $footer = null;

    /** @var array<string, string> */
    private array $metadata = [];

    private string $watermarkText = '';

    private ?float $textAlpha = null;

    /** @var array{string, float|null, string}|null source, opacity, size */
    private ?array $watermarkImage = null;

    private ?PdfResult $result = null;

    private string $resultState = '';

    /**
     * @param  mixed  $config  An array with any of: mode, format, orientation, margin_left, margin_right,
     *                         margin_top, margin_bottom, margin_header, margin_footer (millimetres),
     *                         default_font, default_font_size (points), tempDir
     * @param  string|null  $baseDir  Where relative URLs in the HTML are read from; null reads no files
     */
    public function __construct(mixed $config = [], private readonly ?string $baseDir = null, private readonly ?Limits $limits = null)
    {
        if (! is_array($config)) {
            throw new PapyrusException('Mpdf takes its configuration as an array, such as ["format" => "A4-L"]; the positional arguments of old mPDF versions are not supported.');
        }
        foreach (array_keys($config) as $key) {
            if (! array_key_exists($key, self::CONFIG)) {
                $hint = self::ALTERNATIVES[strtolower((string) $key)] ?? 'Supported: '.implode(', ', array_keys(self::CONFIG)).'.';
                throw new PapyrusException("Mpdf: the configuration key \"$key\" is not supported. $hint");
            }
        }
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
            // mPDF documents "orientation" as ignored beside a named format; either guess would surprise.
            if ($landscape && ! str_ends_with(strtoupper($format), '-L')) {
                throw new PapyrusException("Mpdf: \"orientation\" does not apply to a named format; write \"$format-L\".");
            }
            $landscape = str_ends_with(strtoupper($format), '-L');
            $this->size = $landscape ? substr($format, 0, -2) : $format;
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
        $html = self::utf8($html);
        if ($mode === HTMLParserMode::HEADER_CSS) {
            $styles = preg_match('~<(?:style|link)\b~i', $html) === 1
                ? self::stylesIn($html)
                : ['<style>'.str_ireplace('</style', '<\/style', $html).'</style>'];
            array_push($this->styles, ...$styles);
            array_push($this->chunks, ...$styles);
        } elseif ($mode === HTMLParserMode::DEFAULT_MODE || $mode === HTMLParserMode::HTML_BODY) {
            $html = $this->translate($html);
            array_push($this->styles, ...self::stylesIn($html));
            $this->chunks[] = $html;
            $this->hasContent = $this->hasContent || trim($html) !== '';
        } else {
            throw new PapyrusException("Mpdf::WriteHTML(): mode $mode is not supported; use HTMLParserMode::DEFAULT_MODE, HEADER_CSS or HTML_BODY.");
        }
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
        $this->chunks[] = self::PAGE_BREAK;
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

    /** Drawn only if $showWatermarkText is true. An empty text removes it. */
    public function SetWatermarkText(string $text = '', float $alpha = -1): void
    {
        $alpha = $alpha === -1.0 ? null : self::opacity('SetWatermarkText', $alpha);
        if ($text !== '') {
            (new Document(''))->watermark($text);
        }
        [$this->watermarkText, $this->textAlpha] = [$text, $alpha];
        $this->result = null;
    }

    /**
     * A PNG or JPEG file, drawn only if $showWatermarkImage is true. A relative path starts from
     * the working directory, as in Document::watermarkImage().
     *
     * @param  mixed  $size  "D" for the image's own size at 96 dpi, "P" to fit the page
     * @param  mixed  $position  Only "P", the middle of the page
     */
    public function SetWatermarkImage(string $src, float $alpha = -1, mixed $size = 'D', mixed $position = 'P'): void
    {
        if (! in_array($size, ['D', 'P'], true) || $position !== 'P') {
            throw new PapyrusException('Mpdf::SetWatermarkImage(): the size may be "D" or "P" and the position "P". For another width use Papyrus\Document::watermarkImage().');
        }
        $alpha = $alpha === -1.0 ? null : self::opacity('SetWatermarkImage', $alpha);
        // Refuses URLs and unreadable files before anything else looks at the path.
        (new Document(''))->watermarkImage($src);
        $this->watermarkImage = [$src, $alpha, $size];
        $this->result = null;
    }

    /**
     * @param  string  $name  File name, or for "F" the path; "doc.pdf" if empty
     * @param  string  $dest  "I" shows in the browser (the default), "D" downloads, "F" saves to a
     *                        file, "S" returns the bytes
     * @return string|null the PDF for "S", otherwise null
     */
    public function Output(string $name = '', string $dest = ''): ?string
    {
        $dest = $dest === '' ? Destination::INLINE : strtoupper($dest);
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
        return $this->result()->warnings();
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
        $this->metadata[$field] = self::utf8($value);
        $this->result = null;
    }

    /**
     * @param  array{bool, string}|null  $old
     * @param  bool|null  $write  null for a footer
     * @return array{bool, string}|null
     */
    private function band(string $method, bool $isHtml, mixed $content, string $side, ?array $old, ?bool $write): ?array
    {
        if ($content !== null && ! is_string($content)) {
            throw new PapyrusException("Mpdf::$method(): only a string is supported; arrays and header objects are not. Use SetHTMLHeader() or SetHTMLFooter() for a layout of your own.");
        }
        if (! in_array(strtoupper($side), ['', 'O', 'BLANK'], true)) {
            throw new PapyrusException("Mpdf::$method(): separate headers and footers for even pages are not supported.");
        }
        $content = self::utf8((string) $content);
        if (str_contains($content, '{colsum') || str_contains($content, '{iteration ')) {
            throw new PapyrusException("Mpdf::$method(): {colsum} and {iteration} are not supported.");
        }
        if (! $isHtml && ! in_array(substr_count($content, '|'), [0, 2], true)) {
            throw new PapyrusException("Mpdf::$method(): write the text as \"left|center|right\", or without any \"|\".");
        }
        $new = $content === '' ? null : [$isHtml, $content];
        // A header is printed when its page starts, a footer when it ends.
        $late = $this->hasContent || ($write === null ? $this->addedPages > 1 : ! $write && $this->addedPages > 0);
        if ($late && $new !== $old) {
            throw new PapyrusException("Mpdf::$method(): every page has the same header and footer, so set them before the first WriteHTML() or AddPage().");
        }

        return $new;
    }

    /** mPDF's own markup: a plain <pagebreak> is translated, the rest is refused. */
    private function translate(string $html): string
    {
        $result = preg_replace_callback(self::MARKUP, function (array $match): string {
            // Groups that took no part are missing at the end of the array.
            [, , $slash, $name, $attributes] = $match + ['', '', '', '', ''];
            $tag = strtolower($name);
            if ($tag === 'pagebreak') {
                if ($slash === '' && trim($attributes, " \t\r\n\f/>") !== '') {
                    throw new PapyrusException('Mpdf::WriteHTML(): attributes of <pagebreak> are not supported. For page margins use a CSS @page rule.');
                }

                return $slash === '' ? self::PAGE_BREAK : '';
            }
            if (in_array($tag, self::MPDF_TAGS, true)) {
                throw new PapyrusException("Mpdf::WriteHTML(): the mPDF tag <$tag> is not supported. See docs/migrating-from-mpdf.md.");
            }
            if ($tag === 'barcode' && preg_match('/(?<![\w-])code\s*=/i', $attributes) === 1) {
                throw new PapyrusException('Mpdf::WriteHTML(): write <barcode type="qr" value="..."></barcode>; the attribute "code" of mPDF is not supported.');
            }

            return $match[0];
        }, $html);
        $text = preg_replace(self::MARKUP, ' ', $html);
        if ($result === null || $text === null) {
            throw new PapyrusException('Mpdf::WriteHTML(): the HTML could not be read.');
        }
        if (preg_match('/\{(?:PAGENO|nb|nbpg|DATE [^{}<>]*)\}/', $text, $found) === 1) {
            throw new PapyrusException("Mpdf::WriteHTML(): {$found[0]} is only replaced in headers and footers; use SetHeader(), SetFooter() or their HTML forms.");
        }

        return $result;
    }

    /** @return list<string> */
    private static function stylesIn(string $html): array
    {
        $bare = preg_replace('~'.self::COMMENT.'~', ' ', $html);
        if ($bare === null || preg_match_all(self::STYLES, $bare, $matches) === false) {
            throw new PapyrusException('Mpdf::WriteHTML(): the HTML could not be read.');
        }

        return $matches[0];
    }

    private static function utf8(string $text): string
    {
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            return substr($text, 3);
        }
        $encoding = match (substr($text, 0, 2)) {
            "\xFF\xFE" => 'UTF-16LE',
            "\xFE\xFF" => 'UTF-16BE',
            default => null,
        };

        return $encoding === null ? $text : mb_convert_encoding(substr($text, 2), 'UTF-8', $encoding);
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
            $this->result = $this->document()->render();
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
        $document = $this->page(new Document('<!DOCTYPE html>'.$defaults.implode('', $this->chunks), $this->baseDir));
        if ($this->limits !== null) {
            $document->limits($this->limits);
        }
        foreach ($this->metadata as $field => $value) {
            $document->$field($value);
        }

        // Headers have a small type of their own unless the caller chose a size.
        $styles = ($size > 0 ? '<style>html>body{font-size:'.sprintf('%.2F', $size).'pt}</style>' : '')
            .($family === '' ? '' : "<style>html>body{font-family:\"$family\"}</style>")
            .implode('', $this->styles);
        if ($this->header !== null) {
            $document->header('<!DOCTYPE html>'.$styles.$this->headerBox($this->content($this->header, 'bottom')));
        }
        if ($this->footer !== null) {
            $document->footer('<!DOCTYPE html>'.$styles.$this->footerBox($this->content($this->footer, 'top')));
        }
        if ($this->showWatermarkText && $this->watermarkText !== '') {
            $document->watermark(
                $this->watermarkText,
                opacity: $this->textAlpha ?? self::opacity('SetWatermarkText', $this->watermarkTextAlpha),
                angle: $this->watermarkAngle,
                color: '#000000',
                family: $this->watermark_font,
            );
        }
        if ($this->showWatermarkImage && $this->watermarkImage !== null) {
            [$path, $alpha, $fit] = $this->watermarkImage;
            $document->watermarkImage(
                $path,
                opacity: $alpha ?? self::opacity('SetWatermarkImage', $this->watermarkImageAlpha),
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
            $sides = is_string($this->size) ? self::millimetres($this->size) : [(float) $this->size[0], (float) $this->size[1]];
            [$across, $down] = $this->landscape ? [$sides[1], $sides[0]] : $sides;
            $width = min($across, $down * $info[0] / $info[1]) * 96 / 25.4;
        }

        return sprintf('%.4Fpx', $width);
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
        $date = static fn (array $m): string => htmlspecialchars(date($m[1]), ENT_QUOTES, 'UTF-8');
        if (! $isHtml) {
            $content = htmlspecialchars($content, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        $content = (string) preg_replace_callback('/\{DATE ([^{}<>]*)\}/', $date, $content);
        $content = strtr($content, ['{PAGENO}' => '{page}', '{nb}' => '{pages}', '{nbpg}' => '{pages}']);
        if ($isHtml) {
            return $content;
        }
        $parts = explode('|', $content);
        $parts = count($parts) === 3 ? $parts : ['', '', $content];
        $cells = '';
        foreach (['left', 'center', 'right'] as $i => $align) {
            $cells .= "<td style=\"width:33.33%;padding:0!important;border:0!important;border-$line:0!important;"
                ."text-align:$align!important;background:none!important\">{$parts[$i]}</td>";
        }

        return '<table style="width:100%!important;table-layout:fixed!important;border-collapse:collapse!important;'
            .'margin:0!important;border:0!important;font-size:8pt;font-weight:bold;font-style:italic;'
            ."border-$line:1px solid #000!important\"><tr>$cells</tr></table>";
    }

    /** As high as the top margin, so that the header starts margin_header below the edge of the page. */
    private function headerBox(string $content): string
    {
        return sprintf(
            '<div style="display:block!important;box-sizing:border-box!important;margin:0!important;border:0!important;'
            .'padding:%.4Fmm 0 0 0!important;min-height:%.4Fmm!important">',
            $this->config['margin_header'],
            $this->config['margin_top'],
        ).$content.'</div>';
    }

    /** As high as the bottom margin, with the footer ending margin_footer above the edge of the page. */
    private function footerBox(string $content): string
    {
        return sprintf(
            '<table style="width:100%%!important;height:%.4Fmm!important;margin:0!important;border:0!important;'
            .'border-collapse:collapse!important;background:none!important"><tr><td style="vertical-align:bottom!important;'
            .'border:0!important;background:none!important;padding:0 0 %.4Fmm 0!important">',
            $this->config['margin_bottom'],
            $this->config['margin_footer'],
        ).$content.'</td></tr></table>';
    }

    private function send(string $name, string $disposition): void
    {
        $bytes = $this->result()->bytes();
        $web = ! in_array(PHP_SAPI, ['cli', 'phpdbg'], true);
        if ($web && (headers_sent() || (int) ob_get_length() > 0)) {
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
            if (in_array(strtolower((string) ini_get('zlib.output_compression')), ['', '0', 'off'], true)) {
                header('Content-Length: '.strlen($bytes));
            }
        }
        echo $bytes;
    }
}
