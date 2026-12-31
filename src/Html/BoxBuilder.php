<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Text;
use Papyrus\Asset\AssetLoader;
use Papyrus\Barcode\Barcodes;
use Papyrus\Barcode\Symbol;
use Papyrus\Css\Cascade;
use Papyrus\Css\Declaration;
use Papyrus\Css\Parser;
use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\BoxNotes;
use Papyrus\Layout\Floats;
use Papyrus\Layout\Footnote;
use Papyrus\Layout\FootnoteNumber;
use Papyrus\Layout\PageNeeds;
use Papyrus\Limits;
use Papyrus\Paint\Image;
use Papyrus\PapyrusException;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\CounterFormat;
use Papyrus\Style\Length;
use Papyrus\Style\PageCounter;

/**
 * Turns a document into the box tree: a block's children are all block-level or all inline-level.
 *
 * An inline element with a block inside is split around it, as CSS does: the block becomes a
 * sibling of the inline parts and takes over the element's link. Only the first part keeps the
 * left margin, border and padding, and only the last keeps the right ones.
 */
final class BoxBuilder
{
    private const string HTML = 'http://www.w3.org/1999/xhtml';

    private const array NEVER_RENDERED = [
        'head', 'script', 'style', 'template', 'title', 'meta', 'link', 'datalist', 'param', 'source', 'track',
    ];

    /** Unsupported elements => whether their content is shown instead */
    private const array UNSUPPORTED = [
        'iframe' => false, 'embed' => false, 'input' => false, 'select' => false,
        'video' => true, 'audio' => true, 'canvas' => true, 'object' => true, 'textarea' => true,
        'button' => true, 'progress' => true, 'meter' => true,
    ];

    private const int MAX_TITLE = 1000;

    private const array SCHEMES = ['http', 'https', 'mailto', 'tel'];

    private Cascade $cascade;

    private HTMLDocument $document;

    /** @var \WeakMap<ComputedStyle, ComputedStyle> parent style => style of its anonymous blocks */
    private \WeakMap $anonymous;

    /** @var \WeakMap<ComputedStyle, ComputedStyle> style of an anonymous block => the same without text-indent */
    private \WeakMap $unindented;

    /** @var list<Declaration> */
    private readonly array $blockDeclarations;

    private readonly TableFixup $tables;

    private Generator $generator;

    private ?Contents $toc = null;

    private ?HeadingLabels $labels = null;

    /** @var array<int|string, Box> boxes of running elements that had an id, which are not in the tree */
    private array $aside = [];

    /** @var array<int|string, true> ids that went to the headings the table of contents lists */
    private array $claimed = [];

    /** Whether a table of contents has rows, which may have to go */
    private bool $contents = false;

    /** @var list<array{Box, list<string|object>}> Text boxes of ::before and ::after that wait for targets */
    private array $deferred = [];

    /** Strings and running elements set so far, and the bytes of the strings */
    private int $marks = 0;

    private int $strings = 0;

    /** Page counter changes so far; their place in the document decides among those on one page */
    private int $pageChanges = 0;

    /** @var \SplObjectStorage<Element, array{int|null, string}>|null where the parts of Document::pageNumbering() begin */
    private ?\SplObjectStorage $parts = null;

    /** @var array<int, true> the elements of $parts that have their mark */
    private array $started = [];

    /** Whether the boxes being built are those of a running element */
    private bool $running = false;

    /** @var list<Footnote> */
    private array $footnotes = [];

    /** Whether the boxes being built are those of a footnote */
    private bool $inFootnote = false;

    private FootnoteMode $footnoteMode = FootnoteMode::Counted;

    /** What the ids of calls and notes begin with, once there are any */
    private ?string $footnotePrefix = null;

    /** @var array<string, int> ids already given to a box, with the state of the counters there */
    private array $ids = [];

    /** @var array<string, true>|null every id and anchor name in the document, once a link asks */
    private ?array $targets = null;

    /** Whether anything floats or clears floats */
    private bool $floats = false;

    /** @var \WeakMap<ComputedStyle, ComputedStyle> style of the element around a float => style of what stands for it in the text */
    private \WeakMap $holders;

    private readonly PercentageHeights $heights;

    private int $elements = 0;

    /** Bytes of bookmark titles so far */
    private int $titles = 0;

    private int $barcodes = 0;

    private int $barcodeModules = 0;

    /** @var array<string, Symbol|string> Codes already made, or why one cannot be, by type, level and value */
    private array $symbols = [];

    /** The number of the last list item, and what the next one adds */
    private int $number = 0;

    private int $step = 1;

    public function __construct(
        private readonly AssetLoader $assets,
        private readonly Warnings $warnings,
        private readonly Limits $limits = new Limits(),
        private readonly ?string $baseUrl = null,
    ) {
        if ($baseUrl !== null && preg_match('~^https?://[^/?#\s]+[^\s]*$~iD', $baseUrl) !== 1) {
            throw new PapyrusException('The base URL must be an absolute http or https URL.');
        }
        $this->blockDeclarations = (new Parser($warnings))->parseInline('display: block');
        $this->heights = new PercentageHeights($this->restyle(...), $this->isBlank(...));
        $this->tables = new TableFixup(
            fn (string $css, ComputedStyle $parent): ComputedStyle => $this->cascade->compute((new Parser($this->warnings))->parseInline($css), $parent),
            $this->restyle(...),
            $this->matters(...),
            $this->normalize(...),
        );
    }

    /**
     * The box of the root element.
     *
     * @param  \SplObjectStorage<Element, array{int|null, string}>|null  $parts  number and format by element
     */
    public function build(HTMLDocument $document, Cascade $cascade, ?Contents $contents = null, ?\SplObjectStorage $parts = null, ?HeadingLabels $labels = null, FootnoteMode $footnotes = FootnoteMode::Counted): Box
    {
        $this->parts = $parts;
        $this->footnoteMode = $footnotes;
        $this->footnotes = [];
        $this->footnotePrefix = null;
        $this->inFootnote = false;
        $this->started = [];
        $this->toc = $contents;
        $this->labels = $labels;
        $this->aside = $this->claimed = [];
        $this->document = $document;
        $this->cascade = $cascade;
        $this->anonymous = new \WeakMap();
        $this->unindented = new \WeakMap();
        $this->holders = new \WeakMap();
        $this->floats = false;
        $this->ids = [];
        $this->targets = null;
        $this->elements = $this->number = 0;
        $this->titles = 0;
        $this->barcodes = $this->barcodeModules = 0;
        $this->symbols = [];
        $this->step = 1;
        $this->generator = new Generator(new Counters($this->warnings, $this->limits), $this->warnings);
        $this->deferred = [];
        $this->contents = false;
        $this->marks = $this->strings = $this->pageChanges = 0;
        $this->running = false;

        // At the root, so that headings in different sections count on.
        foreach ($labels?->counters() ?? [] as $counter) {
            $this->generator->counters->apply(new ComputedStyle(counterReset: [[$counter, 0]]), 0);
        }

        $boxes = [];
        if ($document->documentElement !== null) {
            $this->element($document->documentElement, null, 1, $boxes);
        }

        if ($parts !== null && count($this->started) < count($parts)) {
            $this->warnings->add('Page numbering: an element that starts a part is not shown, so that part does not start');
        }

        // The root is always a block, so there is no box only when it is not displayed.
        $root = $boxes[0] ?? new Box(BoxKind::Block, new ComputedStyle(display: 'block'));
        $left = $this->contents ? TableOfContents::prune($root, $this->aside, $this->ids, $this->claimed) : [];
        if ($this->marks > 0) {
            LooseMarks::place($root);
        }
        $numbers = (new References($this->generator->counters, $this->warnings, $this->limits))
            ->resolve($root, $this->deferred, $this->ids, $this->target(...), $left, $this->aside);
        if ($numbers !== [] || $this->marks > 0 || $this->footnotes !== []) {
            $notes = $root->notes ??= new BoxNotes;
            $notes->needs = new PageNeeds($numbers, $this->marks > 0, $this->pageChanges > 0, $this->footnotes);
        }

        // Last, as it replaces boxes: the steps above look for some of them.
        $root = $this->heights->resolve($root);
        if ($this->floats) {
            FloatNotes::mark($root);
        }

        return $root;
    }

