def sub(p,a,b,c=1):
    s=open(p).read()
    assert s.count(a)>=1,(p,a)
    open(p,'w').write(s.replace(a,b,c))
P='src/Style/Placement.php'
sub(P,"""     * @param  int|null  $zIndex  null is auto
""","""     * @param  int|null  $zIndex  null is auto
     * @param  bool  $inline  An absolute or fixed box that would have been inline
""")
sub(P,"""        public ?int $zIndex = null,
    ) {""","""        public ?int $zIndex = null,
        public bool $inline = false,
    ) {""")
sub(P,"int $zIndex = null): ?self","int $zIndex = null, bool $inline = false): ?self")
sub(P,"$position, $offsets, $zIndex);\n        }","$position, $offsets, $zIndex, $inline);\n        }")
P='src/Css/StyleBuilder.php'
sub(P,"""        $display = $fields['display'];
        if (($float""","""        $display = $fields['display'];
        $inline = $isAbsolute && ($display === 'inline' || $display === 'inline-block' || $display === 'inline-table');
        if (($float""")
sub(P,"$position, $offsets, $position === null ? null : $fields['zIndex']);","$position, $offsets, $position === null ? null : $fields['zIndex'], $inline);")

P='src/Layout/BoxKind.php'
sub(P,"""    case Float;
""","""    case Float;
    /** Holds an inline-block or inline-table as its only child, which takes part in a line as one item */
    case Atomic;
    /** Holds an absolute or fixed box as its only child, at the place where it would have stood */
    case Positioned;
""")

P='src/Layout/Floats.php'
sub(P,"""final class Floats
{""","""final class Floats
{
    /**
     * The blocks that stand in inline content: floats, inline-blocks and positioned boxes.
     *
     * @return \\Generator<int, Box>
     */
    public static function blocksIn(Box $box): \\Generator
    {
        $stack = array_reverse($box->children);
        while (($child = array_pop($stack)) !== null) {
            if ($child->kind === BoxKind::Inline) {
                array_push($stack, ...array_reverse($child->children));
            } elseif ($child->kind === BoxKind::Float || $child->kind === BoxKind::Atomic || $child->kind === BoxKind::Positioned) {
                foreach ($child->children as $block) {
                    yield $block;
                }
            }
        }
    }
""")

P='src/Html/LooseMarks.php'
sub(P,"""            // The only blocks in inline content are floats.
            foreach (Floats::in($box) as $float) {
                $this->walk($float);
            }""","""            // Floats, inline-blocks and positioned boxes
            foreach (Floats::blocksIn($box) as $block) {
                $this->walk($block);
            }""")

P='src/Html/FloatNotes.php'
sub(P,"""        if ($box->kind === BoxKind::Float) {
            return [true, false];
        }""","""        if ($box->kind === BoxKind::Float) {
            return [true, false];
        }
        // What floats in them stays in them.
        if ($box->kind === BoxKind::Atomic || $box->kind === BoxKind::Positioned) {
            return [false, false];
        }""")

P='src/Html/PercentageHeights.php'
sub(P,"""        if ($box->kind === BoxKind::Float) {
            // Out of the flow, so it takes no height from others, nor they from it.
            $box->children = [$this->box($box->children[0], $base, false, false)];""","""        if ($box->kind === BoxKind::Float || $box->kind === BoxKind::Positioned) {
            // Out of the flow, so it takes no height from others, nor they from it. A positioned box
            // learns its containing block only on the page.
            $box->children = [$this->box($box->children[0], $box->kind === BoxKind::Float ? $base : null, false, false)];""")
sub(P,"""        $isPassing = $box->kind === BoxKind::Inline || """,
"""        $isPassing = $box->kind === BoxKind::Inline || $box->kind === BoxKind::Atomic || """)
sub(P,"""            return $box->kind !== BoxKind::Float && ! ($this->isBlank)([$box]);""","""            return $box->kind !== BoxKind::Float && $box->kind !== BoxKind::Positioned && ! ($this->isBlank)([$box]);""")

P='src/Paint/LostAnchors.php'
sub(P,"""            } elseif ($box->kind === BoxKind::Image || ($box->kind === BoxKind::Text""","""            } elseif ($box->kind === BoxKind::Image || $box->kind === BoxKind::Atomic || ($box->kind === BoxKind::Text""")
sub(P,"""            for ($i = $box->kind === BoxKind::Float ? -1 : count($box->children) - 1;""","""            for ($i = in_array($box->kind, [BoxKind::Float, BoxKind::Atomic, BoxKind::Positioned], true) ? -1 : count($box->children) - 1;""")

