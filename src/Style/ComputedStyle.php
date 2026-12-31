<?php

declare(strict_types=1);

namespace Papyrus\Style;

/**
 * Computed values for one element. Typed on purpose: a misspelt property is a static
 * analysis error. "auto", "none" and "normal" are null where noted.
 */
final readonly class ComputedStyle
{
    /**
     * @param  string  $display  block, inline, list-item, none, table or one of the table-* values; others fall back with a warning
     * @param  Length|null  $marginTop  null is auto, likewise the other margins
     * @param  Length|null  $width  null is auto, likewise $height
     * @param  Length|null  $maxWidth  null is none, likewise $maxHeight
     * @param  list<string>  $fontFamily  Lowercase names in order of preference
     * @param  ?float  $lineHeight  Used line height in px, already multiplied out; null is `normal`,
     *                             which layout takes from the fonts
     * @param  float  $baselineShift  From vertical-align, relative to the parent, positive is up
     * @param  string  $verticalAlign  For table cells: baseline, top, middle or bottom
     * @param  string  $textAlign  start (the initial value, laid out as left), left, right, center, justify or -webkit-center
     * @param  list<Decoration>  $textDecoration  Lines in effect here, outermost element's first
     * @param  string  $breakBefore  auto, avoid or page
     * @param  string  $breakAfter  auto, avoid or page
     * @param  string  $breakInside  auto or avoid
     * @param  array<string, list<\Papyrus\Css\Token>>  $custom  Custom properties, inherited
     * @param  list<BackgroundImage|Gradient|null>  $backgroundImage  One per layer, top first; the other
     *                                                       background lists repeat to match it
     * @param  list<array{Length, Length}>  $backgroundPosition  x and y; a percentage is of the free space
     * @param  list<'cover'|'contain'|array{Length|null, Length|null}>  $backgroundSize  null is auto
     * @param  list<array{bool, bool}>  $backgroundRepeat  Across and down
     * @param  list<string>  $backgroundOrigin  border-box, padding-box or content-box
     * @param  list<string>  $backgroundClip  As for the origin
     * @param  array{float, float}  $borderSpacing  Across and down
     * @param  list<BoxShadow>  $boxShadow  The first is on top
     * @param  list<array{string, list<Length|float>}>  $transform  translate, scale, rotate, skew or
     *                                                        matrix functions; angles in degrees
     * @param  array{Length, Length}  $transformOrigin  Percentages are of the border box
     * @param  array{Length, Length}|null  $borderTopLeftRadius  Across and down; null is square, likewise the other corners
     * @param  array{Length, Length}|null  $borderTopRightRadius
     * @param  array{Length, Length}|null  $borderBottomRightRadius
     * @param  array{Length, Length}|null  $borderBottomLeftRadius
     * @param  string  $captionSide  top or bottom
     */
    public function __construct(
        public string $display = 'inline',
        public ?Length $marginTop = new Length(0),
        public ?Length $marginRight = new Length(0),
        public ?Length $marginBottom = new Length(0),
        public ?Length $marginLeft = new Length(0),
        public Length $paddingTop = new Length(0),
        public Length $paddingRight = new Length(0),
        public Length $paddingBottom = new Length(0),
        public Length $paddingLeft = new Length(0),
        public float $borderTopWidth = 0.0,
        public float $borderRightWidth = 0.0,
        public float $borderBottomWidth = 0.0,
        public float $borderLeftWidth = 0.0,
        public BorderStyle $borderTopStyle = BorderStyle::None,
        public BorderStyle $borderRightStyle = BorderStyle::None,
        public BorderStyle $borderBottomStyle = BorderStyle::None,
        public BorderStyle $borderLeftStyle = BorderStyle::None,
        public Color $borderTopColor = new Color(0, 0, 0),
        public Color $borderRightColor = new Color(0, 0, 0),
        public Color $borderBottomColor = new Color(0, 0, 0),
        public Color $borderLeftColor = new Color(0, 0, 0),
        public ?Length $width = null,
        public ?Length $height = null,
        public Length $minWidth = new Length(0),
        public Length $minHeight = new Length(0),
        public ?Length $maxWidth = null,
        public ?Length $maxHeight = null,
        public bool $borderBox = false,
        public Color $color = new Color(0, 0, 0),
        public Color $backgroundColor = new Color(0, 0, 0, 0),
        public array $fontFamily = ['sans-serif'],
        public float $fontSize = 16.0,
        public int $fontWeight = 400,
        public bool $italic = false,
        public ?float $lineHeight = null,
        public float $baselineShift = 0.0,
        public string $verticalAlign = 'baseline',
        public string $textAlign = 'start',
        public Length $textIndent = new Length(0),
        public array $textDecoration = [],
        public string $textTransform = 'none',
        public string $whiteSpace = 'normal',
        public bool $breakWords = false,
        public string $wordBreak = 'normal',
        public string $lineBreak = 'auto',
        public float $letterSpacing = 0.0,
        public string $listStyleType = 'disc',
        public bool $visible = true,
        public string $breakBefore = 'auto',
        public string $breakAfter = 'auto',
        public string $breakInside = 'auto',
        public int $orphans = 2,
        public int $widows = 2,
        public array $custom = [],
        public array $backgroundImage = [null],
        public array $backgroundPosition = [[new Length(0), new Length(0)]],
        public array $backgroundSize = [[null, null]],
        public array $backgroundRepeat = [[true, true]],
        public string $backgroundAttachment = 'scroll',
        public array $backgroundOrigin = ['padding-box'],
        public array $backgroundClip = ['border-box'],
        public string $direction = 'ltr',
        public string $unicodeBidi = 'normal',
        public string $language = '',
        public bool $tableFixed = false,
        public bool $borderCollapse = false,
        public array $borderSpacing = [0.0, 0.0],
        public string $captionSide = 'top',
        public bool $emptyCells = true,
        public ?array $borderTopLeftRadius = null,
        public ?array $borderTopRightRadius = null,
        public ?array $borderBottomRightRadius = null,
        public ?array $borderBottomLeftRadius = null,
        public float $opacity = 1.0,
        public string $blendMode = 'normal',
        public array $boxShadow = [],
        public array $transform = [],
        public array $transformOrigin = [new Length(0, 50), new Length(0, 50)],
        /** @var ?array{'fill'|'contain'|'cover'|'none'|'scale-down', ?array{Length, Length}} object-fit and object-position; null is the initial values */
        public ?array $objectFit = null,
        /** @var list<array{string, int}> */
        public array $counterReset = [],
        /** @var list<array{string, int}> */
        public array $counterIncrement = [],
        /** @var list<array{string, int}> */
        public array $counterSet = [],
        /** @var list<array{string, list<mixed>}> Name and content parts of each "string-set" */
        public array $stringSet = [],
        /** What few elements have: how they leave the flow or stand beside what has left it */
        public ?Placement $placement = null,
    ) {
    }

    public function hasSpacingAbove(): bool
    {
        return $this->borderTopWidth > 0 || $this->paddingTop->px !== 0.0 || $this->paddingTop->percent !== 0.0;
    }

    public function hasSpacingBelow(): bool
    {
        return $this->borderBottomWidth > 0 || $this->paddingBottom->px !== 0.0 || $this->paddingBottom->percent !== 0.0;
    }
}