    /** @param list<Box> $out receives the element's boxes: none, one, or the parts of a split inline */
    private function element(Element $element, ?ComputedStyle $parent, int $depth, array &$out): void
    {
        Budget::check();
        if ($depth > $this->limits->maxDepth) {
            throw new PapyrusException("The document is nested more than {$this->limits->maxDepth} elements deep.");
        }
        if (++$this->elements > $this->limits->maxElements) {
            throw new PapyrusException("The document has more than {$this->limits->maxElements} elements.");
        }
        $name = $element->localName;
        $isHtml = $element->namespaceURI === self::HTML;
        if ($isHtml && in_array($name, self::NEVER_RENDERED, true)) {
            return;
        }
        $style = $this->style($element, $parent);
        if ($style->display === 'none' || ($name === 'dialog' && ! $element->hasAttribute('open'))) {
            return;
        }
        // The counter of numberHeadings() that this element counts. Given apart from the style, as a
        // style of its own for every heading would cost much memory.
        $counter = $this->labels !== null && $this->labels->elements->offsetExists($element) ? $this->labels->elements[$element] : null;
        if (($style->placement->running ?? null) !== null && ! $this->running && ! $this->inFootnote && $parent !== null && $name !== 'body') {
            $this->running($element, $style, $parent, $depth, $out, $counter);

            return;
        }
        if (($style->placement->footnote ?? null) !== null) {
            if ($parent !== null && $name !== 'body' && $this->canHoldFootnotes()) {
                $this->footnote($element, $style, $parent, $depth, $out, $counter);

                return;
            }
            $style = $this->withoutFootnote($style, $name === 'body');
            if ($style->display === 'inline') {
                // The note is not part of the word before it.
                $out[] = $this->text(' ', $style);
            }
        }
        if ($this->inFootnote) {
            $style = $this->inFootnote($style);
        }
        $this->generator->counters->apply($style, $depth, $counter);
        // A column outside a table is left out of the pages, so it cannot start a part.
        $stray = in_array($style->display, ['table-column', 'table-column-group'], true)
            && ! in_array($parent?->display, ['table', 'table-column-group'], true);
        $page = $this->pageMark($style, $stray ? null : $element);
        $start = count($out);
        $this->generate($element, $style, $parent, $depth, $out);
        if ($page !== null) {
            $box = $out[$start] ?? null;
            // Text and line breaks are not looked for on the pages.
            if ($box === null || $box->kind === BoxKind::Text || $box->kind === BoxKind::LineBreak) {
                $box = $this->emptyAnchor(null, $style);
                array_splice($out, $start, 0, [$box]);
            }
            $this->mark($box, $page);
        }
        if ($style->placement?->float !== null) {
            $this->float($out, $start, $parent ?? $style);
        }
        // Elements without content still set their strings.
        if ($style->stringSet !== [] && $isHtml && in_array($name, ['img', 'br', 'wbr', 'barcode'], true)) {
            $anchor = $this->emptyAnchor(null, $style);
            $notes = $anchor->notes = new BoxNotes;
            $notes->marks = $this->strings($element, $style, []);
            array_splice($out, $start, 0, [$anchor]);
        }
        $this->generator->counters->leave($depth);
    }

    /**
     * A float stands in the text around it, or between blocks in a block made for such text
     * (CSS 2.2, 9.5.1, rule 4).
     *
     * @param  list<Box>  $out
     * @param  int  $from  The first box of the element
     */
    private function float(array &$out, int $from, ComputedStyle $parent): void
    {
        $boxes = [];
        while (count($out) > $from && ($box = array_pop($out)) !== null) {
            $boxes[] = $box;
        }
        foreach (array_reverse($boxes) as $box) {
            if ($box->kind === BoxKind::Block) {
                if ($box->style->breakBefore === 'page' || $box->style->breakAfter === 'page') {
                    $this->warnings->add('Ignored a page break before or after a float');
                }
                $holder = new Box(BoxKind::Float, $this->holders[$parent] ??= $this->emptyAnchor(null, $parent)->style);
                $holder->children = [$box];
                $box = $holder;
            }
            $out[] = $box;
        }
    }

    /**
     * The mark for what a style does to the page counter, which the layout into pages reads.
     *
     * @param  Element|null  $element  Null for a pseudo-element, which starts no part
     * @return array{'page', int, array{int|null, int|null, int|null, string|null}}|null
     */
    private function pageMark(ComputedStyle $style, ?Element $element = null): ?array
    {
        $part = $element === null ? null : $this->parts[$element] ?? null;
        if ($part === null && $style->counterReset === [] && $style->counterIncrement === [] && $style->counterSet === []) {
            return null;
        }
        foreach ([...$style->counterReset, ...$style->counterIncrement, ...$style->counterSet] as [$name]) {
            if ($name === 'pages') {
                $this->warnings->add('The "pages" counter is the number of pages of the document and cannot be changed');
            }
        }
        $change = PageCounter::change($style);
        // The setting is an explicit call, so it wins over the stylesheet for the number.
        if ($part !== null && $part[0] !== null) {
            $change = [null, null, $part[0]];
        }
        if ($change === null && $part === null) {
            return null;
        }
        if ($this->running) {
            $this->warnings->add('Ignored "page" counter changes inside a running element');

            return null;
        }
        // The parts, at most 100, do not fail because the document used the limit up.
        if (++$this->marks > $this->limits->maxStringSets && $part === null) {
            $this->warnings->add('Ignored "page" counter changes: too many (Limits::$maxStringSets)');

            return null;
        }

        if ($part !== null) {
            $this->started[spl_object_id($element)] = true;
        }
        [$reset, $increment, $set] = $change ?? [null, null, null];

        return ['page', ++$this->pageChanges, [$reset, $increment, $set, $part[1] ?? null]];
    }

    /** @param array{'page', int, array{int|null, int|null, int|null, string|null}} $mark */
    private function mark(Box $box, array $mark): void
    {
        $notes = $box->notes ??= new BoxNotes;
        $notes->marks[] = $mark;
    }

