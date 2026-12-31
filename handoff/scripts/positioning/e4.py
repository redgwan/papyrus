def sub(p,a,b,c=1):
    s=open(p).read()
    assert s.count(a)>=1,(p,a)
    open(p,'w').write(s.replace(a,b,c))
P='src/Css/StyleBuilder.php'
sub(P,"""        if ($float !== null) {
            // Lines drawn on the text around a float""","""        if ($float !== null || $isAbsolute || $fields['display'] === 'inline-block' || $fields['display'] === 'inline-table') {
            // Lines drawn on the text around a float or inline-block""")
P='src/Paint/LinePainter.php'
sub(P,"""    public function __construct(private readonly FontProvider $fonts, ?BackgroundPainter $backgrounds = null, ?Layers $layers = null)
    {""","""    /** @var (\\Closure(AtomicItem, Page, float, float, float): void)|null Paints an inline-block: item, page, left, top, container width */
    public ?\\Closure $atomic = null;

    public function __construct(private readonly FontProvider $fonts, ?BackgroundPainter $backgrounds = null, ?Layers $layers = null)
    {""")
sub(P,"""            if ($item->box->kind === BoxKind::Image) {
                $this->image($line, $item, $page, $x, $y, $width);""","""            if ($item instanceof AtomicItem) {
                if ($this->atomic !== null) {
                    ($this->atomic)($item, $page, $x + $item->x, $y + $line->baseline - $item->baselineShift - $item->height, $width);
                }
            } elseif ($item->box->kind === BoxKind::Image) {
                $this->image($line, $item, $page, $x, $y, $width);""")
sub(P,"""                if ($part instanceof InlineBoxArea || $part->box->kind === BoxKind::Image) {""","""                if ($part instanceof InlineBoxArea || $part->box->kind === BoxKind::Image || $part instanceof AtomicItem) {""")
sub(P,"""                if ($item->box->kind !== BoxKind::Image
""","""                if ($item->box->kind !== BoxKind::Image && ! $item instanceof AtomicItem
""")
sub(P,"""use Papyrus\\Budget;
""","""use Papyrus\\Budget;
use Papyrus\\Layout\\AtomicItem;
""")

P='src/Paged/PageMarks.php'
sub(P,"""                    if ($item->box->kind === BoxKind::Image) {
                        $this->box($item->box);
                    }
                }""","""                    if ($item->box->kind === BoxKind::Image) {
                        $this->box($item->box);
                    } elseif ($item instanceof AtomicItem) {
                        $inside[] = $item->fragment;
                    }
                }""")
sub(P,"""            foreach ($fragment->lines as $line) {
                foreach ($line->boxes""","""            $inside = [];
            foreach ($fragment->lines as $line) {
                foreach ($line->boxes""")
sub(P,"""            foreach ([$fragment->children, $fragment->floats] as $fragments) {""","""            foreach ([$fragment->children, $fragment->floats, $inside] as $fragments) {""")
sub(P,"""use Papyrus\\Budget;
""","""use Papyrus\\Budget;
use Papyrus\\Layout\\AtomicItem;
""")

P='src/Paint/Painter.php'
sub(P,"""    private Layers $layers;

    public function __construct""","""    private Layers $layers;

    /** Whether the page positions something, so that boxes are painted by their stacking context */
    private bool $positions = false;

    /** @var list<array{int, list<Command>}|null> Positioned boxes and layers of the stacking context being painted */
    private array $found = [];

    /** How many commands the page had after the background of the box last painted as a whole */
    private int $behind = 0;

    /** @var array{Box|null, bool} The box whose background covers the page, and whether this is a repeat */
    private array $painting = [null, false];

    public function __construct""")
sub(P,"""        $this->anchors = new LostAnchors;
    }""","""        $this->anchors = new LostAnchors;
        $this->lines->atomic = $this->atomic(...);
    }""")
sub(P,"""        $blocks = new AnchorList;
        $lines = new AnchorList;
        $this->stacked($root, $page, $x, $y, $containerWidth, $canvas, false, $blocks, $lines);
        $page->anchors = null;""","""        $this->positions = $root->box->notes->positions ?? false;
        $this->found = [];
        $this->painting = [$canvas, false];
        $blocks = new AnchorList;
        $lines = new AnchorList;
        $this->stacked($root, $page, $x, $y, $containerWidth, $canvas, false, $blocks, $lines, true);
        $page->anchors = null;""")
sub(P,"""    private function stacked(Fragment $root, Page $page, float $x, float $y, float $containerWidth, ?Box $canvas, bool $repeated, AnchorList $blockAnchors, AnchorList $lineAnchors): void
    {
        $page->isRepeat = $repeated;""","""    private function stacked(Fragment $root, Page $page, float $x, float $y, float $containerWidth, ?Box $canvas, bool $repeated, AnchorList $blockAnchors, AnchorList $lineAnchors, bool $isContext = false): void
    {
        $page->isRepeat = $repeated;
        $isContext = $this->positions && ($isContext || $this->isContext($root->box->style));
        $outer = [];
        if ($isContext) {
            $outer = $this->found;
            $this->found = [];
        }""")