P='src/Html/References.php'
sub(P,"""($child->kind === BoxKind::Float ? $child->children[0] : $child)->notes?->pseudo""","""(in_array($child->kind, [BoxKind::Float, BoxKind::Atomic, BoxKind::Positioned], true) && $child->children !== [] ? $child->children[0] : $child)->notes?->pseudo""")

P='src/Layout/BoxNotes.php'
sub(P,"""    /** For a box made around another one""","""    /**
     * On a block with inline content: positioned boxes, shifted inline boxes or inline-blocks
     * with such inside stand in it. On the root box: the document positions something.
     */
    public bool $positions = false;

    /** @var list<Box> On the root box: the holders of fixed boxes, in the order of the document */
    public array $fixed = [];

    /** @var list<\\Papyrus\\Style\\Placement> On a table cell: the row and row group that are shifted */
    public array $shifts = [];

    /** For a box made around another one""")

P='src/Html/BoxBuilder.php'
sub(P,"""        if ($style->placement?->float !== null) {
            $this->float($out, $start, $parent ?? $style);
        }
        // Elements without content still set their strings.""","""        if ($style->placement?->float !== null) {
            $this->float($out, $start, $parent ?? $style);
        }
        $this->place($out, $start, $style, $parent ?? $style);
        // Elements without content still set their strings.""")
sub(P,"""        $this->generate($element, $style, $parent, $depth, $out);
        if ($page !== null) {""","""        if ($style->display === 'inline-table') {
            $this->inlineTable($element, $style, $parent, $depth, $out);
        } else {
            $this->generate($element, $style, $parent, $depth, $out);
        }
        if ($page !== null) {""")
sub(P,"""    /**
     * A float stands in the text around it""","""    /**
     * Puts a holder around a box that is positioned or an inline-block, so that it stands in the
     * text around it.
     *
     * @param  list<Box>  $out
     * @param  int  $from  The first box of the element
     */
    private function place(array &$out, int $from, ComputedStyle $style, ComputedStyle $parent): void
    {
        $placement = $style->placement;
        $isAbsolute = $placement?->isAbsolute() ?? false;
        $this->positions = $this->positions || ($placement !== null && $placement->position !== null) || $style->transform !== [];
        if (! $isAbsolute && $style->display !== 'inline-block') {
            return;
        }
        $count = count($out);
        for ($i = $from; $i < $count; $i++) {
            $box = $out[$i];
            if ($box->kind !== BoxKind::Block) {
                continue;
            }
            if ($isAbsolute && ($box->style->breakBefore === 'page' || $box->style->breakAfter === 'page')) {
                $this->warnings->add('Ignored a page break before or after a positioned box');
            }
            $holder = new Box(
                $isAbsolute ? BoxKind::Positioned : BoxKind::Atomic,
                $isAbsolute ? $this->holder($parent, $placement->inline ?? false) : $box->style,
            );
            $holder->children = [$box];
            $out[$i] = $holder;
        }
    }

    /** The style of what stands for a positioned box in the text, which says how it would have stood. */
    private function holder(ComputedStyle $parent, bool $inline): ComputedStyle
    {
        $known = $this->holders[$parent] ??= $this->emptyAnchor(null, $parent)->style;

        return $inline ? $known : ($this->blockHolders[$parent] ??= $this->restyle($known, ['display' => 'block']));
    }

    /**
     * An inline-table is an inline-block around a table.
     *
     * @param  list<Box>  $out
     */
    private function inlineTable(Element $element, ComputedStyle $style, ?ComputedStyle $parent, int $depth, array &$out): void
    {
        $from = count($out);
        $this->generate($element, $this->restyle($style, ['display' => 'table', 'baselineShift' => 0.0, 'verticalAlign' => 'baseline']), $parent, $depth, $out);
        $inside = array_splice($out, $from);
        $zero = new Length(0);
        $box = new Box(BoxKind::Block, $this->restyle($this->anonymous($parent ?? $style), [
            'display' => 'inline-block', 'baselineShift' => $style->baselineShift, 'verticalAlign' => $style->verticalAlign,
            'textIndent' => $zero,
        ]));
        $box->children = $inside;
        $holder = new Box(BoxKind::Atomic, $box->style);
        $holder->children = [$box];
        $out[] = $holder;
    }

    /**
     * A float stands in the text around it""")
sub(P,"""        $root = $this->heights->resolve($root);
        if ($this->floats) {""","""        $root = $this->heights->resolve($root);
        if ($this->positions) {
            PositionNotes::mark($root, $this->warnings, $this->limits);
        }
        if ($this->floats) {""")