    /** @param list<Box> $out */
    private function generate(Element $element, ComputedStyle $style, ?ComputedStyle $parent, int $depth, array &$out): void
    {
        $name = $element->localName;
        $isHtml = $element->namespaceURI === self::HTML;
        if (! $isHtml && ($name === 'svg' || $name === 'math')) {
            $this->warnings->add("Unsupported element <$name>");
            if ($name === 'svg') {
                $this->anchor($element, $style, $out);

                return;
            }
        }
        $shown = $isHtml ? self::UNSUPPORTED[$name] ?? null : null;
        if ($shown !== null && ! ($name === 'input' && strcasecmp($element->getAttribute('type') ?? '', 'hidden') === 0)) {
            $this->warnings->add("Unsupported element <$name>");
        }
        if ($shown === false) {
            $this->anchor($element, $style, $out);

            return;
        }

        if ($name === 'br' || $name === 'wbr') {
            $this->anchor($element, $style, $out);
            $out[] = $name === 'br' ? new Box(BoxKind::LineBreak, $style) : $this->text("\u{200B}", $style);
        } elseif ($name === 'img' && $isHtml) {
            $this->image($element, $style, $parent ?? $style, $out);
        } elseif ($name === 'barcode' && $isHtml) {
            $this->barcode($element, $style, $parent ?? $style, $out);
        } else {
            $this->container($element, $style, $depth, $out, $parent ?? $style);
        }
    }

    /**
     * position: running() leaves only a mark in the flow, from which element() takes the box.
     *
     * @param  list<Box>  $out
     */
    private function running(Element $element, ComputedStyle $style, ComputedStyle $parent, int $depth, array &$out, ?string $counter): void
    {
        $name = (string) $style->placement?->running;
        $display = $style->display === 'table' ? 'table' : 'block';
        $boxes = [];
        $this->generator->counters->apply($style, $depth, $counter);
        // Before the element's own content: it changes the page where the element stood.
        $page = $this->pageMark($style, $element);
        $this->running = true;
        $this->generate($element, $this->restyle($style, ['display' => $display, 'placement' => null]), $parent, $depth, $boxes);
        $this->generator->counters->leave($depth);
        $this->running = false;
        if (count($boxes) === 1 && $boxes[0]->kind === BoxKind::Block) {
            $holder = $boxes[0];
        } else {
            $holder = new Box(BoxKind::Block, $this->anonymous($parent));
            $holder->children = $this->normalize($parent, $boxes);
        }
        $holder = $this->heights->apart($holder);
        if ($this->floats) {
            FloatNotes::mark($holder);
        }

        // The running element repeats on pages, so links lead to where it stood.
        $marks = [];
        $count = 0;
        $stack = [$holder];
        while (($box = array_pop($stack)) !== null) {
            if ($box->id !== null) {
                $this->aside[$box->id] = $box;
                $marks[] = ['id', $box->id, ''];
            }
            $box->id = $box->bookmarkLevel = null;
            if ($box->notes !== null) {
                $box->notes->marks = [];
            }
            $count++;
            array_push($stack, ...$box->children);
        }
        $many = ++$this->marks > $this->limits->maxStringSets;
        if ($count > $this->limits->maxRunningBoxes) {
            $this->warnings->add('Left out a running element with too much in it (Limits::$maxRunningBoxes)');
        } elseif ($many) {
            $this->warnings->add('Ignored running elements and strings: too many (Limits::$maxStringSets)');
        }
        if ($count <= $this->limits->maxRunningBoxes && ! $many) {
            $marks[] = ['running', $name, $holder];
        }
        if ($page !== null) {
            $marks[] = $page;
        }
        if ($marks !== []) {
            $anchor = $this->emptyAnchor(null, $parent);
            $notes = $anchor->notes = new BoxNotes;
            $notes->marks = $marks;
            $notes->loose = true;
            $out[] = $anchor;
        }
    }

    private function canHoldFootnotes(): bool
    {
        return ! $this->running && ! $this->inFootnote && $this->footnoteMode !== FootnoteMode::None;
    }

    /** The style of an element that cannot be a note, whose text then stays where it is. */
    private function withoutFootnote(ComputedStyle $style, bool $isBody): ComputedStyle
    {
        $this->warnings->add(match (true) {
            $isBody => 'Ignored "float: footnote" on the body',
            $this->inFootnote => 'A footnote inside a footnote is printed in the text of the outer one',
            default => 'Footnotes work in the text of the document only: in a header, a footer, a running element or a ::before or ::after, their text is printed in place',
        });

        return $this->restyle($style, ['placement' => null] + ($isBody || $style->display === 'none' ? [] : ['display' => 'inline']));
    }

    /** What an element cannot do in a footnote is taken out of its style. */
    private function inFootnote(ComputedStyle $style): ComputedStyle
    {
        $changes = [];
        if ($style->breakBefore === 'page' || $style->breakAfter === 'page') {
            $this->warnings->add('Ignored a page break in a footnote');
            $changes = ['breakBefore' => 'auto', 'breakAfter' => 'auto'];
        }
        if ($style->stringSet !== [] || ($style->placement->running ?? null) !== null) {
            $this->warnings->add('Ignored "string-set" and "position: running()" in a footnote');
            $changes['stringSet'] = [];
            if (($style->placement->running ?? null) !== null) {
                $changes['placement'] = null;
            }
        }

        return $changes === [] ? $style : $this->restyle($style, $changes);
    }

    /**
     * float: footnote leaves a call in the text. It carries the box of the note, which the layout
     * places at the bottom of the page that the call comes to stand on.
     *
     * @param  list<Box>  $out
     */
    private function footnote(Element $element, ComputedStyle $style, ComputedStyle $parent, int $depth, array &$out, ?string $counter): void
    {
        if (count($this->footnotes) >= $this->limits->maxFootnotes) {
            throw new PapyrusException("The document has more than {$this->limits->maxFootnotes} footnotes (Limits::\$maxFootnotes).");
        }
        $counters = $this->generator->counters;
        $counters->root(Counters::FOOTNOTE);
        $counters->apply($style, $depth, Counters::FOOTNOTE);
        if ($counter !== null) {
            $counters->apply(new ComputedStyle, $depth, $counter);
        }
        $page = $this->pageMark($style, $element);

        $numbers = [];
        // The call belongs to the text around it, the marker to the note.
        $call = $this->footnotePseudo($element, 'footnote-call', $parent, $depth + 1, $numbers) ?? $this->emptyAnchor(null, $parent);
        $marker = $this->footnotePseudo($element, 'footnote-marker', $style, $depth + 1, $numbers);

        $this->inFootnote = true;
        $boxes = [];
        $isReplaced = $element->namespaceURI === self::HTML && in_array($element->localName, ['img', 'barcode'], true);
        // A picture stands on a line, after the marker.
        $this->generate($element, $this->inFootnote($isReplaced ? $this->restyle($style, ['display' => 'inline', 'placement' => null]) : $style), $parent, $depth, $boxes);
        $this->inFootnote = false;
        $counters->leave($depth);
        if (count($boxes) === 1 && $boxes[0]->kind === BoxKind::Block && ! str_starts_with($boxes[0]->style->display, 'table') && ! self::holdsTable($boxes[0])) {
            $box = $boxes[0];
        } else {
            $box = new Box(BoxKind::Block, $this->anonymous($parent));
            $box->children = $this->normalize($parent, $boxes);
        }
        if ($marker !== null) {
            $this->putMarker($box, $marker);
        }
        $box = $this->heights->apart($box);
        if ($this->floats) {
            FloatNotes::mark($box);
        }

        if ($this->footnotePrefix === null) {
            $this->footnotePrefix = 'footnote-';
            while (array_any(array_keys($this->targets()), fn (int|string $id): bool => str_starts_with((string) $id, (string) $this->footnotePrefix))) {
                $this->footnotePrefix .= '-';
            }
        }
        $index = count($this->footnotes);
        $box->id ??= $this->footnotePrefix.($index + 1);
        $call->id = $this->footnotePrefix.'call-'.($index + 1);
        $call->link = '#'.$box->id;
        if ($marker !== null) {
            $marker->link = '#'.$call->id;
        }
        // target-text() may ask for what is in the note.
        $stack = [$box];
        while (($inside = array_pop($stack)) !== null) {
            if ($inside->id !== null) {
                $this->aside[$inside->id] = $inside;
            }
            array_push($stack, ...$inside->children);
        }

        $note = new Footnote($box, $index, $style->placement->footnote ?? 'auto');
        $note->numbers = $numbers;
        $this->footnotes[] = $note;
        $notes = $call->notes = new BoxNotes;
        $notes->footnote = $note;
        if ($page !== null) {
            $this->mark($call, $page);
        }
        $out[] = $call;
    }

