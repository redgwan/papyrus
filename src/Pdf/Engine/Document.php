<?php

declare(strict_types=1);

namespace Papyrus\Pdf\Engine;

use Papyrus\Budget;
use Papyrus\Pdf\Engine\Style\Orientation;
use Papyrus\Pdf\Engine\Style\PaperSize;

/**
 * High-level PDF document — primary entry point.
 *
 * Hides low-level Writer/ContentStream details: client adds pages, draws on
 * them, and emits bytes.
 *
 *   $doc = Document::new(PaperSize::A4);
 *   $page = $doc->addPage();
 *   $page->showEmbeddedText('Hello', 72, 720, $font, 12);
 *   $bytes = $doc->toBytes();
 *
 * Document is responsible for:
 *  - Creating the Writer and orchestrating its low-level API.
 *  - Registering unique fonts/images (deduplicated by identity/content hash).
 *  - Emitting Catalog + Pages tree + per-page Page object + content stream.
 *  - Cross-reference table + trailer + EOF.
 */
final class Document
{
    /** @var list<Page> */
    private array $pages = [];

    /**
     * Named destinations for internal links and bookmarks. A name that is a
     * decimal integer, such as '1', is stored under an int key, as PHP does
     * with any array key.
     *
     * @var array<array-key, array{page: Page, x: float, y: float}>
     */
    private array $namedDestinations = [];

    /**
     * Outline (bookmarks panel) entries as a flat list. Tree structure is
     * reconstructed in toBytes() based on level.
     *
     * @var list<array{level: int, title: string, page: Page, x: float, y: float, color: ?string, bold: bool, italic: bool}>
     */
    private array $outlineEntries = [];

    private string $pdfVersion = '1.7';

    /** Emit xref as XRef stream object (PDF 1.5+) instead of classic table. */
    private bool $useXrefStream = false;

    /** Pack non-stream objects into an Object Stream (PDF 1.5+). */
    private bool $useObjectStreams = false;

    /** Page count threshold for switching from flat → balanced tree. */
    private const PAGE_TREE_THRESHOLD = 32;

    /** Max children per /Pages node (PDF spec recommends ≤ 16-20). */
    private const PAGE_TREE_FANOUT = 16;

    /**
     * Build a balanced Page Tree structure.
     *
     * PDF spec §7.7.3.3 recommends a balanced /Pages tree for efficient
     * reader navigation. A flat tree (default) is acceptable, but a
     * balanced tree is noticeably faster for documents > 100 pages.
     *
     * Strategy: single intermediate level with adaptive chunk size. Up to
     * FANOUT² ≈ 256 pages fits with chunkSize=FANOUT (16); larger documents
     * use larger chunks to keep root /Kids ≤ FANOUT.
     *
     * @param  list<int>  $pageIds
     * @return array{parentOf: list<int>, rootKids: list<int>, intermediates: list<array{id: int, kids: list<int>, count: int}>}
     */
    private function buildPageTree(array $pageIds, int $rootId, Writer $writer): array
    {
        $n = count($pageIds);

        // Small documents — flat tree, root is direct parent of all pages.
        if ($n <= self::PAGE_TREE_THRESHOLD) {
            return [
                'parentOf' => array_fill(0, $n, $rootId),
                'rootKids' => $pageIds,
                'intermediates' => [],
            ];
        }

        // Adaptive chunk size — each chunk gets ~FANOUT pages but root /Kids ≤ FANOUT.
        $fanout = self::PAGE_TREE_FANOUT;
        $chunkSize = max($fanout, (int) ceil($n / $fanout));

        $parentOf = array_fill(0, $n, 0);
        $rootKids = [];
        $intermediates = [];

        $offset = 0;
        while ($offset < $n) {
            $end = min($offset + $chunkSize, $n);
            $intermediateId = $writer->reserveObject();
            for ($i = $offset; $i < $end; $i++) {
                $parentOf[$i] = $intermediateId;
            }
            $rootKids[] = $intermediateId;
            $intermediates[] = [
                'id' => $intermediateId,
                'kids' => array_slice($pageIds, $offset, $end - $offset),
                'count' => $end - $offset,
            ];
            $offset = $end;
        }

        return [
            'parentOf' => $parentOf,
            'rootKids' => $rootKids,
            'intermediates' => $intermediates,
        ];
    }

    /**
     * Metadata fields (Title, Author, Subject, Keywords, Creator, Producer).
     * Shown in the reader's "Document Properties" dialog. All optional;
     * emitted in /Info dict whenever at least one entry is set.
     *
     * @var array<string, string>
     */
    private array $metadata = [];

    /** PDF/A configuration. */
    private ?PdfAConfig $pdfA = null;

    /** Tagged PDF mode (accessibility). */
    private bool $tagged = false;

    /**
     * Open action — applied when the document is opened.
     * Modes:
     *  - 'fit-page' — zoom to fit entire page.
     *  - 'fit-width' — zoom to fit page width.
     *  - 'actual-size' — 100%.
     *  - 'xyz' (default) — explicit x/y/zoom or null = reader default.
     *
     * @var array<string, mixed>|null  Form: ['mode' => string, 'page' => int (1-based), ...].
     */
    private ?array $openAction = null;

    /**
     * Page display mode on open.
     * Values: 'use-none' (default), 'use-outlines', 'use-thumbs',
     *         'use-oc' (optional content), 'full-screen'.
     */
    private ?string $pageMode = null;

    /**
     * Page layout mode.
     * Values: 'single-page' (default), 'one-column', 'two-column-left',
     *         'two-column-right', 'two-page-left', 'two-page-right'.
     */
    private ?string $pageLayout = null;

    /**
     * /ViewerPreferences entries.
     *
     * @var array<string, mixed>
     */
    private array $viewerPreferences = [];

    /** PDF/UA part claimed in the XMP metadata, or null for none. */
    private ?int $pdfUaPart = null;

    /** BCP 47 language tag for /Lang in Catalog. */
    private ?string $lang = null;

    /**
     * Custom struct role aliases — maps non-standard struct type names
     * to standard PDF/UA roles.
     *
     * @var array<string, string>  custom → standard
     */
    private array $structRoleMap = [];

    /**
     * Configure role map for custom struct types.
     *
     * @param  array<string, string>  $roleMap
     */
    public function setStructRoleMap(array $roleMap): self
    {
        $this->structRoleMap = $roleMap;

        return $this;
    }

    public function setLang(string $lang): self
    {
        $this->lang = $lang;

        return $this;
    }

    /**
     * Configure viewer preferences. Keys: hideToolbar, hideMenubar,
     * hideWindowUI, fitWindow, centerWindow, displayDocTitle (bool);
     * direction ('L2R'|'R2L'); printScaling ('None'|'AppDefault');
     * duplex ('Simplex'|'DuplexFlipShortEdge'|'DuplexFlipLongEdge').
     *
     * @param  array<string, mixed>  $prefs
     */
    public function setViewerPreferences(array $prefs): self
    {
        $this->viewerPreferences = $prefs;

        return $this;
    }

    /**
     * Page label ranges per ISO 32000-1 §12.4.2.
     *
     * @var list<array{startPage: int, style?: string, prefix?: string, firstNumber?: int}>
     */
    private array $pageLabelRanges = [];

    /**
     * Configure page label numbering style per page range.
     * Styles: 'decimal' (1, 2, 3), 'upper-roman' (I, II, III),
     * 'lower-roman' (i, ii, iii), 'upper-alpha' (A, B, C),
     * 'lower-alpha' (a, b, c).
     *
     * @param  list<array{startPage: int, style?: string, prefix?: string, firstNumber?: int}>  $ranges
     */
    public function setPageLabels(array $ranges): self
    {
        $this->pageLabelRanges = $ranges;

        return $this;
    }

    /**
     * Set the open action — zoom + page on document open.
     */
    public function setOpenAction(string $mode = 'fit-page', int $pageIndex = 1, ?float $x = null, ?float $y = null, ?float $zoom = null): self
    {
        $this->openAction = [
            'mode' => $mode,
            'page' => $pageIndex,
            'x' => $x, 'y' => $y, 'zoom' => $zoom,
        ];

        return $this;
    }

    public function setPageMode(string $mode): self
    {
        $this->pageMode = $mode;

        return $this;
    }

    public function setPageLayout(string $layout): self
    {
        $this->pageLayout = $layout;

        return $this;
    }

    /**
     * Embedded files (attachments).
     *
     * @var list<EmbeddedFile>
     */
    private array $embeddedFiles = [];

    /**
     * Attach a file to the PDF. The file does not appear in page content;
     * it is shown in the reader's attachments panel (Acrobat, Foxit, etc.).
     */
    public function attachFile(
        string $name,
        string $bytes,
        ?string $mimeType = null,
        ?string $description = null,
        string $relationship = 'Unspecified',
        ?\DateTimeInterface $modified = null,
    ): self {
        $this->embeddedFiles[] = new EmbeddedFile(
            $name,
            $bytes,
            $mimeType,
            $description,
            $relationship,
            $modified === null ? null : $this->formatPdfDate($modified),
        );

        return $this;
    }

    /**
     * Struct elements collected during rendering — emitted in StructTreeRoot/K.
     * Leaf entries carry an mcid; container entries (Table/TR/TD/L/LI)
     * carry mcid = null plus a list of child element indexes. Hierarchy
     * lives in the structure tree — marked-content sequences never nest.
     *
     * @var list<array{type: string, mcid: ?int, page: Page, altText?: ?string, parent: ?int, children: list<int>, objrs?: list<int>, attributes?: string}>
     */
    private array $structElements = [];