sub(P,"""            $content = $this->blocks($root, $page, $x, $y, $containerWidth, $canvas, $repeated, $inside, $floats);
            foreach""","""            $content = $this->blocks($root, $page, $x, $y, $containerWidth, $canvas, $repeated, $inside, $floats);
            $behind = $this->behind;
            foreach""")
sub(P,"""            $this->content($content, $page);
            foreach ($inside as [$fragment, $left, $top, $container, $again, $blocks, $lines]) {
                $this->stacked($fragment, $page, $left, $top, $container, $canvas, $again, $blocks, $lines);
            }
            $this->layers->close($page, $close);
        }
        $page->isRepeat = false;
    }""","""            $this->content($content, $page);
            foreach ($inside as [$fragment, $left, $top, $container, $again, $blocks, $lines]) {
                if (! $this->positions) {
                    $this->stacked($fragment, $page, $left, $top, $container, $canvas, $again, $blocks, $lines);

                    continue;
                }
                // Painted aside, and put in its place in the context later. What it finds follows it.
                $slot = count($this->found);
                $this->found[] = null;
                $kept = $page->commands;
                $page->commands = [];
                $anchors = $page->anchors;
                $this->stacked($fragment, $page, $left, $top, $container, $canvas, $again, $blocks, $lines);
                $page->anchors = $anchors;
                $this->found[$slot] = [$fragment->box->style->placement->zIndex ?? 0, $page->commands];
                $page->commands = $kept;
            }
            if ($isContext) {
                $this->assemble($page, $behind);
            }
            $this->layers->close($page, $close);
        }
        if ($isContext) {
            $this->found = $outer;
        }
        $page->isRepeat = false;
    }

    /** A positioned box with a z-index, a fixed box, and every layer, keep what is inside to themselves. */
    private function isContext(ComputedStyle $style): bool
    {
        $placement = $style->placement;

        return ($placement?->position !== null && ($placement->zIndex !== null || $placement->position === 'fixed'))
            || $style->opacity < 1 || $style->blendMode !== 'normal' || $style->transform !== [];
    }

    /**
     * Those with a negative z-index go under everything but the context's own background, the
     * others on top: by z-index, and in the order of the document among equals (CSS 2.2, E).
     *
     * @param  int  $behind  Where the negative ones go
     */
    private function assemble(Page $page, int $behind): void
    {
        $units = array_values(array_filter($this->found));
        if ($units === []) {
            return;
        }
        usort($units, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $negative = [];
        $others = [];
        foreach ($units as [$z, $commands]) {
            Budget::check();
            foreach ($commands as $command) {
                if ($z < 0) {
                    $negative[] = $command;
                } else {
                    $others[] = $command;
                }
            }
        }
        if ($negative !== []) {
            array_splice($page->commands, $behind, 0, $negative);
        }
        foreach ($others as $command) {
            $page->commands[] = $command;
        }
    }

    /** An inline-block is painted as a whole where its line has it. */
    private function atomic(AtomicItem $item, Page $page, float $x, float $y, float $container): void
    {
        $fragment = $item->fragment;
        $anchors = $page->anchors;
        $blocks = new AnchorList;
        $lines = new AnchorList;
        if ($anchors !== null) {
            array_push($anchors->items, $blocks, $lines);
        }
        $repeated = $page->isRepeat;
        [$canvas] = $this->painting;
        if ($this->positions && ($fragment->box->style->placement?->position !== null)) {
            // Positioned, so it comes over the rest, at its z-index.
            $slot = count($this->found);
            $this->found[] = null;
            $kept = $page->commands;
            $page->commands = [];
            $this->stacked($fragment, $page, $x, $y, $container, $canvas, $repeated, $blocks, $lines);
            $this->found[$slot] = [$fragment->box->style->placement->zIndex ?? 0, $page->commands];
            $page->commands = $kept;
        } else {
            $this->stacked($fragment, $page, $x, $y, $container, $canvas, $repeated, $blocks, $lines);
        }
        $page->anchors = $anchors;
        $page->isRepeat = $repeated;
    }""")
sub(P,"""            if ($fragment !== $root && $this->layers->isLayer($style)) {""","""            if ($fragment !== $root && ($this->layers->isLayer($style) || ($this->positions && $style->placement?->position !== null))) {""")
sub(P,"""            $this->box($fragment, $page, $left, $top, $container, $box === $canvas);
""","""            $this->box($fragment, $page, $left, $top, $container, $box === $canvas);
            if ($fragment === $root) {
                $this->behind = count($page->commands);
            }
""")
sub(P,"""                if ($this->layers->isLayer($float->box->style)) {""","""                if ($this->layers->isLayer($float->box->style) || ($this->positions && $float->box->style->placement?->position !== null)) {""")
sub(P,"""use Papyrus\\Budget;
""","""use Papyrus\\Budget;
use Papyrus\\Layout\\AtomicItem;
""")
sub(P,"""use Papyrus\\Style\\Color;
""","""use Papyrus\\Style\\Color;
use Papyrus\\Style\\ComputedStyle;
""")

P='src/Paged/Stamp.php'
sub(P,"""        $wrapper->notes = BoxNotes::around($box);
""","""        $wrapper->notes = BoxNotes::around($box);
        if ($box->notes->positions ?? false) {
            $notes = $wrapper->notes ??= new BoxNotes;
            $notes->positions = true;
            $notes->fixed = $box->notes->fixed ?? [];
        }
""")