    /**
     * @param  list<array{Box, list<string|FootnoteNumber>}>  $numbers  Receives the text that waits for the page
     */
    private function footnotePseudo(Element $element, string $which, ComputedStyle $parent, int $depth, array &$numbers): ?Box
    {
        $this->generator->depth = $depth;
        $this->generator->isNumberedByPage = $this->footnoteMode === FootnoteMode::ByPage;
        $pseudo = $this->cascade->pseudo($element, $which, $parent, $this->generator);
        $this->generator->isNumberedByPage = false;
        if ($pseudo === null) {
            return null;
        }
        ['style' => $style, 'content' => $content] = $pseudo;
        if ($style->display !== 'inline' || $style->placement !== null) {
            $this->warnings->add("\"::$which\" stands in the text: its \"display\", \"float\" and \"position\" are ignored");
            $style = $this->restyle($style, ['display' => 'inline', 'placement' => null]);
        }
        $box = new Box(BoxKind::Inline, $style);
        $text = $this->text(is_string($content) ? $content : '0', $style);
        $box->children = $content === '' ? [] : [$text];
        if ($which === 'footnote-marker') {
            $notes = $box->notes = new BoxNotes;
            $notes->pseudo = $which;
        }
        if (is_array($content)) {
            $known = array_values(array_filter($content, static fn (string|object $part): bool => is_string($part) || $part instanceof FootnoteNumber));
            if (array_any($known, static fn (string|object $part): bool => is_object($part))) {
                if (count($known) < count($content)) {
                    $this->warnings->add("Ignored target-counter() and target-text() in \"::$which\": footnotes are numbered by page");
                }
                $numbers[] = [$text, $known];
            } else {
                $this->deferred[] = [$text, $content];
            }
        }

        return $box;
    }

    /** At the start of the first paragraph, so that it does not get a line of its own. */
    private function putMarker(Box $note, Box $marker): void
    {
        $box = $note;
        while ($box->children !== [] && ! $box->hasInlineChildren()) {
            $box = $box->children[0];
            if ($box->marker !== null || str_starts_with($box->style->display, 'table') || self::holdsTable($box)
                || ($box->style->fontSize <= 0.0 && ($box->children[0]->kind ?? null) === BoxKind::Image)) {
                $line = new Box(BoxKind::Block, $this->anonymous($note->style));
                $line->children = [$marker];
                array_unshift($note->children, $line);

                return;
            }
        }
        array_unshift($box->children, $marker);
    }

    /** Whether a box begins with a table or its caption, beside which nothing can be put. */
    private static function holdsTable(Box $box): bool
    {
        return $box->children !== [] && str_starts_with($box->children[0]->style->display, 'table');
    }

    /**
     * The values of "string-set", read where the element's content begins.
     *
     * @param  list<Box>  $children
     * @return list<array{'string', string, string}>
     */
    private function strings(Element $element, ComputedStyle $style, array $children, ?int $counters = null): array
    {
        if ($this->running) {
            return [];
        }
        $marks = [];
        foreach ($style->stringSet as [$name, $parts]) {
            Budget::check();
            if (++$this->marks > $this->limits->maxStringSets) {
                $this->warnings->add('Ignored running elements and strings: too many (Limits::$maxStringSets)');
                break;
            }
            $max = $this->limits->maxMarginContent;
            $value = '';
            foreach ($parts as $part) {
                Budget::check();
                $value .= match ($part[0]) {
                    'string' => $part[1],
                    'attr' => $element->getAttribute($part[1]) ?? '',
                    'counter' => $this->generator->counter($part[1], $part[2], $part[3], $counters),
                    'content' => References::text($children, $part[1], $max, true),
                    default => '',
                };
                if (strlen($value) > $max) {
                    break;
                }
            }
            if (strlen($value) > $max || $this->strings + strlen($value) > $this->limits->maxGeneratedContent) {
                $this->warnings->add('Cut a "string-set" value that is too long (Limits::$maxMarginContent, $maxGeneratedContent)');
                $value = mb_strcut($value, 0, max(0, min($max, $this->limits->maxGeneratedContent - $this->strings)), 'UTF-8');
            }
            $this->strings += strlen($value);
            $marks[] = ['string', $name, $value];
        }

        return $marks;
    }

    /** The id an address inside the document points to: empty for its top, null for elsewhere. */
    private function target(string $href): ?string
    {
        $href = trim(mb_scrub($href, 'UTF-8'), "\x00..\x20");

        return str_starts_with($href, '#') ? substr($this->fragment(substr($href, 1)), 1) : null;
    }