    /**
     * Stack of open container element indexes (renderer-driven).
     *
     * @var list<int>
     */
    private array $structContainerStack = [];

    /**
     * /StructParent number tree key of each tagged Link annotation → the
     * index of its struct element. Used to wire the /Link annot back to its
     * StructElem in the ParentTree; a Link element can hold several
     * annotations, e.g. a link that wraps onto a second line.
     *
     * @var array<int, int>
     */
    private array $structParentLinkKeys = [];

    /**
     * Links given a place in the structure tree by placeLinkInStructure():
     * page index → link annotation index → struct element index.
     *
     * @var array<int, array<int, int>>
     */
    private array $placedLinks = [];

    /**
     * Enable Tagged PDF (accessibility).
     *
     * Adds /MarkInfo /Marked true + /StructTreeRoot to the Catalog. Each
     * rendered paragraph is wrapped in BDC /P << /MCID N >> ... EMC content
     * marking. The structure tree contains a single /Document root with a
     * flat list of /P children.
     *
     * NOT full PDF/UA compliance:
     *  - All blocks are tagged as /P (no H1/H2/Table/Caption distinction).
     *  - Alt text for images / figures is not emitted.
     *  - Reading order is preserved but not explicit via /StructParents.
     */
    public function enableTagged(): self
    {
        $this->tagged = true;

        return $this;
    }

    public function isTagged(): bool
    {
        return $this->tagged;
    }

    /**
     * @internal Used by the Engine to register leaf struct elements
     * (the ones owning a marked-content sequence).
     *
     * $attributes is the element's attribute object (/A): an owner under
     * 'O' and its attributes, e.g. ['O' => 'Table', 'Scope' => 'Column']
     * for a column header cell (ISO 32000-1 §14.8.5), or a list of such
     * objects for several owners. Strings are written as names, except
     * Summary and Desc (text strings); numbers as numbers, bools as
     * booleans, lists as arrays (BBox, BorderColor; Headers as a list of
     * element IDs).
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function addStructElement(string $type, int $mcid, Page $page, ?string $altText = null, array $attributes = []): void
    {
        $parent = $this->structContainerStack === []
            ? null
            : $this->structContainerStack[count($this->structContainerStack) - 1];
        $idx = count($this->structElements);
        $this->structElements[] = [
            'type' => $type, 'mcid' => $mcid, 'page' => $page,
            'altText' => $altText, 'parent' => $parent, 'children' => [],
            'attributes' => $this->structAttributes($attributes),
        ];
        if ($parent !== null) {
            $this->structElements[$parent]['children'][] = $idx;
        }
    }

    /**
     * @internal Open a grouping struct element (Table, TR, TD, L, LI...).
     * Containers have no marked content of their own — their /K is the
     * list of child elements, so MCID sequences never nest.
     * $attributes as for addStructElement() — e.g. a TH container's scope.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function beginStructContainer(string $type, Page $page, array $attributes = []): void
    {
        $parent = $this->structContainerStack === []
            ? null
            : $this->structContainerStack[count($this->structContainerStack) - 1];
        $idx = count($this->structElements);
        $this->structElements[] = [
            'type' => $type, 'mcid' => null, 'page' => $page,
            'altText' => null, 'parent' => $parent, 'children' => [],
            'attributes' => $this->structAttributes($attributes),
        ];
        if ($parent !== null) {
            $this->structElements[$parent]['children'][] = $idx;
        }
        $this->structContainerStack[] = $idx;
    }

    /**
     * @internal Close the innermost grouping struct element.
     */
    public function endStructContainer(): void
    {
        array_pop($this->structContainerStack);
    }

    /**
     * Puts the link annotation last added to $page into the structure tree
     * here, in reading order. Inside an open Link container (opened with
     * beginStructContainer('Link', ...) around the link's text) the
     * annotation joins that element, so it holds both the text and the
     * annotation, as PDF/UA asks (ISO 14289-1 §7.18.5); every annotation
     * placed there joins it, as for a link that wraps onto another line.
     * Otherwise a Link element is added under the innermost open container.
     *
     * Each link is placed once: placing the same annotation again throws.
     * Links that are not placed keep their default: a Link element at the
     * end of the root. Does nothing on an untagged document.
     */
    public function placeLinkInStructure(Page $page): void
    {
        if (! $this->tagged) {
            return;
        }
        $annotations = count($page->linkAnnotations());
        if ($annotations === 0) {
            throw new \LogicException('placeLinkInStructure() needs a link annotation on the page; add the link first.');
        }
        $pageIndex = array_search($page, $this->pages, true);
        if ($pageIndex === false) {
            throw new \LogicException('placeLinkInStructure() was given a page of another document.');
        }
        $annotation = $annotations - 1;
        if (isset($this->placedLinks[(int) $pageIndex][$annotation])) {
            throw new \LogicException('placeLinkInStructure(): the last link on this page is already placed; add the next link first.');
        }
        $parent = $this->structContainerStack === []
            ? null
            : $this->structContainerStack[count($this->structContainerStack) - 1];
        if ($parent !== null && $this->structElements[$parent]['type'] === 'Link') {
            $idx = $parent;
        } else {
            $idx = count($this->structElements);
            $this->structElements[] = [
                'type' => 'Link', 'mcid' => null, 'page' => $page,
                'altText' => null, 'parent' => $parent, 'children' => [],
            ];
            if ($parent !== null) {
                $this->structElements[$parent]['children'][] = $idx;
            }
        }
        $this->placedLinks[(int) $pageIndex][$annotation] = $idx;
    }

    /**
     * Attributes written as text strings; every other string is a name.
     * Headers is an array of element IDs, written as byte strings.
     */
    private const STRUCT_TEXT_ATTRIBUTES = ['Summary' => true, 'Desc' => true];

    /**
     * An attribute object as a PDF dictionary, an array of them for a list
     * of objects, or '' for none.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    private function structAttributes(array $attributes): string
    {
        if ($attributes === []) {
            return '';
        }
        if (array_is_list($attributes)) {
            $objects = [];
            foreach ($attributes as $object) {
                if (! is_array($object) || $object === []) {
                    throw new \InvalidArgumentException('A list of struct attribute objects takes one array per object.');
                }
                $objects[] = $this->structAttributes($object);
            }

            return '['.implode(' ', $objects).']';
        }
        if (! isset($attributes['O'])) {
            throw new \InvalidArgumentException('A struct attribute object needs an owner under \'O\' (e.g. Table, List, Layout).');
        }
        $entries = [];
        foreach ($attributes as $key => $value) {
            if (! is_string($key) || preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $key) !== 1) {
                throw new \InvalidArgumentException(sprintf('Invalid struct attribute name "%s".', $key));
            }
            $entries[] = '/'.$key.' '.$this->structAttributeValue($key, $value);
        }

        return '<< '.implode(' ', $entries).' >>';
    }

    private function structAttributeValue(string $key, mixed $value): string
    {
        if (is_array($value)) {
            if (! array_is_list($value)) {
                throw new \InvalidArgumentException(sprintf('Struct attribute %s takes a list for an array value.', $key));
            }
            $items = [];
            foreach ($value as $item) {
                $items[] = $key === 'Headers' && is_string($item)
                    ? $this->pdfString($item)
                    : $this->structAttributeValue($key, $item);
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
            if (! is_finite($value)) {
                throw new \InvalidArgumentException(sprintf('Struct attribute %s must be finite.', $key));
            }

            return rtrim(rtrim(sprintf('%.4F', $value), '0'), '.');
        }
        if (! is_string($value)) {
            throw new \InvalidArgumentException(sprintf('Struct attribute %s takes a string, number, bool or list, %s given.', $key, get_debug_type($value)));
        }
        if (isset(self::STRUCT_TEXT_ATTRIBUTES[$key])) {
            return $this->pdfTextString($value);
        }
        if (preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $value) !== 1) {
            throw new \InvalidArgumentException(sprintf('Invalid value "%s" for struct attribute %s: expected a name.', $value, $key));
        }

        return '/'.$value;
    }

    /**
     * Identify the document as PDF/UA-1 (ISO 14289-1, universal
     * accessibility). Enables Tagged PDF, writes an XMP metadata stream
     * with pdfuaid:part 1 (inside the PDF/A packet when PDF/A is enabled
     * too) and sets DisplayDocTitle, so viewers show the title rather than
     * the file name.
     *
     * The document needs a title (metadata(title: ...)) and a language
     * (setLang()); toBytes() throws without them. Everything else
     * PDF/UA asks of the content is the caller's: a struct element for all
     * real content and artifacts for the rest, alt text on figures, a
     * description on links, headings in sequence, embedded fonts.
     *
     * Only the low-level writer tags content this way; Papyrus's layout
     * output is not PDF/UA yet.
     */
    public function enablePdfUa(): self
    {
        $this->pdfUaPart = 1;
        $this->enableTagged();

        return $this;
    }

    public function isPdfUa(): bool
    {
        return $this->pdfUaPart !== null;
    }

    /**
     * What a PDF/UA document needs and this writer cannot supply on its own.
     */
    private function assertPdfUaWritable(): void
    {
        if (trim($this->infoEntries()['Title'] ?? '') === '') {
            throw new \LogicException('PDF/UA requires a document title — set it with metadata(title: ...).');
        }
        if (trim($this->lang ?? '') === '') {
            throw new \LogicException('PDF/UA requires the document language — set it with setLang(...).');
        }
    }

