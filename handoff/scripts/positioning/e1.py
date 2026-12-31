import re
def sub(p,a,b,c=1):
    s=open(p).read()
    assert s.count(a)>=1,(p,a)
    s=s.replace(a,b,c)
    open(p,'w').write(s)
P='src/Style/Placement.php'
sub(P,"""     *                           holds its floats, and keeps beside those of others
     */""","""     *                           holds its floats, and keeps beside those of others
     * @param  string|null  $position  relative, absolute or fixed
     * @param  array{Length|null, Length|null, Length|null, Length|null}  $offsets  top, right, bottom, left; null is auto
     * @param  int|null  $zIndex  null is auto
     */""")
sub(P,"""        public bool $isContext = false,
    ) {""","""        public bool $isContext = false,
        public ?string $position = null,
        public array $offsets = [null, null, null, null],
        public ?int $zIndex = null,
    ) {""")
sub(P,"""    /** One object for all elements alike, or null for the usual case. */
    public static function of(?string $running, ?Side $float, ?Side $clear, bool $isContext): ?self
    {""","""    /** Out of the flow: absolute or fixed */
    public function isAbsolute(): bool
    {
        return $this->position === 'absolute' || $this->position === 'fixed';
    }

    /**
     * One object for all elements alike, or null for the usual case.
     *
     * @param  array{Length|null, Length|null, Length|null, Length|null}  $offsets
     */
    public static function of(?string $running, ?Side $float, ?Side $clear, bool $isContext, ?string $position = null, array $offsets = [null, null, null, null], ?int $zIndex = null): ?self
    {
        if ($position !== null) {
            return new self($running, $float, $clear, $isContext, $position, $offsets, $zIndex);
        }""")

P='src/Css/Properties.php'
sub(P,"        'position' => ['running', false],\n","""        'position' => ['position', false],
        'top' => ['top', false],
        'right' => ['right', false],
        'bottom' => ['bottom', false],
        'left' => ['left', false],
        'z-index' => ['zIndex', false],
""")
sub(P,"""        'border-inline-end-color' => ['border-right-color', 'border-left-color'],
    ];""","""        'border-inline-end-color' => ['border-right-color', 'border-left-color'],
        'inset-inline-start' => ['left', 'right'],
        'inset-inline-end' => ['right', 'left'],
        'inset-block-start' => ['top', 'top'],
        'inset-block-end' => ['bottom', 'bottom'],
    ];""")
sub(P,"""        'border-right-style' => true, 'border-left-color' => true, 'border-right-color' => true,
    ];""","""        'border-right-style' => true, 'border-left-color' => true, 'border-right-color' => true,
        'left' => true, 'right' => true, 'top' => true, 'bottom' => true,
    ];""")
sub(P,"""        if ($name === 'position') {
            return self::position($value);
        }""","""        if ($name === 'position') {
            return self::position($value, $context);
        }""")
sub(P,"""            'width', 'height' => $keyword === 'auto' ? null""","""            'top', 'right', 'bottom', 'left' => $keyword === 'auto' ? null : Values::length($part, $values),
            'z-index' => self::zIndex($part, $keyword),
            'width', 'height' => $keyword === 'auto' ? null""")
s=open(P).read()
i=s.index('    /**\n     * "static", or "running(name)"')
j=s.index("    /** A string holding a language tag")
s=s[:i]+'''    /**
     * A keyword in a list, or "running(name)", which takes the element out of the flow for element().
     *
     * @param  list<Token>  $value
     * @return array{string}|string|null null is static, a string is the name of running()
     */
    private static function position(array $value, PropertyContext $context): array|string|null
    {
        $keyword = Values::keyword($value);
        if ($keyword === 'static') {
            return null;
        }
        if ($keyword === 'sticky' || $keyword === '-webkit-sticky') {
            $context->warnings->add('"position: sticky" is shown as "relative" without offsets');

            return ['sticky'];
        }
        if ($keyword === 'relative' || $keyword === 'absolute' || $keyword === 'fixed') {
            return [$keyword];
        }
        $words = array_values(array_filter($value, static fn (Token $token): bool => $token->type !== 'ws'));
        $running = count($words) === 3 && $words[0]->type === 'function' && $words[0]->value === 'running'
            && $words[1]->type === 'ident' && $words[2]->type === ')';

        return $running ? $words[1]->value : throw new InvalidValue();
    }

    /** @param non-empty-list<Token> $part */
    private static function zIndex(array $part, ?string $keyword): ?int
    {
        if ($keyword === 'auto') {
            return null;
        }
        $token = $part[0];
        if (count($part) !== 1 || $token->type !== 'number' || floor($token->number) !== (float) $token->number) {
            throw new InvalidValue();
        }

        return (int) max(-2147483647.0, min(2147483647.0, (float) $token->number));
    }

'''+s[j:]
open(P,'w').write(s)
sub(P,"""        if (in_array($keyword, ['block', 'inline', 'list-item', 'flow-root', 'none', ...self::TABLE_PARTS], true)) {""","""        if (in_array($keyword, ['block', 'inline', 'inline-block', 'inline-table', 'list-item', 'flow-root', 'none', ...self::TABLE_PARTS], true)) {""")
sub(P,"""            $keyword === 'inline-table' => 'table',
            in_array($keyword, ['inline-block', 'inline-flex', 'inline-grid', 'contents'], true) => 'inline',""","""            in_array($keyword, ['inline-flex', 'inline-grid', 'contents'], true) => 'inline',""")