sub(P,"""        $holder = $this->heights->apart($holder);
        if ($this->floats) {""","""        $holder = $this->heights->apart($holder);
        if ($this->positions) {
            PositionNotes::mark($holder, $this->warnings, $this->limits);
        }
        if ($this->floats) {""")
sub(P,"""    /** Whether anything floats or clears floats */
    private bool $floats = false;""","""    /** Whether anything floats or clears floats */
    private bool $floats = false;

    /** Whether anything is positioned or transformed */
    private bool $positions = false;

    /** @var \\WeakMap<ComputedStyle, ComputedStyle> Like $holders, for what would have been a block */
    private \\WeakMap $blockHolders;""")
sub(P,"""        $this->holders = new \\WeakMap();
        $this->floats = false;""","""        $this->holders = new \\WeakMap();
        $this->blockHolders = new \\WeakMap();
        $this->floats = $this->positions = false;""")
# pseudo elements
sub(P,"""        $out[] = $style->display === 'table' ? $this->tables->wrap($box, $parent->direction) : $box;
        if ($style->placement?->float !== null) {
            $this->float($out, count($out) - 1, $parent);
        }""","""        if ($style->display === 'inline-table') {
            $box = $box->withStyle($this->restyle($style, ['display' => 'table', 'baselineShift' => 0.0, 'verticalAlign' => 'baseline']));
            $holder = new Box(BoxKind::Block, $this->restyle($this->anonymous($parent), ['display' => 'inline-block', 'baselineShift' => $style->baselineShift, 'verticalAlign' => $style->verticalAlign]));
            $holder->children = [$this->tables->wrap($box, $parent->direction)];
            $atomic = new Box(BoxKind::Atomic, $holder->style);
            $atomic->children = [$holder];
            $out[] = $atomic;

            return;
        }
        $out[] = $style->display === 'table' ? $this->tables->wrap($box, $parent->direction) : $box;
        if ($style->placement?->float !== null) {
            $this->float($out, count($out) - 1, $parent);
        }
        $this->place($out, count($out) - 1, $style, $parent);""")
sub(P,"""        $box = new Box($style->display === 'inline' ? BoxKind::Inline : BoxKind::Block, $style);
        $notes = $box->notes = new BoxNotes;""","""        $box = new Box($style->display === 'inline' ? BoxKind::Inline : BoxKind::Block, $style);
        $notes = $box->notes = new BoxNotes;
        // Recorded before the content, which may be empty.
        $this->positions = $this->positions || $style->transform !== [];""")
# images
sub(P,"""        $isBlock = $style->display !== 'inline' && ! str_starts_with($style->display, 'table-');""","""        $isBlock = $style->display !== 'inline' && $style->display !== 'inline-block' && ! str_starts_with($style->display, 'table-');""")
sub(P,"""        $box = new Box($style->display !== 'inline' ? BoxKind::Block : BoxKind::Inline, $style);
        $box->id = $id;
        $box->children = $alt""","""        $box = new Box($style->display !== 'inline' ? BoxKind::Block : BoxKind::Inline, $style);
        $box->id = $id;
        $box->children = $alt""")
sub(P,"""        $isBlock = $style->display !== 'inline';
        if (! $isBlock) {""","""        $isBlock = $style->display !== 'inline' && $style->display !== 'inline-block';
        if (! $isBlock) {""")
sub(P,"""        $isFloat = $style->placement?->float !== null;""","""        $isFloat = $style->placement?->float !== null;
        // Out of the flow, the picture says how wide its block is.
        $isOwn = $isFloat || ($style->placement?->isAbsolute() ?? false);""")
sub(P,"""            'direction' => $isFloat ? 'ltr' : $parent->direction,
            'textAlign' => match (true) {
                $isFloat => 'left',""","""            'direction' => $isOwn ? 'ltr' : $parent->direction,
            'textAlign' => match (true) {
                $isOwn => 'left',""")
sub(P,"""        if ($isFloat) {
            $notes = $wrapper->notes = new BoxNotes;""","""        if ($isOwn) {
            $notes = $wrapper->notes = new BoxNotes;""")
sub(P,"""        if ($link !== null && $this->floats) {
            foreach ($boxes as $box) {
                foreach ($box->kind === BoxKind::Inline ? Floats::in($box) : [] as $float) {""","""        if ($link !== null && ($this->floats || $this->positions)) {
            foreach ($boxes as $box) {
                foreach ($box->kind === BoxKind::Inline ? Floats::blocksIn($box) : [] as $float) {""")
