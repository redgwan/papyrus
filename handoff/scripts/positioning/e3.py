def sub(p,a,b,c=1):
    s=open(p).read()
    assert s.count(a)>=1,(p,a)
    open(p,'w').write(s.replace(a,b,c))
sub('src/Layout/InlinePiece.php',"final class InlinePiece","class InlinePiece")
sub('src/Layout/LineItem.php',"final readonly class LineItem","readonly class LineItem")
sub('src/Layout/InlinePieceKind.php',"    case Float;\n","    case Float;\n    /** Where an absolute or fixed box would have stood; its box is the one that holds it */\n    case Place;\n")
sub('src/Layout/BoxNotes.php',"""    public bool $isReplaced = false;
""","""    public bool $isReplaced = false;

    /** On the block around an inline table, whose baseline is that of its first row */
    public bool $isInlineTable = false;
""")
P='src/Html/BoxBuilder.php'
sub(P,"""        $box->children = $inside;
        $holder = new Box(BoxKind::Atomic, $box->style);""","""        $box->children = $inside;
        $notes = $box->notes = new BoxNotes;
        $notes->isInlineTable = true;
        $holder = new Box(BoxKind::Atomic, $box->style);""")
sub(P,"""            $holder->children = [$this->tables->wrap($box, $parent->direction)];
""","""            $holder->children = [$this->tables->wrap($box, $parent->direction)];
            $notes = $holder->notes = new BoxNotes;
            $notes->isInlineTable = true;
""")
sub(P,"""            'marginBottom' => $zero, 'marginLeft' => $zero, 'baselineShift' => 0.0, 'placement' => null,""","""            'marginBottom' => $zero, 'marginLeft' => $zero, 'baselineShift' => 0.0, 'verticalAlign' => 'baseline', 'placement' => null,""")

P='src/Layout/InlineCollector.php'
sub(P,"""    private function __construct(private readonly float $width, private readonly bool $measuring = false)
    {
    }""","""    private function __construct(private readonly float $width, private readonly bool $measuring = false, private readonly ?Atomics $atomics = null)
    {
    }""")
sub(P,"""    public static function collect(Box $block, ?float $width): array
    {
        $collector = new self($width ?? 0.0, $width === null);""","""    public static function collect(Box $block, ?float $width, ?Atomics $atomics = null): array
    {
        $collector = new self($width ?? 0.0, $width === null, $atomics);""")
sub(P,"""[InlinePieceKind::Open, InlinePieceKind::Close, InlinePieceKind::Float]""","""[InlinePieceKind::Open, InlinePieceKind::Close, InlinePieceKind::Float, InlinePieceKind::Place]""")
sub(P,"""            BoxKind::Float => $this->pieces[] = new InlinePiece(InlinePieceKind::Float, $box),""","""            BoxKind::Float => $this->pieces[] = new InlinePiece(InlinePieceKind::Float, $box),
            BoxKind::Positioned => $this->pieces[] = new InlinePiece(InlinePieceKind::Place, $box),
            BoxKind::Atomic => $this->atomic($box),""")
sub(P,"""    /**
     * Content size. Percentage heights count as auto.""","""    private function atomic(Box $box): void
    {
        $inner = $box->children[0] ?? null;
        if ($inner === null || $this->atomics === null) {
            return;
        }
        $style = $inner->style;
        $base = $this->width;
        $left = $style->marginLeft?->resolve($base) ?? 0.0;
        $right = $style->marginRight?->resolve($base) ?? 0.0;
        if ($this->measuring) {
            // Percentages count as auto, so the width is not the one it will have.
            [$least, $most] = $this->atomics->widths($inner);
            $piece = new AtomicPiece(InlinePieceKind::Image, $box, width: $most);
            $piece->least = $least;
        } else {
            [$fragment, $baseline] = $this->atomics->layout($inner, $base);
            $piece = new AtomicPiece(
                InlinePieceKind::Image,
                $box,
                width: $left + $fragment->width + $right,
                before: $left,
                after: $right,
                height: $fragment->height,
                marginTop: $style->marginTop?->resolve($base) ?? 0.0,
                marginBottom: $style->marginBottom?->resolve($base) ?? 0.0,
            );
            $piece->fragment = $fragment;
            $piece->drop = $baseline === null ? null : $fragment->height - $baseline;
        }
        $this->pieces[] = $piece;
        $this->collapsed = false;
        $this->previous = '';
    }

    /**
     * Content size. Percentage heights count as auto.""")

P='src/Layout/LineBuilder.php'
sub(P,"""    public function __construct(private readonly FontProvider $fonts)
    {
    }""","""    private ?Atomics $atomics = null;

    public function __construct(private readonly FontProvider $fonts)
    {
    }

    /** Lays out inline-blocks with the caches of the render. Without it they have their own. */
    public function atomicsWith(Atomics $atomics): void
    {
        $this->atomics = $atomics;
    }

    private function atomics(): Atomics
    {
        return $this->atomics ??= new Atomics($this, new TableModels($this));
    }""")
