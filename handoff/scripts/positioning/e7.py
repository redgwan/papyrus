def sub(p,a,b,c=1):
    s=open(p).read()
    assert s.count(a)>=1,(p,a)
    open(p,'w').write(s.replace(a,b,c))
P='src/Layout/Atomics.php'
sub(P,"""    public function __construct(private readonly InlineLayout $inline, private readonly TableModels $models)
    {""","""    /** @var \\WeakMap<Box, Box> Blocks as they are laid out, decided where they begin */
    private \\WeakMap $unfolded;

    public function __construct(private readonly InlineLayout $inline, private readonly TableModels $models, private readonly Warnings $warnings = new Warnings)
    {
        $this->unfolded = new \\WeakMap;""")
sub(P,"""    /** @return array{float, float} The narrowest""","""    /**
     * A block whose inline-block is higher than a page, which a line cannot hold, with that box as
     * an ordinary block between the lines before and after it. Any other block is returned as it is.
     *
     * @param  float  $width  Of the block's content
     * @param  float  $page  Height of the page area
     */
    public function unfold(Box $block, float $width, float $page): Box
    {
        return $this->unfolded[$block] ??= $this->apart($block, $width, $page);
    }

    private function apart(Box $block, float $width, float $page): Box
    {
        $children = $run = [];
        $around = null;
        foreach ($block->children as $child) {
            $inner = $child->kind === BoxKind::Atomic ? $child->children[0] ?? null : null;
            if ($inner === null || $inner->notes?->around === null) {
                $run[] = $child;

                continue;
            }
            $style = $inner->style;
            $margins = ($style->marginTop?->resolve($width) ?? 0.0) + ($style->marginBottom?->resolve($width) ?? 0.0);
            if ($this->layout($inner, $width)[0]->height + $margins <= $page + 0.01) {
                $run[] = $child;

                continue;
            }
            $this->warnings->add('An inline-block that is higher than a page was laid out as a block');
            $first = $around === null;
            $around = $inner->notes->around;
            if ($run !== []) {
                $children[] = $this->anonymous($run, $around, $first);
                $run = [];
            }
            $children[] = $inner;
        }
        if ($around === null) {
            return $block;
        }
        if ($run !== []) {
            $children[] = $this->anonymous($run, $around, false);
        }
        $copy = $block->withStyle($block->style);
        $copy->children = $children;

        return $copy;
    }

    /**
     * @param  list<Box>  $run
     * @param  bool  $first  Whether it is the start of the block, which alone is indented
     */
    private function anonymous(array $run, ComputedStyle $style, bool $first): Box
    {
        if (! $first && ($style->textIndent->px !== 0.0 || $style->textIndent->percent !== 0.0)) {
            $style = new ComputedStyle(...[...get_object_vars($style), 'textIndent' => new Length(0)]);
        }
        $box = new Box(BoxKind::Block, $style);
        $box->children = $run;
        $box->notes = new BoxNotes;
        $box->notes->positions = true;

        return $box;
    }

    /** @return array{float, float} The narrowest""")
sub(P,"""use Papyrus\\Budget;
""","""use Papyrus\\Budget;
use Papyrus\\Diagnostics\\Warnings;
use Papyrus\\Style\\ComputedStyle;
use Papyrus\\Style\\Length;
""")
P='src/Layout/BoxNotes.php'
sub(P,"""    public bool $isInlineTable""","""    /** Of an inline-block: the style of an anonymous block beside it */
    public ?ComputedStyle $around = null;

    public bool $isInlineTable""")
if 'use Papyrus\\Style\\ComputedStyle;' not in open(P).read():
    sub(P,"""namespace Papyrus\\Layout;
""","""namespace Papyrus\\Layout;

use Papyrus\\Style\\ComputedStyle;
""")
P='src/Html/BoxBuilder.php'
sub(P,"""            $holder->children = [$box];
            array_splice""","""            $holder->children = [$box];
            if (! $isAbsolute) {
                ($box->notes ??= new BoxNotes)->around = $this->holder($parent, false);
            }
            array_splice""")
sub(P,"""        $notes->isInlineTable = true;
""","""        $notes->isInlineTable = true;
        $notes->around = $this->holder($parent ?? $style, false);
""")
P='src/Layout/BlockLayout.php'
sub(P,"""?TableModels $models = null)
    {""","""?TableModels $models = null, private readonly ?Atomics $atomics = null)
    {""")
sub(P,"""        $style = $box->style;
        $isCell = $ownWidth !== null && $style->display === 'table-cell';
        $width = $ownWidth ?? BoxSizes::borderBoxWidth($style, $constraints->width);
        $fragment""","""        $style = $box->style;
        $isCell = $ownWidth !== null && $style->display === 'table-cell';
        $width = $ownWidth ?? BoxSizes::borderBoxWidth($style, $constraints->width);
        if ($this->atomics !== null && $this->page !== null && $box->notes?->positions && $box->hasInlineChildren()) {
            $box = $this->atomics->unfold($box, max(0.0, $width - BoxSizes::horizontalEdges($style, $constraints->width)), $this->page[1]);
        }
        $fragment""")
P='src/Paged/PageRenderer.php'
sub(P,"""new Atomics($lines, $tables);""","""new Atomics($lines, $tables, $this->warnings);""")
sub(P,"""new BlockLayout($lines, $solid, $tables);""","""new BlockLayout($lines, $solid, $tables, $atomics);""")
