def sub(p,a,b,c=1):
    s=open(p).read()
    assert s.count(a)>=1,(p,a)
    open(p,'w').write(s.replace(a,b,c))
sub('src/Layout/Waiting.php',"""    public ?float $bottom = null;
""","""    public ?float $bottom = null;

    /** Such a box stands on an earlier page already */
    public bool $isBegun = false;
""")
P='src/Html/PositionNotes.php'
sub(P,"""    private function visit(Box $box): bool
    {""","""    private function visit(Box $box, bool $isTransformed = false): bool
    {""")
sub(P,"""        $found = false;
        foreach""","""        $found = false;
        $isTransformed = $isTransformed || $box->style->transform !== [];
        if (($placement?->position !== null || $box->style->transform !== []) && $box->kind !== BoxKind::Text) {
            // What knows a containing block again on the next page, where a cell is a copy.
            $box->notes ??= new BoxNotes;
        }
        foreach""")
sub(P,"""                if ($isFixed) {""","""                if ($isFixed && ! $isTransformed) {""")
sub(P,"""$found = $this->visit($child) || $found;""","""$found = $this->visit($child, $isTransformed) || $found;""")

P='src/Paged/PageRenderer.php'
sub(P,"""        $lines = new LineCache(new LineBuilder($this->fonts));
        $tables = new TableModels($lines, $setup->limits, $this->warnings);""","""        [$lines, $tables, $atomics] = $this->caches($setup);""")
sub(P,"""        $fresh = function () use (&$lines, &$tables, $setup): void {
            $lines = new LineCache(new LineBuilder($this->fonts));
            $tables = new TableModels($lines, $setup->limits, $this->warnings);
        };""","""        $fresh = function () use (&$lines, &$tables, &$atomics, $setup): void {
            [$lines, $tables, $atomics] = $this->caches($setup);
        };""")
sub(P,"""$counted = function () use ($root, $styles, $area, &$lines, &$tables, $setup,""","""$counted = function () use ($root, $styles, $area, &$lines, &$tables, &$atomics, $setup,""")
sub(P,"""foreach ($this->pages($root, $styles, $area, $lines, $tables, $setup) as $number => $fragment) {
                $total = $number;""","""foreach ($this->pages($root, $styles, $area, $lines, $tables, $atomics, $setup) as $number => $fragment) {
                $total = $number;""")
sub(P,"""        foreach ($this->pages($root, $styles, $area, $lines, $tables, $setup) as $number => $fragment) {
            $style""","""        foreach ($this->pages($root, $styles, $area, $lines, $tables, $atomics, $setup) as $number => $fragment) {
            $style""")
sub(P,"""    /**
     * @param  \\Closure(PageStyle): array{float, float}  $area  top and height of the content area
     * @return""","""    /** @return array{LineCache, TableModels, Atomics} What a run over the pages measures with */
    private function caches(PageSetup $setup): array
    {
        $builder = new LineBuilder($this->fonts);
        $lines = new LineCache($builder);
        $tables = new TableModels($lines, $setup->limits, $this->warnings);
        $atomics = new Atomics($lines, $tables);
        $builder->atomicsWith($atomics);

        return [$lines, $tables, $atomics];
    }

    /**
     * @param  \\Closure(PageStyle): array{float, float}  $area  top and height of the content area
     * @return""")
sub(P,"""LineCache $lines, TableModels $tables, PageSetup $setup): \\Generator""","""LineCache $lines, TableModels $tables, Atomics $atomics, PageSetup $setup): \\Generator""")
sub(P,"""        // Building the boxes left cycles behind""","""        $positioner = ($root->notes->positions ?? false) ? new Positioner($tables, $this->warnings, $root) : null;
        // Building the boxes left cycles behind""")
sub(P,"""            $lines->nextPage();
            $constraints = new Constraints($styles->contentWidth(), $area($styles->page($number))[1], true);
            // A new layout for each page, so that only the line cache outlives it.
            $layout = new BlockLayout($lines, $solid, $tables);
            $fragment = self::withoutCollector(static fn (): Fragment => $layout->layoutRoot($root, $constraints, $token));
            $token = $fragment->breakToken;

            yield $number => $fragment;
        } while ($token !== null);""","""            $lines->nextPage();
            $atomics->nextPage();
            $width = $styles->contentWidth();
            $height = $area($styles->page($number))[1];
            $constraints = new Constraints($width, $height, true);
            // A new layout for each page, so that only the line cache outlives it.
            $layout = new BlockLayout($lines, $solid, $tables);
            $isOver = $number > 1 && $token === null;
            $fragment = self::withoutCollector(static function () use ($layout, $root, $constraints, $token, $positioner, $isOver, $width, $height): Fragment {
                // A page below the end of the flow has only positioned boxes.
                $fragment = $isOver ? new Fragment($root, width: $width, isFirst: false, isLast: false) : $layout->layoutRoot($root, $constraints, $token);
                if ($positioner === null) {
                    return $fragment;
                }
                $token = $fragment->breakToken;
                $fragment = $positioner->page($fragment, $layout, $width, $height);
                $fragment->breakToken = $token;

                return $fragment;
            });
            $token = $fragment->breakToken;

            yield $number => $fragment;
        } while ($token !== null || $positioner?->isWaiting());""")
sub(P,"""use Papyrus\\Diagnostics\\Warnings;
""","""use Papyrus\\Diagnostics\\Warnings;
use Papyrus\\Layout\\Atomics;
""")
sub(P,"""use Papyrus\\Layout\\LineBuilder;
""","""use Papyrus\\Layout\\LineBuilder;
use Papyrus\\Layout\\Positioner;
""")
P='src/Paged/Stamp.php'
sub(P,"""        return (new BlockLayout($this->inline))->layoutRoot($wrapper, new Constraints($width, 1e9, true));
    }""","""        $layout = new BlockLayout($this->inline);
        $fragment = $layout->layoutRoot($wrapper, new Constraints($width, 1e9, true));
        if (! ($wrapper->notes->positions ?? false)) {
            return $fragment;
        }
        // The box is as high as its content, and that is the area that positioned boxes refer to.
        $positioner = new Positioner(new TableModels($this->inline), $this->warnings, $wrapper, true);

        return $positioner->page($fragment, $layout, $width, $fragment->y + $fragment->height);
    }""")
sub(P,"""    public function __construct(private readonly InlineLayout $inline, private readonly Painter $painter)""","""    public function __construct(private readonly InlineLayout $inline, private readonly Painter $painter, private readonly Warnings $warnings = new Warnings)""")
sub(P,"""use Papyrus\\Layout\\InlineLayout;
""","""use Papyrus\\Diagnostics\\Warnings;
use Papyrus\\Layout\\InlineLayout;
use Papyrus\\Layout\\Positioner;
use Papyrus\\Layout\\TableModels;
""")
sub('src/Paged/PageRenderer.php',"""$stamp = new Stamp($lines, $painter);""","""$stamp = new Stamp($lines, $painter, $this->warnings);""")
P='src/Paint/Painter.php'
sub(P,"""        $fragment = $item->fragment;
        $anchors""","""        $fragment = $item->fragment;
        // Where a relative one was shifted to
        $x += $fragment->x;
        $y += $fragment->y;
        $anchors""")