sub(P,"""        foreach ($splitter->words(BidiParagraphs::apply(InlineCollector::collect($block, null), $block), $block) as $word) {
            Budget::check();
            $needed = $word->fit();
            foreach ($word->pieces as $piece) {
                $needed -= $piece->flexible ? $piece->width : 0.0;
            }""","""        foreach ($splitter->words(BidiParagraphs::apply(InlineCollector::collect($block, null, $this->atomics()), $block), $block) as $word) {
            Budget::check();
            $needed = $word->fit();
            foreach ($word->pieces as $piece) {
                $needed -= $piece->flexible ? $piece->width : 0.0;
                $needed -= $piece instanceof AtomicPiece ? $piece->width - $piece->least : 0.0;
            }""")
sub(P,"""        $pieces = BidiParagraphs::apply(InlineCollector::collect($block, $width), $block);

        return""","""        $pieces = BidiParagraphs::apply(InlineCollector::collect($block, $width, $this->atomics()), $block);

        return""")
sub(P,"""foreach ($splitter->words(BidiParagraphs::apply(InlineCollector::collect($block, $width), $block), $block) as $word) {""","""foreach ($splitter->words(BidiParagraphs::apply(InlineCollector::collect($block, $width, $this->atomics()), $block), $block) as $word) {""")

P='src/Layout/WordSplitter.php'
sub(P,"""                case InlinePieceKind::Float:
                    if""","""                case InlinePieceKind::Float:
                case InlinePieceKind::Place:
                    if""")
sub(P,"""            if ($piece->kind === InlinePieceKind::Close || $piece->kind === InlinePieceKind::Float) {""","""            if ($piece->kind === InlinePieceKind::Close || $piece->kind === InlinePieceKind::Float || $piece->kind === InlinePieceKind::Place) {""")
sub('src/Layout/InlineWord.php',"""            InlinePieceKind::Break, InlinePieceKind::Float => false,""","""            InlinePieceKind::Break, InlinePieceKind::Float, InlinePieceKind::Place => false,""")

P='src/Layout/LineComposer.php'
sub(P,"""    public function __construct(
        private readonly TextMeasurer $measurer,""","""    /** @var list<array{int, float, float, string}> Items to align with the top or bottom of the line: key, height with margins, bottom margin, which */
    private array $aligned = [];

    public function __construct(
        private readonly TextMeasurer $measurer,""")
sub(P,"""        $this->above = $this->below = -INF;
        $this->extend""","""        $this->above = $this->below = -INF;
        $this->aligned = [];
        $this->extend""")
sub(P,"""                case InlinePieceKind::Image:
                    $flush();
                    $shift += $piece->box->style->baselineShift;
                    $this->above = max($this->above, $shift + $piece->marginBottom + $piece->height + $piece->marginTop);
                    $this->below = max($this->below, -$shift);
                    $items[] = ['box' => $piece->box, 'x' => $x + $piece->before, 'width' => $piece->width - $piece->before - $piece->after,
                        'shift' => $shift + $piece->marginBottom, 'text' => '', 'font' => null, 'height' => $piece->height,
                        'spaces' => $spaces, 'own' => 0];
                    $x += $piece->width;
                    break;""","""                case InlinePieceKind::Image:
                    $flush();
                    $items[] = ['box' => $piece->box, 'x' => $x + $piece->before, 'width' => $piece->width - $piece->before - $piece->after,
                        'shift' => $this->replaced($piece, $shift, count($items)), 'text' => '', 'font' => null, 'height' => $piece->height,
                        'spaces' => $spaces, 'own' => 0, 'fragment' => $piece instanceof AtomicPiece ? $piece->fragment : null];
                    $x += $piece->width;
                    break;
                case InlinePieceKind::Place:
                    $flush();
                    $items[] = ['box' => $piece->box, 'x' => $x, 'width' => 0.0, 'shift' => $shift, 'text' => '', 'font' => null,
                        'height' => 0.0, 'spaces' => $spaces, 'own' => 0];
                    break;""")
sub(P,"""        $flush();

        $free = $this->lineWidth - $indent - $x;""","""        $flush();
        foreach ($this->align() as $i => $shift) {
            $items[$i]['shift'] = $shift;
        }

        $free = $this->lineWidth - $indent - $x;""")
sub(P,"""            array_map(static fn (array $item): LineItem => new LineItem(
                $item['box'],
                $offset + $item['x'] + $stretch * $item['spaces'],
                $item['width'] + $stretch * $item['own'],
                $item['shift'],
                $item['text'],
                $item['font'],
                $item['height'],
            ), $items),""","""            array_map(static fn (array $item): LineItem => isset($item['fragment'])
                ? new AtomicItem($item['box'], $offset + $item['x'] + $stretch * $item['spaces'], $item['width'], $item['shift'], $item['height'], $item['fragment'])
                : new LineItem(
                    $item['box'],
                    $offset + $item['x'] + $stretch * $item['spaces'],
                    $item['width'] + $stretch * $item['own'],
                    $item['shift'],
                    $item['text'],
                    $item['font'],
                    $item['height'],
                ), $items),""")