    /**
     * Enable PDF/A compliance. Conformance 'A' (accessibility) auto-enables
     * Tagged PDF.
     */
    public function enablePdfA(PdfAConfig $config): self
    {
        $this->pdfA = $config;
        $this->pdfVersion = $config->part === PdfAConfig::PART_1 ? '1.4' : '1.7';
        if ($config->conformance === PdfAConfig::CONFORMANCE_A && ! $this->tagged) {
            $this->enableTagged();
        }

        return $this;
    }

    /**
     * @param  array{0: float, 1: float}|null  $defaultCustomDimensionsPt
     */
    public function __construct(
        public PaperSize $defaultPaperSize = PaperSize::A4,
        public Orientation $defaultOrientation = Orientation::Portrait,
        public ?array $defaultCustomDimensionsPt = null,
        /**
         * When true, content streams are compressed via FlateDecode (~3-5×
         * smaller for text-heavy documents). Set false for debug inspection
         * of raw streams.
         */
        public bool $compressStreams = true,
    ) {
    }

    public static function new(
        PaperSize $defaultPaperSize = PaperSize::A4,
        Orientation $defaultOrientation = Orientation::Portrait,
        bool $compressStreams = true,
    ): self {
        return new self(
            defaultPaperSize: $defaultPaperSize,
            defaultOrientation: $defaultOrientation,
            compressStreams: $compressStreams,
        );
    }

    public function pdfVersion(string $version): self
    {
        $this->pdfVersion = $version;

        return $this;
    }

    /**
     * Enable XRef stream cross-reference table (PDF 1.5+).
     *
     * Replaces the classic `xref...trailer` keywords with a binary-packed
     * FlateDecode object — ~50% smaller metadata footprint. Auto-bumps PDF
     * version to 1.5+ if currently below. Incompatible with PKCS#7 signing
     * (the signing path keeps classic xref for simpler /ByteRange handling;
     * when both are configured, classic xref wins).
     */
    public function useXrefStream(bool $enabled = true): self
    {
        $this->useXrefStream = $enabled;
        if ($enabled && version_compare($this->pdfVersion, '1.5', '<')) {
            $this->pdfVersion = '1.5';
        }

        return $this;
    }

    /**
     * Enable Object Streams (PDF 1.5+) — pack uncompressed dict objects
     * (catalog, page tree, info, non-stream font dicts, etc.) into one
     * FlateDecode-compressed stream. Saves ~15-30% output size on documents
     * with many small objects.
     *
     * Implies XRef streams (type-2 entries for compressed objects require
     * the new xref encoding). Auto-enables useXrefStream if not set and
     * bumps PDF version to 1.5+.
     */
    public function useObjectStreams(bool $enabled = true): self
    {
        $this->useObjectStreams = $enabled;
        if ($enabled) {
            $this->useXrefStream = true;
            if (version_compare($this->pdfVersion, '1.5', '<')) {
                $this->pdfVersion = '1.5';
            }
        }

        return $this;
    }

    /**
     * Set PDF metadata (/Info dict). All parameters are optional; only the
     * non-null fields are emitted. CreationDate is auto-populated if not
     * provided.
     *
     * `$custom` carries keys beyond the standard set — §14.3.3 explicitly
     * allows them, and readers show them alongside the rest. Useful for an
     * application's own document identifier, which otherwise has nowhere to
     * live inside the file.
     *
     * @param  array<string, string>  $custom  Extra /Info entries
     */
    public function metadata(
        ?string $title = null,
        ?string $author = null,
        ?string $subject = null,
        ?string $keywords = null,
        ?string $creator = null,
        ?string $producer = null,
        ?\DateTimeInterface $creationDate = null,
        array $custom = [],
    ): self {
        if ($title !== null) {
            $this->metadata['Title'] = $title;
        }
        if ($author !== null) {
            $this->metadata['Author'] = $author;
        }
        if ($subject !== null) {
            $this->metadata['Subject'] = $subject;
        }
        if ($keywords !== null) {
            $this->metadata['Keywords'] = $keywords;
        }
        if ($creator !== null) {
            $this->metadata['Creator'] = $creator;
        }
        if ($producer !== null) {
            $this->metadata['Producer'] = $producer;
        }
        if ($creationDate !== null) {
            $this->metadata['CreationDate'] = $this->formatPdfDate($creationDate);
        }

        foreach ($custom as $key => $value) {
            // A PDF name has no room for delimiters or whitespace; letting
            // them through would produce a dictionary readers cannot parse,
            // and the damage would surface far from here.
            if (preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', (string) $key) !== 1) {
                throw new \InvalidArgumentException(
                    'Invalid /Info key "'.$key.'": expected a name of letters, digits and underscores.',
                );
            }
            $this->metadata[(string) $key] = $value;
        }

        return $this;
    }

    /**
     * Component count for an ICC profile's colour space (header bytes
     * 16..19): 'RGB ' → 3, 'CMYK' → 4, 'GRAY' → 1. Used for the /N key
     * of embedded DestOutputProfile streams.
     */
    private static function iccComponents(string $iccBytes): int
    {
        return match (substr($iccBytes, 16, 4)) {
            'CMYK' => 4,
            'GRAY' => 1,
            default => 3,
        };
    }

    private function formatPdfDate(\DateTimeInterface $dt): string
    {
        // PDF date format: D:YYYYMMDDHHmmSS+TZ'mm', written in UTC.
        $utc = \DateTimeImmutable::createFromInterface($dt)->setTimezone(new \DateTimeZone('UTC'));

        return 'D:'.$utc->format('YmdHis').'+00\'00\'';
    }

    /**
     * The /Info dictionary values: the metadata set on the document, a
     * default Producer and CreationDate (most readers expect an Info dict in
     * the Properties dialog), and for PDF/A the config's title and author
     * where the metadata has none.
     *
     * @return array<string, string>
     */
    private function infoEntries(): array
    {
        $info = $this->metadata + [
            'Producer' => 'Papyrus',
            'CreationDate' => $this->formatPdfDate(new \DateTimeImmutable),
        ];
        if ($this->pdfA !== null) {
            foreach (['Title' => $this->pdfA->title, 'Author' => $this->pdfA->author] as $key => $value) {
                if (! isset($info[$key]) && $value !== '') {
                    $info[$key] = $value;
                }
            }
        }

        return array_map(strval(...), $info);
    }

    /**
     * Add a new page. When paperSize/orientation are omitted, the document-
     * level defaults are used.
     *
     * @param  array{0: float, 1: float}|null  $customDimensionsPt
     */
    public function addPage(
        ?PaperSize $paperSize = null,
        ?Orientation $orientation = null,
        ?array $customDimensionsPt = null,
    ): Page {
        $page = new Page(
            $paperSize ?? $this->defaultPaperSize,
            $orientation ?? $this->defaultOrientation,
            $customDimensionsPt ?? $this->defaultCustomDimensionsPt,
        );
        $this->pages[] = $page;

        return $page;
    }