    /** @param list<Box> $out */
    private function container(Element $element, ComputedStyle $style, int $depth, array &$out, ComputedStyle $around): void
    {
        $name = $element->localName;
        $isBlock = $style->display !== 'inline';
        if (in_array($style->display, ['table-row', 'table-row-group', 'table-header-group', 'table-footer-group', 'table-column', 'table-column-group'], true)) {
            foreach (['opacity' => $style->opacity < 1, 'transform' => $style->transform !== [], 'box-shadow' => $style->boxShadow !== [], 'mix-blend-mode' => $style->blendMode !== 'normal'] as $property => $set) {
                if ($set) {
                    $this->warnings->add("\"$property\" on table rows, row groups and columns is not supported");
                }
            }
        }
        $marker = $style->display === 'list-item' ? $this->marker($element, $style) : null;

        $list = $name === 'ol' || $name === 'ul' || $name === 'menu';
        $outer = [$this->number, $this->step];
        if ($list) {
            $this->startList($element, $style);
            $this->generator->counters->openList($this->number, $depth + 1);
        } elseif ($marker !== null || $style->display === 'list-item') {
            $this->generator->counters->item($this->number, $depth);
        }

        // Taken before the children, so that the first occurrence wins.
        $id = $this->id($element);
        $children = [];
        $this->pseudo($element, 'before', $style, $depth + 1, $children);
        // ::before often counts the element itself, so targets read the counters after it.
        if ($id !== null || $style->stringSet !== []) {
            $this->generator->counters->keep();
        }
        $counters = $this->generator->counters->now();
        if ($id !== null) {
            $this->ids[$id] = $counters;
        }
        // A closed <details> shows its summary only.
        $closed = $name === 'details' && ! $element->hasAttribute('open');
        $first = $closed ? $this->summary($element) : null;
        for ($node = $element->firstChild; $node !== null; $node = $node->nextSibling) {
            if ($closed && $node !== $first) {
                continue;
            }
            if ($node instanceof Element) {
                $this->element($node, $style, $depth + 1, $children);
            } elseif ($node instanceof Text && $node->data !== '') {
                $last = $children === [] ? null : $children[count($children) - 1];
                if ($last?->kind === BoxKind::Text && $last->style === $style) {
                    // Only a comment stands between the two.
                    $last->text .= $node->data;
                } else {
                    $children[] = $this->text($node->data, $style);
                }
            }
        }
        $this->pseudo($element, 'after', $style, $depth + 1, $children);
        $marks = [];
        if ($style->stringSet !== []) {
            $marks = $this->strings($element, $style, $children, $counters);
        }
        // Between the parts of a table, a loose mark would get a row or cell of its own.
        if ($this->marks > 0 && $this->tables->holdsParts($style)) {
            [$children, $kept] = $this->unhook($children);
            array_push($marks, ...$kept);
        }
        $children = $this->tables->children($style, $children);

        if ($list) {
            [$this->number, $this->step] = $outer;
        }

        $link = $name === 'a' ? $this->link($element) : null;
        $level = preg_match('/^h([1-6])$/D', $name, $match) === 1 ? (int) $match[1] : null;
        $title = $level === null ? '' : $this->title($children);
        if ($title !== '' && ($this->titles += strlen($title)) > $this->limits->maxBookmarkBytes) {
            $this->warnings->add('Left out headings from the bookmarks: their titles are too long (Limits::$maxBookmarkBytes)');
            $title = '';
        }

        if ($isBlock || ! array_any($children, static fn (Box $child): bool => $child->kind === BoxKind::Block)) {
            $box = new Box($isBlock ? BoxKind::Block : BoxKind::Inline, $style);
            $box->id = $id;
            $box->link = $link;
            $box->marker = $marker;
            $box->isBody = $name === 'body' && $isBlock;
            if ($style->display === 'table-cell' || $style->display === 'table-column' || $style->display === 'table-column-group') {
                $this->spans($element, $box);
            }
            $box->children = match (true) {
                ! $isBlock, $this->tables->holdsParts($style) => $children,
                default => $this->normalize($style, $children),
            };
            $boxes = [$style->display === 'table' ? $this->tables->wrap($box, $around) : $box];
        } else {
            $boxes = $this->split($style, $link, $children);
            if ($id !== null && $boxes !== []) {
                if ($boxes[0]->id === null) {
                    $boxes[0]->id = $id;
                } else {
                    // The first part has an id of its own.
                    array_unshift($boxes, $this->emptyAnchor($id, $style));
                }
            }
        }
        if ($link !== null && $this->floats) {
            foreach ($boxes as $box) {
                foreach ($box->kind === BoxKind::Inline ? Floats::in($box) : [] as $float) {
                    $float->link ??= $link;
                }
            }
        }
        if ($title !== '' && $boxes !== []) {
            $boxes[0]->bookmarkLevel = $level;
            $boxes[0]->bookmarkTitle = $title;
        }
        if ($marks !== [] && $boxes !== []) {
            $notes = $boxes[0]->notes ??= new BoxNotes;
            $notes->marks = [...$marks, ...$notes->marks];
        }
        $row = $this->toc !== null && isset($this->toc->rows[$element]) ? $this->toc->rows[$element] : null;
        if ($row !== null && $boxes !== []) {
            $notes = $boxes[0]->notes ??= new BoxNotes;
            $notes->contentsRow = $row;
            $this->contents = true;
        }
        array_push($out, ...$boxes);
    }

    private function spans(Element $element, Box $box): void
    {
        $name = $element->localName;
        $isCell = ($name === 'td' || $name === 'th') && $box->style->display === 'table-cell';
        $isColumn = ($name === 'col' || $name === 'colgroup') && $box->style->display !== 'table-cell';
        if ($isCell || $isColumn) {
            // The limits are those of HTML.
            $span = $this->integer($element, $isCell ? 'colspan' : 'span') ?? 1;
            $box->colSpan = $span < 1 ? 1 : min(1000, $span);
        }
        if ($isCell) {
            $span = $this->integer($element, 'rowspan') ?? 1;
            $box->rowSpan = $span < 0 ? 1 : min(65534, $span);
        }
    }

    private function style(Element $element, ?ComputedStyle $parent): ComputedStyle
    {
        $style = $this->cascade->style($element, $parent, PresentationalHints::of($element));
        $this->note($style);

        return $style;
    }

    private function note(ComputedStyle $style): void
    {
        $this->heights->note($style);
        $this->floats = $this->floats || $style->placement?->float !== null || $style->placement?->clear !== null;
    }

    private function summary(Element $details): ?Element
    {
        for ($child = $details->firstElementChild; $child !== null; $child = $child->nextElementSibling) {
            if ($child->localName === 'summary') {
                return $child;
            }
        }

        return null;
    }

    /**
     * Keeps the id of an element that has no box of its own reachable.
     *
     * @param  list<Box>  $out
     */
    private function anchor(Element $element, ComputedStyle $style, array &$out): void
    {
        $id = $this->id($element);
        if ($id !== null) {
            $out[] = $this->emptyAnchor($id, $style);
        }
    }

    private function emptyAnchor(?string $id, ComputedStyle $style): Box
    {
        $zero = new Length(0);
        $box = new Box(BoxKind::Inline, $this->restyle($style, [
            'display' => 'inline', 'marginLeft' => $zero, 'marginRight' => $zero, 'paddingLeft' => $zero,
            'paddingRight' => $zero, 'borderLeftWidth' => 0.0, 'borderRightWidth' => 0.0, 'placement' => null,
        ]));
        $box->id = $id;

        return $box;
    }

    private function text(string $text, ComputedStyle $style): Box
    {
        $box = new Box(BoxKind::Text, $style);
        $box->text = $text;

        return $box;
    }