P='src/Css/Shorthands.php'
sub(P,"""            'margin', 'padding' => self::sides("$name-", ''),""","""            'margin', 'padding' => self::sides("$name-", ''),
            'inset' => ['top', 'right', 'bottom', 'left'],
            'inset-block' => ['inset-block-start', 'inset-block-end'],
            'inset-inline' => ['inset-inline-start', 'inset-inline-end'],""")
sub(P,"""            'margin', 'padding', 'border-width', 'border-style', 'border-color' => self::box($longhands, $parts),""","""            'margin', 'padding', 'inset', 'border-width', 'border-style', 'border-color' => self::box($longhands, $parts),
            'inset-block', 'inset-inline' => self::logicalValues($name, $longhands, $parts),""")

P='src/Css/Compiler.php'
sub(P,"""        // Of "position", only running() and "static" are supported.
        $positioned = $name === 'position' && ! $declaration->hasVar && Values::keyword($value) !== 'static'
            && ! self::isKeyword(Values::keyword($value))
            && ($value[0]->type !== 'function' || $value[0]->value !== 'running');
        if ($positioned || ($longhands === null && ! Properties::has($name))) {""","""        if ($longhands === null && ! Properties::has($name)) {""")

P='src/Css/StyleBuilder.php'
sub(P,"""    private const array PLACEMENT = ['running' => null, 'float' => 'none', 'clear' => 'none', 'overflowX' => 'visible', 'overflowY' => 'visible'];""","""    private const array PLACEMENT = ['position' => null, 'top' => null, 'right' => null, 'bottom' => null, 'left' => null, 'zIndex' => null,
        'float' => 'none', 'clear' => 'none', 'overflowX' => 'visible', 'overflowY' => 'visible'];""")
sub(P,"""        return [
            'running' => $placement->running,""","""        [$top, $right, $bottom, $left] = $placement->offsets;

        return [
            'position' => $placement->running ?? ($placement->position === null ? null : [$placement->position]),
            'top' => $top,
            'right' => $right,
            'bottom' => $bottom,
            'left' => $left,
            'zIndex' => $placement->zIndex,""")
sub(P,"""        // The root is out of any flow, and so is a running element.
        $float = $root || $fields['running'] !== null ? null : $side($fields['float']);""","""        // The name of running(), or the keyword in a list
        $running = is_string($fields['position']) ? $fields['position'] : null;
        $position = is_array($fields['position']) && ! $root ? $fields['position'][0] : null;
        $offsets = [null, null, null, null];
        if ($position === 'sticky') {
            $position = 'relative';
        } elseif ($position !== null) {
            $offsets = [$fields['top'], $fields['right'], $fields['bottom'], $fields['left']];
        }
        $isAbsolute = $position === 'absolute' || $position === 'fixed';
        // The root is out of any flow, and so is a running element.
        $float = $root || $running !== null || $isAbsolute ? null : $side($fields['float']);""")
sub(P,"""        if ($float !== null && ($display === 'inline' || str_starts_with($display, 'table-'))) {
            $display = 'block';
        }""","""        if (($float !== null || $isAbsolute) && ($display === 'inline' || $display === 'inline-block' || str_starts_with($display, 'table-'))) {
            $display = 'block';
        } elseif (($float !== null || $isAbsolute) && $display === 'inline-table') {
            $display = 'table';
        }
        if ($root && ($display === 'inline-block' || $display === 'inline-table')) {
            $display = 'block';
        }""")
sub(P,"""        $isContext = $display === 'flow-root'
""","""        $isContext = $display === 'flow-root' || $display === 'inline-block' || $isAbsolute
""")
sub(P,"""        $fields['placement'] = Placement::of($fields['running'], $float, $clear, $isContext && in_array($fields['display'], ['block', 'list-item'], true));""","""        $fields['placement'] = Placement::of($running, $float, $clear, $isContext && in_array($fields['display'], ['block', 'list-item', 'inline-block'], true), $position, $offsets, $position === null ? null : $fields['zIndex']);""")
sub(P,"""        if ($fields['verticalAlign'] !== 'baseline' && $fields['display'] === 'inline') {""","""        // As computed, which says where it would have stood (CSS 2.2, 10.6.4).
        if ($fields['verticalAlign'] !== 'baseline' && $fields['display'] === 'inline') {""")