    /**
     * @return list<Page>
     */
    public function pages(): array
    {
        return $this->pages;
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    /**
     * Register a named destination — position (x, y) on $page becomes the
     * jump target for internal links with this name. Last-write wins.
     */
    public function registerDestination(string $name, Page $page, float $x, float $y): self
    {
        $this->namedDestinations[$name] = ['page' => $page, 'x' => $x, 'y' => $y];

        return $this;
    }

    /**
     * Keyed by name. A name that is a decimal integer, such as '1', comes
     * back as an int key.
     *
     * @return array<array-key, array{page: Page, x: float, y: float}>
     */
    public function namedDestinations(): array
    {
        return $this->namedDestinations;
    }

    /**
     * Register an outline entry for the bookmarks panel. $level (1..N)
     * determines nesting: level 1 = top-level, level 2 = child of the
     * latest level-1 entry, and so on.
     */
    public function registerOutlineEntry(
        int $level, string $title, Page $page, float $x, float $y,
        ?string $color = null, bool $bold = false, bool $italic = false,
    ): self {
        $this->outlineEntries[] = compact(
            'level', 'title', 'page', 'x', 'y', 'color', 'bold', 'italic',
        );

        return $this;
    }

    /**
     * @return list<array{level: int, title: string, page: Page, x: float, y: float, color: ?string, bold: bool, italic: bool}>
     */
    public function outlineEntries(): array
    {
        return $this->outlineEntries;
    }

    /**
     * Serialize the document to PDF bytes.
     */
    public function toBytes(): string
    {
        return $this->buildWriter()->toBytes();
    }

    /**
     * Build a configured Writer ready to emit. Shared between toBytes()
     * and toStream().
     */
    private function buildWriter(): Writer
    {
        if ($this->pages === []) {
            // Empty document — add a blank page so the PDF is valid
            // (the spec requires ≥ 1 page in the page tree).
            $this->addPage();
        }
        if ($this->pdfUaPart !== null) {
            $this->assertPdfUaWritable();
        }

        $writer = new Writer(
            $this->pdfVersion,
            useXrefStream: $this->useXrefStream,
            useObjectStreams: $this->useObjectStreams && $this->useXrefStream,
        );

        // 1. Reserve top-level IDs.
        $catalogId = $writer->reserveObject();
        $pagesId = $writer->reserveObject();

        // 2. Register all unique fonts/images via identity dedup.
        //    Embedded fonts: one object graph per PdfFont instance.
        //    Images: one XObject per PdfImage instance.

        // Forms may draw with fonts and images of their own canvas.
        $canvases = [];
        foreach ($this->pages as $page) {
            foreach ($page->forms() as [$form]) {
                $canvas = $form->canvas();
                if ($canvas !== null) {
                    $canvases[spl_object_id($canvas)] = $canvas;
                }
            }
        }
        foreach ($this->pages as $page) {
            foreach ($page->drawnForms() as $form) {
                $canvas = $form->canvas();
                if ($canvas !== null) {
                    $canvases[spl_object_id($canvas)] = $canvas;
                }
            }
        }
        $drawn = [...$this->pages, ...array_values($canvases)];
        // What pages share is written once.
        $this->shadingIds = new \SplObjectStorage;
        $this->stateIds = new \SplObjectStorage;
        $this->functionIds = [];
        /** @var \SplObjectStorage<FormXObject, int> */
        $formIds = new \SplObjectStorage;
        /** @var array<string, int> opacity → ExtGState object */
        $opacityIds = [];

        // Embedded PdfFonts — each PdfFont dispatches its own registration
        // and is idempotent (double registerWith returns the same id).
        // Map PdfFont instance → object ID.
        /** @var \SplObjectStorage<PdfFont, int> */
        $embeddedFontObjectIds = new \SplObjectStorage;
        foreach ($drawn as $page) {
            foreach ($page->embeddedFonts() as $f) {
                if (! isset($embeddedFontObjectIds[$f])) {
                    $embeddedFontObjectIds[$f] = $f->registerWith($writer, $this->compressStreams);
                }
            }
        }

        // Images. Dedup by content hash (not just instance); the same file
        // loaded twice produces a single XObject.
        /** @var \SplObjectStorage<\Papyrus\Pdf\Engine\Image\PdfImage, int> */
        $imageObjectIds = new \SplObjectStorage;
        /** @var array<string, int> hash → existing object ID */
        $imageHashMap = [];
        foreach ($drawn as $page) {
            foreach ($page->images() as $img) {
                if (isset($imageObjectIds[$img])) {
                    continue;
                }
                // Palette and mask are part of the identity: the same indices
                // over another palette are another picture.
                $hash = md5($img->imageData."\0".$img->palette."\0".$img->alphaData);
                if (isset($imageHashMap[$hash])) {
                    $imageObjectIds[$img] = $imageHashMap[$hash];

                    continue;
                }
                $id = $img->registerWith($writer);
                $imageObjectIds[$img] = $id;
                $imageHashMap[$hash] = $id;
            }
        }

        // 3. Reserve page IDs upfront (needed for internal-link Dest
        //    references — annotation objects may reference pages before
        //    those pages are emitted).
        $pageIds = [];
        foreach ($this->pages as $i => $page) {
            $pageIds[$i] = $writer->reserveObject();
        }

        // Map Page instance → object ID (for annotation /Dest references).
        $pageObjectIdMap = new \SplObjectStorage;
        foreach ($this->pages as $i => $page) {
            $pageObjectIdMap[$page] = $pageIds[$i];
        }

        // Balanced Page Tree for documents with many pages. Threshold 32:
        // < 32 pages = flat tree; otherwise chunked intermediate level.
        // Each page's /Parent points to its immediate /Pages node.
        $pageTree = $this->buildPageTree($pageIds, $pagesId, $writer);

        // 4. Build Page objects + content streams + annotations.
        foreach ($this->pages as $i => $page) {
            Budget::check();
            // Compressed already, and only read again where something goes around it.
            $packed = $this->compressStreams && $page->forms() === [] && $page->groups() === [] ? $page->packedContent() : null;
            $contentStreamBody = $packed === null ? $page->buildContentStream() : '';
            $resourcesForm = '';
            $resourcesOpacity = '';
            $behind = '';
            $above = '';
            foreach ($page->forms() as $n => [$form, $matrix, $opacity, $isBehind]) {
                if (! isset($formIds[$form])) {
                    $canvas = $form->canvas();
                    $formIds[$form] = $form->register($writer, $canvas === null ? '<< >>' : $this->canvasResources($writer, $canvas, $embeddedFontObjectIds, $imageObjectIds));
                }
                $draw = "q\n";
                if ($opacity < 1) {
                    $key = $this->fmt($opacity);
                    $opacityIds[$key] ??= $writer->addObject("<< /Type /ExtGState /ca $key /CA $key >>");
                    $resourcesOpacity .= sprintf(' /FmA%d %d 0 R', $n, $opacityIds[$key]);
                    $draw .= "/FmA$n gs\n";
                }
                $draw .= implode(' ', array_map($this->fmt(...), $matrix))." cm\n/Fm$n Do\nQ\n";
                $resourcesForm .= sprintf(' /Fm%d %d 0 R', $n, $formIds[$form]);
                if ($isBehind) {
                    $behind .= $draw;
                } else {
                    $above .= $draw;
                }
            }
            if ($behind.$above !== '') {
                // The page's own commands must not leak their state into what comes after.
                $contentStreamBody = $behind.($above === '' ? $contentStreamBody : "q\n".$contentStreamBody."\nQ\n".$above);
            }
            if ($packed !== null || ($this->compressStreams && $contentStreamBody !== '')) {
                $compressed = $packed ?? (string) gzcompress($contentStreamBody, 6);
                $contentId = $writer->addObject(sprintf(
                    "<< /Length %d /Filter /FlateDecode >>\nstream\n%s\nendstream",
                    strlen($compressed),
                    $compressed,
                ));
            } else {
                $contentId = $writer->addObject(sprintf(
                    "<< /Length %d >>\nstream\n%s\nendstream",
                    strlen($contentStreamBody),
                    $contentStreamBody,
                ));
            }

            // Build Page /Resources dict for the fonts/images used.
            $resourcesFont = '';
            foreach ($page->embeddedFonts() as $name => $f) {
                $resourcesFont .= sprintf(' /%s %d 0 R', $name, $embeddedFontObjectIds[$f]);
            }
            $drawings = [];
            foreach ($page->drawnForms() as $name => $form) {
                if (! isset($formIds[$form])) {
                    Budget::check();
                    $canvas = $form->canvas();
                    $formIds[$form] = $form->register($writer, $canvas === null ? '<< >>' : $this->canvasResources($writer, $canvas, $embeddedFontObjectIds, $imageObjectIds));
                }
                $drawings[$name] = $formIds[$form];
                $resourcesForm .= sprintf(' /%s %d 0 R', $name, $formIds[$form]);
            }
            $resourcesXObj = $resourcesForm;
            foreach ($page->images() as $name => $img) {
                $resourcesXObj .= sprintf(' /%s %d 0 R', $name, $imageObjectIds[$img]);
            }
            // ExtGState objects (opacity, etc.). Each ExtGState is a
            // separate PDF object, referenced from page /Resources.
            $resourcesExtGState = $resourcesOpacity;
            foreach ($page->extGStates() as $name => $gs) {
                if (! isset($this->stateIds[$gs])) {
                    $maskForm = $gs->mask === null ? null : $this->maskForm($writer, $gs->mask, $gs->maskBox ?? [0.0, 0.0, 0.0, 0.0]);
                    $this->stateIds[$gs] = $writer->addObject($gs->toDictBody($maskForm));
                }
                $gsId = $this->stateIds[$gs];
                $resourcesExtGState .= sprintf(' /%s %d 0 R', $name, $gsId);
            }
            $resourcesShading = '';
            foreach ($page->shadings() as $name => $shading) {
                $resourcesShading .= sprintf(' /%s %d 0 R', $name, $this->shading($writer, $shading));
            }

            // Pattern objects — emit Function (Type 2 or Type 3 stitching
            // with sub-functions) + Shading + Pattern.
            $resourcesPattern = '';
            foreach ($page->patterns() as $name => $pattern) {
                $fn = $pattern->shading->function;
                if ($fn instanceof \Papyrus\Pdf\Engine\PdfStitchingFunction) {
                    $subIds = [];
                    foreach ($fn->subFunctions as $sub) {
                        $subIds[] = $writer->addObject($sub->toDictBody());
                    }
                    $funcId = $writer->addObject($fn->toDictBody($subIds));
                } else {
                    $funcId = $writer->addObject($fn->toDictBody());
                }
                $shadingId = $writer->addObject($pattern->shading->toDictBody($funcId));
                $patternId = $writer->addObject($pattern->toDictBody($shadingId));
                $resourcesPattern .= sprintf(' /%s %d 0 R', $name, $patternId);
            }
            // Tiling Patterns (Type 1) — stream-bearing pattern objects
            // emitted in the same /Pattern resource namespace.
            foreach ($page->tilingPatterns() as $name => $tp) {
                $body = $tp->contentStream;
                if ($this->compressStreams && $body !== '') {
                    $compressed = (string) gzcompress($body, 6);
                    $tpId = $writer->addObject(sprintf(
                        "<< %s /Length %d /Filter /FlateDecode >>\nstream\n%s\nendstream",
                        $tp->dictHead(),
                        strlen($compressed),
                        $compressed,
                    ));
                } else {
                    $tpId = $writer->addObject(sprintf(
                        "<< %s /Length %d >>\nstream\n%s\nendstream",
                        $tp->dictHead(),
                        strlen($body),
                        $body,
                    ));
                }
                $resourcesPattern .= sprintf(' /%s %d 0 R', $name, $tpId);
            }

            if ($page->groups() !== []) {
                // The groups draw with the same resources, which are written once for them all.
                $shared = [];
                foreach (['Font' => $resourcesFont, 'ExtGState' => $resourcesExtGState, 'Shading' => $resourcesShading] as $kind => $entries) {
                    if ($entries !== '') {
                        $shared[$kind] = "/$kind ".$writer->addObject("<<$entries >>").' 0 R';
                    }
                }
                $resourcesXObj .= $this->groupForms($writer, $page, $contentStreamBody, implode(' ', $shared), $imageObjectIds, $drawings);
            }
            $resourcesParts = [];
            if ($resourcesFont !== '') {
                $resourcesParts[] = '/Font <<'.$resourcesFont.' >>';
            }
            if ($resourcesXObj !== '') {
                $resourcesParts[] = '/XObject <<'.$resourcesXObj.' >>';
            }
            if ($resourcesExtGState !== '') {
                $resourcesParts[] = '/ExtGState <<'.$resourcesExtGState.' >>';
            }
            if ($resourcesPattern !== '') {
                $resourcesParts[] = '/Pattern <<'.$resourcesPattern.' >>';
            }
            if ($resourcesShading !== '') {
                $resourcesParts[] = '/Shading <<'.$resourcesShading.' >>';
            }
            $resourcesDict = $resourcesParts === []
                ? '<< >>'
                : '<< '.implode(' ', $resourcesParts).' >>';

            // Annotations: emit /Annot objects + reference array.
            $annotIds = [];
            $placedOnPage = $this->placedLinks[$i] ?? [];
            foreach ($page->linkAnnotations() as $annIndex => $ann) {
                $rect = sprintf(
                    '[%s %s %s %s]',
                    $this->fmt($ann['x1']), $this->fmt($ann['y1']),
                    $this->fmt($ann['x2']), $this->fmt($ann['y2']),
                );

                // Reserve /StructParent number for tagged links — counter
                // starts after page indices. The annotation dict includes
                // /StructParent N; ParentTree maps N → struct elem ID.
                $annotTail = '';
                $structParentKey = -1;
                if ($this->tagged) {
                    $structParentKey = count($this->pages) + count($this->structParentLinkKeys);
                    $annotTail = sprintf(' /StructParent %d', $structParentKey);
                }
                // Link description for assistive technology (PDF/UA §7.18.5).
                if ($ann['contents'] !== null) {
                    $annotTail = ' /Contents '.$this->pdfTextString($ann['contents']).$annotTail;
                }
                $body = match ($ann['kind']) {
                    'uri' => sprintf(
                        '<< /Type /Annot /Subtype /Link /Rect %s /F 4 '
                        .'/Border [0 0 0] /A << /S /URI /URI %s >>%s >>',
                        $rect,
                        $this->pdfString($ann['target']),
                        $annotTail,
                    ),
                    'named' => sprintf(
                        '<< /Type /Annot /Subtype /Link /Rect %s /F 4 '
                        .'/Border [0 0 0] /A << /Type /Action /S /Named /N /%s >>%s >>',
                        $rect,
                        $ann['target'],
                        $annotTail,
                    ),
                    'javascript' => sprintf(
                        '<< /Type /Annot /Subtype /Link /Rect %s /F 4 '
                        .'/Border [0 0 0] /A << /Type /Action /S /JavaScript /JS %s >>%s >>',
                        $rect,
                        $this->pdfString($ann['target']),
                        $annotTail,
                    ),
                    'launch' => sprintf(
                        '<< /Type /Annot /Subtype /Link /Rect %s /F 4 '
                        .'/Border [0 0 0] /A << /Type /Action /S /Launch /F %s >>%s >>',
                        $rect,
                        $this->pdfString($ann['target']),
                        $annotTail,
                    ),
                    default => sprintf(
                        '<< /Type /Annot /Subtype /Link /Rect %s /F 4 '
                        .'/Border [0 0 0] /Dest %s%s >>',
                        $rect,
                        $this->pdfNameString($ann['target']),
                        $annotTail,
                    ),
                };
                $linkAnnotId = $writer->addObject($body);
                $annotIds[] = $linkAnnotId;

                // Tagged PDF — register /Link struct element referencing
                // this annotation via /OBJR; reserve a ParentTree entry
                // under the reserved StructParent key.
                // A link placed with placeLinkInStructure() already has its
                // element in reading order; any other goes at the root.
                if ($this->tagged) {
                    $structIdx = $placedOnPage[$annIndex] ?? null;
                    if ($structIdx !== null) {
                        $this->structElements[$structIdx]['objrs'][] = $linkAnnotId;
                    } else {
                        $structIdx = count($this->structElements);
                        $this->structElements[] = [
                            'type' => 'Link',
                            'mcid' => null,
                            'page' => $page,
                            'objrs' => [$linkAnnotId],
                            'parent' => null,
                            'children' => [],
                        ];
                    }
                    $this->structParentLinkKeys[$structParentKey] = $structIdx;
                }
            }
            $annotsRef = $annotIds === []
                ? ''
                : ' /Annots ['.implode(' ', array_map(fn ($id) => "$id 0 R", $annotIds)).']';

            // /StructParents key linking page to /ParentTree entry.
            $structParentsRef = $this->tagged ? " /StructParents $i" : '';
            // Page rotation /Rotate.
            $rotateRef = $page->rotation() !== 0 ? ' /Rotate '.$page->rotation() : '';
            // Optional page boxes (/CropBox /BleedBox /TrimBox /ArtBox).
            $boxRef = '';
            foreach ([
                'CropBox' => $page->cropBox(),
                'BleedBox' => $page->bleedBox(),
                'TrimBox' => $page->trimBox(),
                'ArtBox' => $page->artBox(),
            ] as $name => $box) {
                if ($box !== null) {
                    $boxRef .= sprintf(
                        ' /%s [%s %s %s %s]',
                        $name,
                        $this->fmt($box[0]), $this->fmt($box[1]),
                        $this->fmt($box[2]), $this->fmt($box[3]),
                    );
                }
            }

            // /Parent points to the immediate parent (root or intermediate).
            $parentId = $pageTree['parentOf'][$i];
            // Optional /Tabs entry for form field tab navigation. PDF/UA
            // requires structure order on every page with annotations
            // (ISO 14289-1 §7.18.3), so that is the default there.
            $tabOrder = $page->tabOrder();
            if ($tabOrder === null && $this->pdfUaPart !== null && $annotIds !== []) {
                $tabOrder = 'S';
            }
            $tabsRef = $tabOrder !== null ? ' /Tabs /'.$tabOrder : '';
            if ($page->blends()) {
                // Blending happens in the colour space of the output, whatever the viewer's device.
                $tabsRef .= ' /Group << /Type /Group /S /Transparency /CS /DeviceRGB >>';
            }
            $writer->setObject($pageIds[$i], sprintf(
                '<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %s %s] '
                .'/Contents %d 0 R /Resources %s%s%s%s%s%s >>',
                $parentId,
                $this->fmt($page->widthPt()),
                $this->fmt($page->heightPt()),
                $contentId,
                $resourcesDict,
                $annotsRef,
                $structParentsRef,
                $rotateRef,
                $boxRef,
                $tabsRef,
            ));
        }

        // Emit intermediate /Pages nodes (only when using a balanced tree).
        foreach ($pageTree['intermediates'] as $node) {
            $kidsList = implode(' ', array_map(fn ($id) => "$id 0 R", $node['kids']));
            $writer->setObject($node['id'], sprintf(
                '<< /Type /Pages /Parent %d 0 R /Kids [%s] /Count %d >>',
                $pagesId, $kidsList, $node['count'],
            ));
        }

        // Named destinations — emit /Names tree if any are registered.
        $namesRef = '';
        $namesEntries = []; // parts collected for root /Names dict.
        if ($this->namedDestinations !== []) {
            $entries = [];
            $names = array_keys($this->namedDestinations);
            sort($names, SORT_STRING);
            foreach ($names as $name) {
                $dest = $this->namedDestinations[$name];
                $pageObjId = $pageObjectIdMap[$dest['page']];
                $entries[] = sprintf(
                    '%s [%d 0 R /XYZ %s %s 0]',
                    $this->pdfString((string) $name),
                    $pageObjId,
                    $this->fmt($dest['x']),
                    $this->fmt($dest['y']),
                );
            }
            $destsId = $writer->addObject('<< /Names ['.implode(' ', $entries).'] >>');
            $namesEntries[] = "/Dests $destsId 0 R";
        }

        // Embedded files (attachments): the /EmbeddedFiles name tree, and /AF in the Catalog
        // to make each one an associated file of the whole document (PDF/A-3, PDF 2.0).
        $associatedRef = '';
        if ($this->embeddedFiles !== []) {
            $efEntries = [];
            $associated = [];
            // A name tree is sorted by its keys. Some readers compare their bytes, others their
            // text. Both agree when all keys have the same encoding: ASCII, or else UTF-16.
            $keys = array_map(static fn (EmbeddedFile $file): string => $file->name, $this->embeddedFiles);
            $isAscii = preg_match('/[^\x20-\x7E]/', implode('', $keys)) !== 1;
            asort($keys, SORT_STRING);
            foreach ($keys as $index => $key) {
                $file = $this->embeddedFiles[$index];
                $filespecId = $file->write($writer, $this->pdfTextString($file->name), $this->pdfTextString(...));
                $efEntries[] = ($isAscii ? $this->pdfString($key) : '<FEFF'.strtoupper(bin2hex(mb_convert_encoding($key, 'UTF-16BE', 'UTF-8'))).'>')." $filespecId 0 R";
                $associated[] = "$filespecId 0 R";
            }
            $efNamesId = $writer->addObject('<< /Names ['.implode(' ', $efEntries).'] >>');
            $namesEntries[] = "/EmbeddedFiles $efNamesId 0 R";
            $associatedRef = ' /AF ['.implode(' ', $associated).']';
        }

        if ($namesEntries !== []) {
            $namesId = $writer->addObject('<< '.implode(' ', $namesEntries).' >>');
            $namesRef = ' /Names '.$namesId.' 0 R';
        }

        // Outline tree — bookmarks panel.
        $outlinesRef = '';
        if ($this->outlineEntries !== []) {
            $outlinesId = $this->emitOutlineTree($writer, $pageObjectIdMap);
            $outlinesRef = ' /Outlines '.$outlinesId.' 0 R /PageMode /UseOutlines';
        }

        // 5. Pages tree (after all pages emitted — all IDs are known).
        // Root /Kids — either list of pages (flat) or list of intermediate
        // /Pages nodes (balanced).
        $rootKidsRefs = implode(' ', array_map(fn ($id) => "$id 0 R", $pageTree['rootKids']));
        $writer->setObject($pagesId, sprintf(
            '<< /Type /Pages /Kids [%s] /Count %d >>',
            $rootKidsRefs, count($pageIds),
        ));

        // Tagged PDF — StructTreeRoot + StructElem children + MarkInfo dict.
        $taggedRef = '';
        // PDF/UA requires a structure tree, even an empty one.
        if ($this->tagged && ($this->structElements !== [] || $this->pdfUaPart !== null)) {
            $structRootId = $writer->reserveObject();
            // Two passes: reserve an object id per element first, so /P
            // (parent) and /K (children) can cross-reference; then emit.
            $elemIds = [];
            foreach ($this->structElements as $idx => $elem) {
                if (($pageObjectIdMap[$elem['page']] ?? null) !== null) {
                    $elemIds[$idx] = $writer->reserveObject();
                }
            }

            $childIds = [];
            // MCID-carrying leaves per page for /ParentTree — the page
            // entry must be an array indexed BY MCID, so containers
            // (mcid = null) are excluded and leaves sorted by mcid.
            $structLeavesPerPage = [];
            foreach ($this->structElements as $idx => $elem) {
                $pageId = $pageObjectIdMap[$elem['page']] ?? null;
                if ($pageId === null) {
                    continue;
                }
                $elemId = $elemIds[$idx];
                $parentRef = $elem['parent'] !== null && isset($elemIds[$elem['parent']])
                    ? $elemIds[$elem['parent']]
                    : $structRootId;
                $altPart = '';
                if (! empty($elem['altText'])) {
                    $altPart = ' /Alt '.$this->pdfTextString((string) $elem['altText']);
                }
                $objrs = array_map(
                    fn (int $annotId) => sprintf('<< /Type /OBJR /Obj %d 0 R >>', $annotId),
                    $elem['objrs'] ?? [],
                );
                if (count($objrs) === 1 && $elem['children'] === []) {
                    $kPart = $objrs[0];
                } elseif ($elem['mcid'] === null) {
                    $kids = array_map(
                        fn (int $childIdx) => sprintf('%d 0 R', $elemIds[$childIdx]),
                        array_values(array_filter($elem['children'], fn (int $c) => isset($elemIds[$c]))),
                    );
                    // A Link container holds its text and its annotations.
                    $kPart = '['.implode(' ', [...$kids, ...$objrs]).']';
                } else {
                    $kPart = (string) $elem['mcid'];
                }
                $attrPart = ($elem['attributes'] ?? '') !== '' ? ' /A '.$elem['attributes'] : '';
                $writer->setObject($elemId, sprintf(
                    '<< /Type /StructElem /S /%s /P %d 0 R /Pg %d 0 R /K %s%s%s >>',
                    $elem['type'], $parentRef, $pageId, $kPart, $altPart, $attrPart,
                ));
                if ($elem['parent'] === null) {
                    $childIds[] = $elemId;
                }

                if ($elem['mcid'] !== null && empty($elem['objrs'])) {
                    $pageIdx = array_search($elem['page'], $this->pages, true);
                    if ($pageIdx !== false) {
                        $structLeavesPerPage[$pageIdx] ??= [];
                        $structLeavesPerPage[$pageIdx][$elem['mcid']] = $elemId;
                    }
                }
            }
            $kidsArray = '['.implode(' ', array_map(fn ($id) => "$id 0 R", $childIds)).']';

            // Emit /ParentTree (number tree) — per-page arrays indexed by
            // MCID, mapping each marked-content sequence to its element.
            ksort($structLeavesPerPage);
            $parentTreeNums = [];
            foreach ($structLeavesPerPage as $pageIdx => $byMcid) {
                ksort($byMcid);
                $refs = implode(' ', array_map(fn ($id) => "$id 0 R", $byMcid));
                $parentTreeNums[] = "$pageIdx [$refs]";
            }
            // Per-Link /StructParent entries — map key to single struct
            // elem reference (NOT an array; OBJR convention).
            $maxParentKey = count($this->pages);
            foreach ($this->structParentLinkKeys as $key => $structIdx) {
                $elemId = $elemIds[$structIdx] ?? null;
                if ($elemId !== null) {
                    $parentTreeNums[] = "$key $elemId 0 R";
                    if ($key + 1 > $maxParentKey) {
                        $maxParentKey = $key + 1;
                    }
                }
            }
            $parentTreeId = $writer->addObject(
                '<< /Nums ['.implode(' ', $parentTreeNums).'] >>',
            );

            // Optional /RoleMap dict.
            $roleMapRef = '';
            if ($this->structRoleMap !== []) {
                $entries = [];
                foreach ($this->structRoleMap as $custom => $standard) {
                    $entries[] = '/'.$custom.' /'.$standard;
                }
                $roleMapRef = ' /RoleMap << '.implode(' ', $entries).' >>';
            }

            $writer->setObject($structRootId, sprintf(
                '<< /Type /StructTreeRoot /K %s /ParentTree %d 0 R '
                .'/ParentTreeNextKey %d%s >>',
                $kidsArray,
                $parentTreeId,
                $maxParentKey,
                $roleMapRef,
            ));
            $taggedRef = sprintf(
                ' /MarkInfo << /Marked true >> /StructTreeRoot %d 0 R',
                $structRootId,
            );
        }

        // PDF/A — Metadata stream + OutputIntent + /Lang.
        // /Info values, resolved once: PDF/A requires the XMP packet to
        // carry the same values (ISO 19005-1 §6.7.3).
        $info = $this->infoEntries();

        $pdfARef = '';
        if ($this->pdfA !== null) {
            $xmp = $this->pdfA->xmpMetadata(info: $info, pdfUaPart: $this->pdfUaPart);
            // Metadata stream — not filtered, not encrypted.
            $metadataId = $writer->addObject(sprintf(
                "<< /Type /Metadata /Subtype /XML /Length %d >>\nstream\n%s\nendstream",
                strlen($xmp),
                $xmp,
            ));
            // Embedded ICC profile — Flate-compressed stream; /N derives
            // from the profile's colour space (RGB → 3, CMYK → 4, GRAY → 1).
            $iccBytes = $this->pdfA->iccProfileBytes();
            $iccCompressed = (string) gzcompress($iccBytes, 6);
            $iccId = $writer->addObject(sprintf(
                "<< /N %d /Length %d /Filter /FlateDecode >>\nstream\n%s\nendstream",
                self::iccComponents($iccBytes),
                strlen($iccCompressed),
                $iccCompressed,
            ));
            $outputIntentBody = sprintf(
                '<< /Type /OutputIntent /S /GTS_PDFA1 '
                .'/OutputConditionIdentifier %s '
                .'/Info %s '
                .'/DestOutputProfile %d 0 R >>',
                $this->pdfString($this->pdfA->iccProfileName),
                $this->pdfString($this->pdfA->iccProfileName),
                $iccId,
            );
            $outputIntentId = $writer->addObject($outputIntentBody);
            $pdfARef = sprintf(
                ' /Metadata %d 0 R /OutputIntents [%d 0 R]%s',
                $metadataId,
                $outputIntentId,
                $this->pdfA->lang === '' ? '' : ' /Lang '.$this->pdfString($this->pdfA->lang),
            );
        }

        // PDF/UA without PDF/A — an XMP packet of its own, from the same
        // /Info values (ISO 14289-1 §7.1: the Catalog's /Metadata with
        // pdfuaid:part).
        if ($this->pdfUaPart !== null && $this->pdfA === null) {
            $xmp = XmpPacket::build($info, 'Papyrus', identification: [
                'pdfuaid' => ['part' => (string) $this->pdfUaPart],
            ]);
            $pdfARef = sprintf(' /Metadata %d 0 R', $writer->addObject(sprintf(
                "<< /Type /Metadata /Subtype /XML /Length %d >>\nstream\n%s\nendstream",
                strlen($xmp),
                $xmp,
            )));
        }

        // 6. Catalog.
        // Optional /OpenAction, /PageMode, /PageLayout.
        $openActionRef = '';
        if ($this->openAction !== null) {
            $pIdx = max(0, $this->openAction['page'] - 1);
            $pageId = $pageIds[$pIdx] ?? $pageIds[0];
            $mode = $this->openAction['mode'];
            $action = match ($mode) {
                'fit-page' => sprintf('[%d 0 R /Fit]', $pageId),
                'fit-width' => sprintf('[%d 0 R /FitH null]', $pageId),
                'actual-size' => sprintf('[%d 0 R /XYZ null null 1]', $pageId),
                'xyz' => sprintf(
                    '[%d 0 R /XYZ %s %s %s]',
                    $pageId,
                    $this->openAction['x'] !== null ? $this->fmt($this->openAction['x']) : 'null',
                    $this->openAction['y'] !== null ? $this->fmt($this->openAction['y']) : 'null',
                    $this->openAction['zoom'] !== null ? $this->fmt($this->openAction['zoom']) : 'null',
                ),
                default => sprintf('[%d 0 R /Fit]', $pageId),
            };
            $openActionRef = " /OpenAction $action";
        }
        $pageModeRef = '';
        if ($this->pageMode !== null) {
            $pageModeRef = ' /PageMode /'.match ($this->pageMode) {
                'use-outlines' => 'UseOutlines',
                'use-thumbs' => 'UseThumbs',
                'use-oc' => 'UseOC',
                'full-screen' => 'FullScreen',
                default => 'UseNone',
            };
        }
        $pageLayoutRef = '';
        if ($this->pageLayout !== null) {
            $pageLayoutRef = ' /PageLayout /'.match ($this->pageLayout) {
                'one-column' => 'OneColumn',
                'two-column-left' => 'TwoColumnLeft',
                'two-column-right' => 'TwoColumnRight',
                'two-page-left' => 'TwoPageLeft',
                'two-page-right' => 'TwoPageRight',
                default => 'SinglePage',
            };
        }

        // /PageLabels number tree.
        $pageLabelsRef = '';
        if ($this->pageLabelRanges !== []) {
            $styleMap = [
                'decimal' => 'D',
                'upper-roman' => 'R',
                'lower-roman' => 'r',
                'upper-alpha' => 'A',
                'lower-alpha' => 'a',
            ];
            $numsEntries = [];
            foreach ($this->pageLabelRanges as $range) {
                $parts = [];
                if (isset($range['style']) && isset($styleMap[$range['style']])) {
                    $parts[] = '/S /'.$styleMap[$range['style']];
                }
                if (isset($range['prefix']) && $range['prefix'] !== '') {
                    $parts[] = '/P '.$this->pdfString($range['prefix']);
                }
                if (isset($range['firstNumber'])) {
                    $parts[] = '/St '.$range['firstNumber'];
                }
                $dict = '<< '.implode(' ', $parts).' >>';
                $numsEntries[] = $range['startPage'].' '.$dict;
            }
            $pageLabelsRef = ' /PageLabels << /Nums ['.implode(' ', $numsEntries).'] >>';
        }

        // /ViewerPreferences dict.
        $viewerPrefsRef = '';
        $viewerPreferences = $this->viewerPreferences;
        if ($this->pdfUaPart !== null) {
            // PDF/UA: show the title, not the file name (ISO 14289-1 §7.1).
            $viewerPreferences['displayDocTitle'] = true;
        }
        if ($viewerPreferences !== []) {
            $entries = [];
            $boolKeys = [
                'hideToolbar' => 'HideToolbar', 'hideMenubar' => 'HideMenubar',
                'hideWindowUI' => 'HideWindowUI', 'fitWindow' => 'FitWindow',
                'centerWindow' => 'CenterWindow', 'displayDocTitle' => 'DisplayDocTitle',
            ];
            foreach ($boolKeys as $k => $name) {
                if (isset($viewerPreferences[$k])) {
                    $entries[] = "/$name ".($viewerPreferences[$k] ? 'true' : 'false');
                }
            }
            if (isset($viewerPreferences['direction'])) {
                $entries[] = '/Direction /'.$viewerPreferences['direction'];
            }
            if (isset($viewerPreferences['printScaling'])) {
                $entries[] = '/PrintScaling /'.$viewerPreferences['printScaling'];
            }
            if (isset($viewerPreferences['duplex'])) {
                $entries[] = '/Duplex /'.$viewerPreferences['duplex'];
            }
            if ($entries !== []) {
                $viewerPrefsRef = ' /ViewerPreferences << '.implode(' ', $entries).' >>';
            }
        }

        // /Lang entry in Catalog (PDF/UA requirement).
        $langRef = '';
        if ($this->lang !== null && $this->lang !== '') {
            // Avoid double-emission if PDF/A mode already injects /Lang.
            if ($this->pdfA === null) {
                $langRef = ' /Lang '.$this->pdfString($this->lang);
            }
        }

        $writer->setObject($catalogId, "<< /Type /Catalog /Pages $pagesId 0 R$namesRef$associatedRef$outlinesRef$pdfARef$taggedRef$openActionRef$pageModeRef$pageLayoutRef$pageLabelsRef$viewerPrefsRef$langRef >>");

        $writer->setRoot($catalogId);

        $meta = $info;
        $entries = [];
        foreach ($meta as $key => $value) {
            $entries[] = '/'.$key.' '.$this->pdfTextString((string) $value);
        }
        $infoId = $writer->addObject('<< '.implode(' ', $entries).' >>');
        $writer->setInfo($infoId);

        return $writer;
    }

    /**
     * Writes the groups of a page as forms. Added by Papyrus.
     *
     * @param  \SplObjectStorage<\Papyrus\Pdf\Engine\Image\PdfImage, int>  $images
     * @param  array<string, int>  $drawings  Forms that the groups may draw, by name
     * @return string The /XObject entries for the groups that the page itself draws
     */
    private function groupForms(Writer $writer, Page $page, string $content, string $shared, \SplObjectStorage $images, array $drawings = []): string
    {
        $ids = $drawings;
        foreach ($page->images() as $name => $image) {
            $ids[$name] = $images[$image];
        }
        $uses = static function (string $body) use (&$ids): string {
            preg_match_all('~^/(Grp\d+|Im\d+|Svg\d+) Do$~m', $body, $found);
            $entries = '';
            foreach (array_unique($found[1]) as $name) {
                $entries .= " /$name {$ids[$name]} 0 R";
            }

            return $entries;
        };
        $packed = $page->packedContent() !== null;
        foreach ($page->groups() as $name => $data) {
            Budget::check();
            $body = $packed ? (string) gzuncompress($data) : $data;
            $xObjects = $uses($body);
            if ($packed !== $this->compressStreams) {
                $data = $packed ? $body : (string) gzcompress($body, 6);
            }
            $ids[$name] = $writer->addObject(sprintf(
                "<< /Type /XObject /Subtype /Form /BBox [-32000 -32000 32000 32000] /Group << /S /Transparency /I true /CS /DeviceRGB >> "
                ."/Resources << %s /XObject <<%s >> >>%s /Length %d >>\nstream\n%s\nendstream",
                $shared,
                $xObjects,
                $this->compressStreams ? ' /Filter /FlateDecode' : '',
                strlen($data),
                $data,
            ));
        }
        preg_match_all('~^/(Grp\d+) Do$~m', $content, $found);
        $entries = '';
        foreach ($found[1] as $name) {
            $entries .= " /$name {$ids[$name]} 0 R";
        }

        return $entries;
    }

    /** @var \SplObjectStorage<PdfShading, int> Objects written by the current buildWriter() */
    private \SplObjectStorage $shadingIds;

    /** @var \SplObjectStorage<PdfExtGState, int> */
    private \SplObjectStorage $stateIds;

    /** @var array<string, int> body of a function → its object */
    private array $functionIds = [];

    /** Writes a shading and its functions, each of them once. Added by Papyrus. */
    private function shading(Writer $writer, PdfShading $shading): int
    {
        if (isset($this->shadingIds[$shading])) {
            return $this->shadingIds[$shading];
        }
        $function = $shading->function;
        if ($function instanceof PdfStitchingFunction) {
            $ids = [];
            foreach ($function->subFunctions as $sub) {
                $body = $sub->toDictBody();
                $ids[] = $this->functionIds[$body] ??= $writer->addObject($body);
            }
            $body = $function->toDictBody($ids);
        } else {
            $body = $function->toDictBody();
        }
        $functionId = $this->functionIds[$body] ??= $writer->addObject($body);

        return $this->shadingIds[$shading] = $writer->addObject($shading->toDictBody($functionId));
    }

    /**
     * The group that a soft mask takes its lightness from. Added by Papyrus.
     *
     * @param  array{float, float, float, float}  $box
     */
    private function maskForm(Writer $writer, PdfShading $shading, array $box): int
    {
        return $writer->addObject(sprintf(
            "<< /Type /XObject /Subtype /Form /BBox [%s] /Group << /S /Transparency /CS /DeviceRGB >> "
            ."/Resources << /Shading << /Sh %d 0 R >> >> /Length 6 >>\nstream\n/Sh sh\nendstream",
            implode(' ', array_map($this->fmt(...), $box)),
            $this->shading($writer, $shading),
        ));
    }

    /**
     * The resources of a form drawn on a canvas page: fonts, images and graphics states.
     *
     * @param  \SplObjectStorage<PdfFont, int>  $fonts
     * @param  \SplObjectStorage<\Papyrus\Pdf\Engine\Image\PdfImage, int>  $images
     */
    private function canvasResources(Writer $writer, Page $canvas, \SplObjectStorage $fonts, \SplObjectStorage $images): string
    {
        $font = '';
        foreach ($canvas->embeddedFonts() as $name => $f) {
            $font .= sprintf(' /%s %d 0 R', $name, $fonts[$f]);
        }
        $image = '';
        foreach ($canvas->images() as $name => $img) {
            $image .= sprintf(' /%s %d 0 R', $name, $images[$img]);
        }
        $state = '';
        foreach ($canvas->extGStates() as $name => $gs) {
            $maskForm = $gs->mask === null ? null : $this->maskForm($writer, $gs->mask, $gs->maskBox ?? [0.0, 0.0, 0.0, 0.0]);
            $state .= sprintf(' /%s %d 0 R', $name, $writer->addObject($gs->toDictBody($maskForm)));
        }
        // A drawing may also use shadings, patterns and groups.
        $shading = '';
        foreach ($canvas->shadings() as $name => $s) {
            $shading .= sprintf(' /%s %d 0 R', $name, $this->shading($writer, $s));
        }
        $pattern = '';
        foreach ($canvas->patterns() as $name => $p) {
            $pattern .= sprintf(' /%s %d 0 R', $name, $writer->addObject($p->toDictBody($this->shading($writer, $p->shading))));
        }
        if ($canvas->groups() !== []) {
            $shared = [];
            foreach (['Font' => $font, 'ExtGState' => $state, 'Shading' => $shading, 'Pattern' => $pattern] as $kind => $entries) {
                if ($entries !== '') {
                    $shared[] = "/$kind ".$writer->addObject("<<$entries >>").' 0 R';
                }
            }
            $image .= $this->groupForms($writer, $canvas, $canvas->buildContentStream(), implode(' ', $shared), $images);
        }
        $more = ($shading === '' ? '' : ' /Shading <<'.$shading.' >>').($pattern === '' ? '' : ' /Pattern <<'.$pattern.' >>');

        return '<< /Font <<'.$font.' >> /XObject <<'.$image.' >> /ExtGState <<'.$state.' >>'.$more.' >>';
    }

    /**
     * Serialize the document to a file. Returns the number of bytes written.
     * Uses streaming Writer::toStream to avoid a full-document copy in
     * string memory.
     */
    public function toFile(string $path): int
    {
        $fp = fopen($path, 'w+b');
        if ($fp === false) {
            throw new \RuntimeException('Failed to open ' . $path . ' for writing');
        }
        try {
            return $this->toStream($fp);
        } finally {
            fclose($fp);
        }
    }

    /**
     * Streaming PDF output to an external stream resource.
     *
     * Use cases: large PDFs (thousands of pages), HTTP responses without
     * holding the full document in memory, file output without double
     * buffering.
     *
     * Currently emits the final document to the stream — objects are still
     * accumulated in memory but the final assembly is streamed. Full
     * per-object streaming requires a deeper API rewrite.
     *
     * @param  resource  $stream
     * @return int  bytes written
     */
    public function toStream($stream): int
    {
        $writer = $this->buildWriter();

        return $writer->toStream($stream);
    }

    /**
     * Emit the outline tree (bookmarks panel). Takes the flat
     * $outlineEntries and builds a nested structure by level via a stack:
     *  - Level 1 → child of Outlines root.
     *  - Level N+1 → child of last level-N entry.
     *  - Skip-levels (1→3) treated as 1→2 (no virtual filler).
     *
     * @param  \SplObjectStorage<Page, int>  $pageObjectIdMap
     */
    private function emitOutlineTree(Writer $writer, \SplObjectStorage $pageObjectIdMap): int
    {
        $count = count($this->outlineEntries);

        // Step 1: reserve IDs.
        $entryIds = [];
        for ($i = 0; $i < $count; $i++) {
            $entryIds[$i] = $writer->reserveObject();
        }
        $outlinesId = $writer->reserveObject();

        // Step 2: compute hierarchy.
        // parents[i] = index of parent entry, or null for top-level.
        // children[parentIdx] = list<childIdx>.
        $parents = [];
        $children = [];
        $stack = []; // stack of [entryIdx, level]
        foreach ($this->outlineEntries as $i => $entry) {
            $level = $entry['level'];
            while ($stack !== [] && end($stack)[1] >= $level) {
                array_pop($stack);
            }
            $parentIdx = $stack === [] ? null : end($stack)[0];
            $parents[$i] = $parentIdx;
            if ($parentIdx === null) {
                $children[-1] = $children[-1] ?? [];
                $children[-1][] = $i;
            } else {
                $children[$parentIdx] = $children[$parentIdx] ?? [];
                $children[$parentIdx][] = $i;
            }
            $stack[] = [$i, $level];
        }
        $topLevel = $children[-1] ?? [];

        // Step 3: emit each entry.
        foreach ($this->outlineEntries as $i => $entry) {
            $parentIdx = $parents[$i];
            $parentRef = $parentIdx === null
                ? $outlinesId.' 0 R'
                : $entryIds[$parentIdx].' 0 R';

            // Find siblings (same parent's children list).
            $siblings = $parentIdx === null ? $topLevel : ($children[$parentIdx] ?? []);
            $position = array_search($i, $siblings, strict: true);
            $prevRef = ($position !== false && $position > 0)
                ? $entryIds[$siblings[$position - 1]].' 0 R'
                : null;
            $nextRef = ($position !== false && $position < count($siblings) - 1)
                ? $entryIds[$siblings[$position + 1]].' 0 R'
                : null;

            // First/Last child.
            $myChildren = $children[$i] ?? [];
            $firstChildRef = $myChildren !== [] ? $entryIds[$myChildren[0]].' 0 R' : null;
            $lastChildRef = $myChildren !== [] ? $entryIds[$myChildren[count($myChildren) - 1]].' 0 R' : null;

            // Count of descendants (positive — open by default).
            $countDesc = $this->countDescendants($i, $children);

            $pageObjId = $pageObjectIdMap[$entry['page']];
            $dest = sprintf('[%d 0 R /XYZ %s %s 0]',
                $pageObjId, $this->fmt($entry['x']), $this->fmt($entry['y']));

            $parts = [
                '/Title '.$this->pdfTextString($entry['title']),
                '/Parent '.$parentRef,
                '/Dest '.$dest,
            ];
            if ($prevRef !== null) {
                $parts[] = '/Prev '.$prevRef;
            }
            if ($nextRef !== null) {
                $parts[] = '/Next '.$nextRef;
            }
            if ($firstChildRef !== null) {
                $parts[] = '/First '.$firstChildRef;
                $parts[] = '/Last '.$lastChildRef;
                $parts[] = '/Count '.$countDesc;
            }
            // Optional /C (color RGB) + /F (style flags).
            if (! empty($entry['color'])) {
                [$r, $g, $b] = $this->hexToRgb01((string) $entry['color']);
                $parts[] = sprintf('/C [%s %s %s]',
                    $this->fmt($r), $this->fmt($g), $this->fmt($b));
            }
            $flags = 0;
            if (! empty($entry['italic'])) {
                $flags |= 1;
            }
            if (! empty($entry['bold'])) {
                $flags |= 2;
            }
            if ($flags !== 0) {
                $parts[] = '/F '.$flags;
            }
            $writer->setObject($entryIds[$i], '<< '.implode(' ', $parts).' >>');
        }

        // Step 4: emit Outlines root.
        $topCount = count($topLevel);
        $totalDesc = 0;
        foreach ($topLevel as $idx) {
            $totalDesc += 1 + $this->countDescendants($idx, $children);
        }
        $rootParts = ['/Type /Outlines'];
        if ($topLevel !== []) {
            $rootParts[] = '/First '.$entryIds[$topLevel[0]].' 0 R';
            $rootParts[] = '/Last '.$entryIds[$topLevel[count($topLevel) - 1]].' 0 R';
            $rootParts[] = '/Count '.$totalDesc;
        }
        $writer->setObject($outlinesId, '<< '.implode(' ', $rootParts).' >>');

        return $outlinesId;
    }

    /**
     * Recursive count of descendants for the outline entry /Count field.
     *
     * @param  array<int, list<int>>  $children
     */
    private function countDescendants(int $idx, array $children): int
    {
        $myChildren = $children[$idx] ?? [];
        $count = count($myChildren);
        foreach ($myChildren as $childIdx) {
            $count += $this->countDescendants($childIdx, $children);
        }

        return $count;
    }

    /**
     * @return array{0: float, 1: float, 2: float} "#rrggbb" or "#rgb" as 0..1 components
     */
    private function hexToRgb01(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return [hexdec(substr($hex, 0, 2)) / 255, hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255];
    }

    /**
     * Escape a string for a PDF literal: wrap in `()`, escape `(`, `)`, `\`.
     * Used for URIs and name values in the Names tree.
     */
    private function pdfString(string $s): string
    {
        // Escaped, and then copied into the object around it.
        Budget::need(8 * strlen($s));

        return '('.strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']).')';
    }