    /** @param list<Box> $out */
    private function pseudo(Element $element, string $which, ComputedStyle $parent, int $depth, array &$out): void
    {
        $this->generator->depth = $depth;
        $pseudo = $this->cascade->pseudo($element, $which, $parent, $this->generator);
        if ($pseudo === null) {
            return;
        }
        ['style' => $style, 'content' => $content] = $pseudo;
        if (($style->placement->footnote ?? null) !== null) {
            $style = $this->withoutFootnote($style, false);
        }
        if ($this->inFootnote) {
            $style = $this->inFootnote($style);
        }
        $this->note($style);
        $box = new Box($style->display === 'inline' ? BoxKind::Inline : BoxKind::Block, $style);
        $notes = $box->notes = new BoxNotes;
        $notes->pseudo = $which;
        $page = $this->pageMark($style);
        if ($page !== null) {
            $this->mark($box, $page);
        }
        if (is_array($content)) {
            // A placeholder that is not blank, so that the box stays.
            $text = $this->text("\u{200B}", $style);
            $this->deferred[] = [$text, $content];
            $box->children = [$text];
        } else {
            $box->children = $content === '' ? [] : [$this->text($content, $style)];
        }
        if ($this->tables->holdsParts($style)) {
            $box->children = $this->tables->children($style, $box->children);
        }
        $out[] = $style->display === 'table' ? $this->tables->wrap($box, $parent) : $box;
        if ($style->placement?->float !== null) {
            $this->float($out, count($out) - 1, $parent);
        }
    }

    /**
     * Wraps runs of inline content that stand beside blocks in anonymous blocks.
     *
     * @param  list<Box>  $children
     * @return list<Box>
     */
    private function normalize(ComputedStyle $style, array $children): array
    {
        if (! array_any($children, static fn (Box $child): bool => $child->kind === BoxKind::Block)) {
            return $this->matters($children) ? $children : [];
        }
        $result = [];
        $run = [];
        $wrap = function () use ($style, &$result, &$run): void {
            if ($this->matters($run)) {
                $wrapper = new Box(BoxKind::Block, $result === [] ? $this->anonymous($style) : $this->laterAnonymous($style));
                $wrapper->children = $run;
                if ($this->marks > 0 && $this->onlyMarks($run)) {
                    $notes = $wrapper->notes = new BoxNotes;
                    $notes->loose = true;
                }
                $result[] = $this->heights->lookThrough($wrapper);
            }
            $run = [];
        };
        foreach ($children as $child) {
            if ($child->kind === BoxKind::Block) {
                $wrap();
                $result[] = $child;
            } else {
                $run[] = $child;
            }
        }
        $wrap();

        return $result;
    }

    /**
     * Takes the loose marks out of the children of a table or one of its parts, and gives them
     * to the next part, or else the one before.
     *
     * @param  list<Box>  $children
     * @return array{list<Box>, list<array{'string', string, string}|array{'running', string, Box}|array{'id', string, string}|array{'page', int, array{int|null, int|null, int|null, string|null}}>}
     *                                                  the children, and marks with no part to take them
     */
    private function unhook(array $children): array
    {
        $result = [];
        $marks = [];
        $part = null;
        foreach ($children as $child) {
            if ($child->notes?->loose) {
                array_push($marks, ...$child->notes->marks);

                continue;
            }
            // Columns and row groups without rows get no place on a page, so they cannot hold marks.
            if (LooseMarks::placeless($child)) {
                if ($child->notes !== null) {
                    array_push($marks, ...$child->notes->marks);
                    $child->notes->marks = [];
                }
            } elseif ($child->kind === BoxKind::Block) {
                if ($marks !== []) {
                    $notes = $child->notes ??= new BoxNotes;
                    $notes->marks = [...$marks, ...$notes->marks];
                    $marks = [];
                }
                $part = $child;
            }
            $result[] = $child;
        }
        if ($marks !== [] && $part !== null) {
            $notes = $part->notes ??= new BoxNotes;
            array_push($notes->marks, ...$marks);
            $marks = [];
        }

        return [$result, $marks];
    }

    /**
     * Whether the boxes are there for marks, or for running elements, and nothing else.
     *
     * @param  list<Box>  $run
     */
    private function onlyMarks(array $run): bool
    {
        return $this->isBlank($run) && $this->marked($run) > 0;
    }

    /**
     * @param  list<Box>  $boxes
     * @return int The number of boxes with marks, or -1 when one has an id that links need here
     */
    private function marked(array $boxes): int
    {
        $count = 0;
        foreach ($boxes as $box) {
            $loose = $box->notes->loose ?? false;
            $inside = $this->marked($box->children);
            if (($box->id !== null && ! $loose) || $inside < 0) {
                return -1;
            }
            $count += $inside + ($loose || ($box->notes->marks ?? []) !== [] ? 1 : 0);
        }

        return $count;
    }

    /**
     * Whether inline content must be kept: it shows something, or something may link to it.
     *
     * @param  list<Box>  $run
     */
    private function matters(array $run): bool
    {
        return ! $this->isBlank($run) || $this->hasAnchor($run);
    }

    /**
     * Whether the boxes would leave no trace in a line: only collapsible white space.
     *
     * @param  list<Box>  $boxes
     */
    private function isBlank(array $boxes): bool
    {
        foreach ($boxes as $box) {
            $style = $box->style;
            $blank = match ($box->kind) {
                BoxKind::Text => ! in_array($style->whiteSpace, ['pre', 'pre-wrap'], true)
                    && strspn($box->text, $style->whiteSpace === 'pre-line' ? " \t\r\f" : " \t\r\n\f") === strlen($box->text),
                BoxKind::Inline => ! $this->hasSides($style) && $this->isBlank($box->children),
                default => false,
            };
            if (! $blank) {
                return false;
            }
        }

        return true;
    }

    private function hasSides(ComputedStyle $style): bool
    {
        foreach ([$style->marginLeft, $style->marginRight, $style->paddingLeft, $style->paddingRight] as $length) {
            if ($length !== null && ($length->px !== 0.0 || $length->percent !== 0.0)) {
                return true;
            }
        }

        return $style->borderLeftWidth > 0 || $style->borderRightWidth > 0;
    }

    /** @param list<Box> $boxes */
    private function hasAnchor(array $boxes): bool
    {
        return array_any($boxes, fn (Box $box): bool => $box->id !== null || ($box->notes->marks ?? []) !== [] || $this->hasAnchor($box->children));
    }

    /**
     * Splits an inline element around the blocks inside it.
     *
     * @param  list<Box>  $children
     * @return list<Box>
     */
    private function split(ComputedStyle $style, ?string $link, array $children): array
    {
        /** @var list<Box|list<Box>> $parts */
        $parts = [];
        $run = [];
        foreach ($children as $child) {
            if ($child->kind !== BoxKind::Block) {
                $run[] = $child;

                continue;
            }
            if ($this->matters($run)) {
                $parts[] = $run;
            }
            $run = [];
            $child->link ??= $link;
            $parts[] = $child;
        }
        if ($this->matters($run)) {
            $parts[] = $run;
        }

        $runs = array_keys(array_filter($parts, is_array(...)));
        $first = $runs[0] ?? null;
        $last = $runs === [] ? null : $runs[count($runs) - 1];
        $boxes = [];
        foreach ($parts as $i => $part) {
            if ($part instanceof Box) {
                $boxes[] = $part;

                continue;
            }
            $cut = [];
            // Only the first part keeps the side the element starts on, which is the right one from right to left.
            [$atStart, $atEnd] = $style->direction === 'rtl' ? ['Right', 'Left'] : ['Left', 'Right'];
            if ($i !== $first) {
                $cut += ["margin$atStart" => new Length(0), "padding$atStart" => new Length(0), "border{$atStart}Width" => 0.0];
            }
            if ($i !== $last) {
                $cut += ["margin$atEnd" => new Length(0), "padding$atEnd" => new Length(0), "border{$atEnd}Width" => 0.0];
            }
            $box = new Box(BoxKind::Inline, $cut === [] ? $style : $this->restyle($style, $cut));
            $box->link = $link;
            $box->children = $part;
            $boxes[] = $box;
        }

        return $boxes;
    }