sub(P,"""        $free = $this->lineWidth - $indent - $x;
        $stretch = $this->stretch($justify, $free, $spaces);
        $x = $this->offset""","""        $shifts = $this->align();
        $free = $this->lineWidth - $indent - $x;
        $stretch = $this->stretch($justify, $free, $spaces);
        $x = $this->offset""")
sub(P,"""            if ($image !== null) {
                $items[] = new LineItem($run->box, $x + $image->before, $width - $image->before - $image->after, $run->shift, '', null, $image->height);""","""            if ($image !== null) {
                $shift = $run->aligned === null ? $run->shift : $shifts[$run->aligned] ?? $run->shift;
                $items[] = $image instanceof AtomicPiece && $image->fragment !== null
                    ? new AtomicItem($run->box, $x + $image->before, $width - $image->before - $image->after, $shift, $image->height, $image->fragment)
                    : new LineItem($run->box, $x + $image->before, $width - $image->before - $image->after, $shift, '', null, $image->height);
            } elseif ($run->box->kind === BoxKind::Positioned) {
                $items[] = new LineItem($run->box, $x, 0.0, $run->shift);""")
sub(P,"""                case InlinePieceKind::Image:
                    $flush();
                    $shift += $piece->box->style->baselineShift;
                    $this->above = max($this->above, $shift + $piece->marginBottom + $piece->height + $piece->marginTop);
                    $this->below = max($this->below, -$shift);
                    $image = new VisualRun($piece->box, $chain, $level, $shift + $piece->marginBottom, image: $piece);
                    $image->width = $piece->width;
                    $add($image);
                    break;""","""                case InlinePieceKind::Image:
                    $flush();
                    $at = count($this->aligned);
                    $image = new VisualRun($piece->box, $chain, $level, $this->replaced($piece, $shift, $at), image: $piece);
                    $image->width = $piece->width;
                    $image->aligned = count($this->aligned) > $at ? $at : null;
                    $add($image);
                    break;
                case InlinePieceKind::Place:
                    $flush();
                    $add(new VisualRun($piece->box, $chain, $level, $shift));
                    break;""")
sub(P,"""    /** @param list<InlinePiece> $pieces */
    private function lastText""","""    /**
     * Makes room for a picture or inline-block and says how far its bottom border edge is above
     * the baseline. One aligned with the top or bottom of the line is placed by align().
     *
     * @param  float  $shift  Of the box it stands in
     * @param  int  $key  Under which align() answers
     */
    private function replaced(InlinePiece $piece, float $shift, int $key): float
    {
        $style = $piece->box->style;
        $drop = $piece instanceof AtomicPiece && $piece->drop !== null ? $piece->drop : -$piece->marginBottom;
        if ($style->verticalAlign === 'baseline') {
            $shift += $style->baselineShift;
            $this->above = max($this->above, $shift - $drop + $piece->height + $piece->marginTop);
            $this->below = max($this->below, $drop + $piece->marginBottom - $shift);

            return $shift - $drop;
        }
        $height = $piece->marginTop + $piece->height + $piece->marginBottom;
        if ($style->verticalAlign === 'top' || $style->verticalAlign === 'bottom') {
            $this->aligned[$key] = [$key, $height, $piece->marginBottom, $style->verticalAlign];

            return $shift + $piece->marginBottom;
        }
        $around = $this->open === [] ? $this->style : $this->open[count($this->open) - 1]['box']->style;
        [$ascent, $descent] = $this->measurer->metrics($around);
        // Where the bottom margin edge stands above the baseline
        $bottom = match ($style->verticalAlign) {
            // Half the x-height, taken as a quarter of the font size, above the baseline
            'middle' => $shift + $around->fontSize / 4 - $height / 2,
            'text-top' => $shift + $ascent - $height,
            default => $shift - $descent,
        };
        $this->above = max($this->above, $bottom + $height);
        $this->below = max($this->below, -$bottom);

        return $bottom + $piece->marginBottom;
    }

    /**
     * Places what is aligned with the top or bottom of the line, which is as high as the rest
     * needs, or as the highest of these (CSS 2.2, 10.8).
     *
     * @return array<int, float> By key: how far the bottom border edge is above the baseline
     */
    private function align(): array
    {
        foreach ($this->aligned as [, $height, , $side]) {
            $more = $height - $this->above - $this->below;
            if ($more > 0) {
                if ($side === 'top') {
                    $this->below += $more;
                } else {
                    $this->above += $more;
                }
            }
        }
        $shifts = [];
        foreach ($this->aligned as [$key, $height, $margin, $side]) {
            $shifts[$key] = ($side === 'top' ? $this->above - $height : -$this->below) + $margin;
        }

        return $shifts;
    }

    /** @param list<InlinePiece> $pieces */
    private function lastText""")
sub('src/Layout/VisualRun.php',"final class VisualRun\n{","final class VisualRun\n{\n    /** For an item aligned with the top or bottom of the line, its key */\n    public ?int $aligned = null;\n")