    /**
     * Encodes a PDF *text string* (ISO 32000-1 §7.9.2.2).
     *
     * A literal string is read as PDFDocEncoding, so UTF-8 bytes for
     * anything outside ASCII surface as mojibake in every viewer — a
     * Cyrillic /Info Author showed up as `ÐžÐžÐž`. Non-ASCII therefore goes
     * out as UTF-16BE with a byte order mark, which the spec defines for
     * exactly this case.
     *
     * Used only where the spec says "text string": /Info values, outline
     * titles, tooltips, alternate descriptions. URIs, file specifications
     * and ICC profile names keep the literal form — they are ASCII strings
     * by definition, and UTF-16 would break them.
     */
    private function pdfTextString(string $s): string
    {
        if (preg_match('/[^\x20-\x7E\x09\x0A\x0D]/', $s) !== 1) {
            return $this->pdfString($s);
        }
        // Up to four digits for a byte, in a few copies.
        Budget::need(16 * strlen($s));

        $utf16 = mb_convert_encoding($s, 'UTF-16BE', 'UTF-8');

        return '<'.strtoupper(bin2hex("\xFE\xFF".$utf16)).'>';
    }

    /**
     * For /Dest references — use bytestring form `(name)` consistently
     * with the Names tree (matches ISO 32000-1 §12.3.2.3 — destinations
     * referenced by name resolve via /Names).
     */
    private function pdfNameString(string $name): string
    {
        return $this->pdfString($name);
    }

    /**
     * Format a float without trailing zeros and with a locale-independent
     * decimal separator.
     */
    private function fmt(float $n): string
    {
        if ((int) $n == $n) {
            return (string) (int) $n;
        }

        return rtrim(rtrim(sprintf('%.4f', $n), '0'), '.');
    }
}