    private function anonymous(ComputedStyle $parent): ComputedStyle
    {
        return $this->anonymous[$parent] ??= $this->cascade->compute($this->blockDeclarations, $parent);
    }

    /** For runs after a block: only the first line of the whole element is indented (CSS Text 3, 8.1). */
    private function laterAnonymous(ComputedStyle $parent): ComputedStyle
    {
        $style = $this->anonymous($parent);
        if ($style->textIndent->px === 0.0 && $style->textIndent->percent === 0.0) {
            return $style;
        }

        return $this->unindented[$style] ??= $this->restyle($style, ['textIndent' => new Length(0)]);
    }

    /** @param array<string, mixed> $changes */
    private function restyle(ComputedStyle $style, array $changes): ComputedStyle
    {
        return new ComputedStyle(...[...get_object_vars($style), ...$changes]);
    }

    /** @param list<Box> $out */
    private function image(Element $element, ComputedStyle $style, ComputedStyle $parent, array &$out): void
    {
        $src = $element->getAttribute('src') ?? '';
        $image = trim($src) === '' ? null : $this->assets->image($src);
        $id = $this->id($element);
        // An image cannot be a part of a table, only stand in a cell.
        $isBlock = $style->display !== 'inline' && ! str_starts_with($style->display, 'table-');
        if ($image === null) {
            $this->alternative($element, $style, $id, $out);

            return;
        }

        $this->replaced($style, $parent, $id, $out, $image, null);
    }

    /**
     * What stands for an image or barcode that cannot be drawn: its alt text and its anchor.
     *
     * @param  list<Box>  $out
     */
    private function alternative(Element $element, ComputedStyle $style, ?string $id, array &$out): void
    {
        $alt = $element->getAttribute('alt') ?? '';
        if ($alt === '' && $id === null) {
            return;
        }
        $box = new Box($style->display !== 'inline' ? BoxKind::Block : BoxKind::Inline, $style);
        $box->id = $id;
        $box->children = $alt === '' ? [] : [$this->text($alt, $style)];
        $out[] = $box;
    }

    /**
     * A <barcode> is a replaced box like an image.
     *
     * @param  list<Box>  $out
     */
    private function barcode(Element $element, ComputedStyle $style, ComputedStyle $parent, array &$out): void
    {
        // The HTML parser ignores "/>" here, so what follows <barcode /> ends up inside it.
        if ($element->firstElementChild !== null || trim($element->textContent ?? '') !== '') {
            $this->warnings->add('Content inside <barcode> is not shown; close it with </barcode>');
        }
        $symbol = $this->symbol($element);
        $id = $this->id($element);
        if ($symbol === null) {
            $this->alternative($element, $style, $id, $out);

            return;
        }
        $text = $element->hasAttribute('text');
        if ($text && $symbol->label === '') {
            $this->warnings->add('The text attribute of <barcode> applies to code128 and ean13 only');
            $text = false;
        }
        $this->replaced($style, $parent, $id, $out, null, $symbol, $text);
    }

    /** The code of a <barcode>, or null after a warning when it cannot be drawn. */
    private function symbol(Element $element): ?Symbol
    {
        $limits = $this->limits;
        // Elements that fail count too, which bounds their encoding time and warnings.
        if (++$this->barcodes > $limits->maxBarcodes) {
            $this->warnings->add("Barcode not drawn: the document has more than {$limits->maxBarcodes} (Limits::\$maxBarcodes)");

            return null;
        }
        $value = $element->getAttribute('value') ?? '';
        if (strlen($value) > $limits->maxBarcodeBytes) {
            $this->warnings->add("Barcode not drawn: its value is longer than {$limits->maxBarcodeBytes} bytes (Limits::\$maxBarcodeBytes)");

            return null;
        }
        $type = strtolower(trim($element->getAttribute('type') ?? ''));
        $level = $type === 'qr' ? strtoupper(trim($element->getAttribute('error') ?? 'M')) : '';
        $tooMany = 'Barcode not drawn: its modules exceed Limits::$maxBarcodeModules or Limits::$maxTotalBarcodeModules';
        // Nothing more is encoded once the total is used up, so that refused codes cost no time.
        if ($this->barcodeModules > $limits->maxTotalBarcodeModules) {
            $this->warnings->add($tooMany);

            return null;
        }
        // Equal codes share one symbol. A digest, so that long values are not held twice.
        $key = hash('sha256', serialize([$type, $level, $value]), true);
        if (! isset($this->symbols[$key])) {
            try {
                $this->symbols[$key] = Barcodes::make($type, $value, $level);
            } catch (\InvalidArgumentException $e) {
                $this->symbols[$key] = $e->getMessage();
            }
        }
        $symbol = $this->symbols[$key];
        if (is_string($symbol)) {
            $this->warnings->add("Barcode not drawn: $symbol");

            return null;
        }
        $this->barcodeModules += $symbol->cells;
        if ($symbol->cells > $limits->maxBarcodeModules || $this->barcodeModules > $limits->maxTotalBarcodeModules) {
            $this->warnings->add($tooMany);

            return null;
        }

        return $symbol;
    }

    /**
     * An image or a barcode: the box that the line sizes from CSS and paints.
     *
     * @param  list<Box>  $out
     */
    private function replaced(ComputedStyle $style, ComputedStyle $parent, ?string $id, array &$out, ?Image $image, ?Symbol $symbol, bool $text = false): void
    {
        $isBlock = $style->display !== 'inline';
        if (! $isBlock) {
            $box = new Box(BoxKind::Image, $style);
            $box->image = $image;
            $box->barcode = $symbol;
            $box->barcodeText = $text;
            $box->id = $id;
            $out[] = $box;

            return;
        }

        $isFloat = $style->placement?->float !== null;
        // A block image is a block, which has the margins, around the image, which has the rest.
        $zero = new Length(0);
        $inner = new Box(BoxKind::Image, $this->restyle($style, [
            'display' => 'inline', 'marginTop' => $zero, 'marginRight' => $zero,
            'marginBottom' => $zero, 'marginLeft' => $zero, 'baselineShift' => 0.0, 'placement' => null,
        ]));
        $inner->image = $image;
        $inner->barcode = $symbol;
        $inner->barcodeText = $text;
        $wrapper = new Box(BoxKind::Block, $this->restyle($this->anonymous($parent), [
            'marginTop' => $style->marginTop,
            'marginRight' => $style->marginRight ?? $zero,
            'marginBottom' => $style->marginBottom,
            'marginLeft' => $style->marginLeft ?? $zero,
            'breakBefore' => $style->breakBefore,
            'breakAfter' => $style->breakAfter,
            'breakInside' => $style->breakInside,
            'visible' => $style->visible,
            'placement' => $style->placement,
            'direction' => $isFloat ? 'ltr' : $parent->direction,
            'textAlign' => match (true) {
                $isFloat => 'left',
                $style->marginLeft !== null && $style->marginRight !== null && str_starts_with($parent->textAlign, '-webkit-') => substr($parent->textAlign, 8),
                $style->marginLeft !== null && $style->marginRight !== null => $parent->direction === 'rtl' ? 'right' : 'left',
                $style->marginLeft !== null => 'left',
                $style->marginRight === null => 'center',
                default => 'right',
            },
            'textIndent' => $zero,
            // No strut, so that the line is exactly as high as the image.
            'fontSize' => 0.0,
            'lineHeight' => 0.0,
        ]));
        $wrapper->id = $id;
        $wrapper->children = [$inner];
        if ($isFloat) {
            $notes = $wrapper->notes = new BoxNotes;
            $notes->isReplaced = true;
        }
        $out[] = $this->heights->lookThrough($wrapper);
    }

    private function id(Element $element): ?string
    {
        $id = $this->toc !== null && isset($this->toc->ids[$element]) ? $this->toc->ids[$element] : $element->getAttribute('id') ?? '';
        if ($id === '' && $element->localName === 'a') {
            $id = $element->getAttribute('name') ?? '';
        }
        if ($id === '' || isset($this->ids[$id])) {
            return null;
        }
        $this->generator->counters->keep();
        $this->ids[$id] = $this->generator->counters->now();
        if ($this->toc !== null && isset($this->toc->ids[$element])) {
            $this->claimed[$id] = true;
        }

        return $id;
    }

    /** The link of an <a href>: "#" is the top of the document. */
    private function link(Element $element): ?string
    {
        $href = $element->getAttribute('href');
        if ($href === null) {
            return null;
        }
        $href = trim(mb_scrub($href, 'UTF-8'), "\x00..\x20");
        $href = (string) preg_replace('/[\x00-\x1f\x7f]+/', '', $href);
        if ($href === '') {
            return null;
        }
        if ($href[0] === '#') {
            return $this->fragment(substr($href, 1));
        }
        $href = str_replace(' ', '%20', $href);
        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $href, $match) === 1) {
            if (in_array(strtolower($match[1]), self::SCHEMES, true)) {
                return $href;
            }
            $this->warnings->add('Ignored link with unsupported scheme "'.substr(strtolower($match[1]), 0, 20).'"');

            return null;
        }
        if ($this->baseUrl === null) {
            $this->warnings->add('Ignored relative links: no base URL was given');

            return null;
        }

        return $this->absolute($this->baseUrl, $href);
    }

    /** An id may be written as it is or percent-encoded; as it is wins. */
    private function fragment(string $fragment): string
    {
        $targets = $this->targets();
        if (! isset($targets[$fragment])) {
            $fragment = mb_scrub(rawurldecode($fragment), 'UTF-8');
            if (strcasecmp($fragment, 'top') === 0 && ! isset($targets[$fragment])) {
                return '#';
            }
        }

        return "#$fragment";
    }

    /** @return array<string, true> every id and anchor name in the document */
    private function targets(): array
    {
        if ($this->targets === null) {
            $this->targets = [];
            foreach ($this->document->querySelectorAll('[id], a[name]') as $element) {
                $this->targets[(string) ($element->getAttribute('id') ?: $element->getAttribute('name'))] = true;
            }
        }

        return $this->targets;
    }

    /** Resolves a relative reference (RFC 3986 section 5.2). */
    private function absolute(string $base, string $href): string
    {
        preg_match('~^([^:]+:)(//[^/?#]*)([^?#]*)~', $base, $from);
        [, $scheme, $authority, $path] = $from + ['', '', '', ''];
        if (str_starts_with($href, '//')) {
            return $scheme.$href;
        }
        if (str_starts_with($href, '?')) {
            return $scheme.$authority.$path.$href;
        }
        $cut = strcspn($href, '?#');
        $target = substr($href, 0, $cut);
        if (! str_starts_with($target, '/')) {
            $slash = strrpos($path, '/');
            $target = ($slash === false ? '/' : substr($path, 0, $slash + 1)).$target;
        }
        $segments = [];
        $parts = explode('/', substr($target, 1));
        foreach ($parts as $i => $part) {
            if ($part === '..') {
                array_pop($segments);
            }
            if ($part !== '.' && $part !== '..') {
                $segments[] = $part;
            } elseif ($i === count($parts) - 1) {
                $segments[] = '';
            }
        }

        return $scheme.$authority.'/'.implode('/', $segments).substr($href, $cut);
    }

    /**
     * The collapsed text of a heading, without what is not displayed.
     *
     * @param  list<Box>  $boxes
     */
    private function title(array $boxes): string
    {
        // Some room for what is removed below.
        $text = str_replace(["\u{00AD}", "\u{200B}"], '', $this->textOf($boxes, 4 * self::MAX_TITLE));
        $text = trim((string) preg_replace('/[ \t\r\n\f]+/', ' ', $text), ' ');
        if (strlen($text) > self::MAX_TITLE) {
            $this->warnings->add('Shortened a very long heading in the bookmarks');
            $text = mb_strcut($text, 0, self::MAX_TITLE - 3, 'UTF-8').'…';
        }

        return $text;
    }

    /**
     * The text of the boxes, up to about $max bytes.
     *
     * @param  list<Box>  $boxes
     */
    private function textOf(array $boxes, int $max): string
    {
        $text = '';
        foreach ($boxes as $box) {
            $left = $max - strlen($text);
            if ($left <= 0) {
                break;
            }
            if (Footnote::calledBy($box) !== null) {
                continue;
            }
            $text .= match ($box->kind) {
                BoxKind::Text => mb_strcut($box->text, 0, $left, 'UTF-8'),
                BoxKind::LineBreak => ' ',
                BoxKind::Block => ' '.$this->textOf($box->children, $left).' ',
                default => $this->textOf($box->children, $left),
            };
        }

        return $text;
    }

    private function startList(Element $element, ComputedStyle $style): void
    {
        $ordered = $element->localName === 'ol';
        $this->step = $ordered && $element->hasAttribute('reversed') ? -1 : 1;
        $start = $ordered ? $this->integer($element, 'start') : null;
        if ($start === null && $this->step < 0) {
            $start = 0;
            for ($child = $element->firstElementChild; $child !== null; $child = $child->nextElementSibling) {
                if ($child->localName === 'li' && $this->style($child, $style)->display === 'list-item') {
                    $start++;
                }
            }
        }
        $this->number = ($start ?? 1) - $this->step;
    }

    private function integer(Element $element, string $name): ?int
    {
        return preg_match('/^\s*([+-]?\d{1,9})/', $element->getAttribute($name) ?? '', $match) === 1 ? (int) $match[1] : null;
    }

    private function marker(Element $element, ComputedStyle $style): ?string
    {
        $isItem = $element->localName === 'li';
        $this->number = ($isItem ? $this->integer($element, 'value') : null) ?? $this->number + $this->step;
        $type = $style->listStyleType;
        if ($type === 'none') {
            return null;
        }
        $text = CounterFormat::format($this->number, $type);

        return in_array($type, ['disc', 'circle', 'square'], true) ? $text : $text.'.';
    }
}
