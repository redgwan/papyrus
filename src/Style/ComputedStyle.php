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
     * @param  string  $display  block, inline, list-item or none; others fall back with a warning
     * @param  Length|null  $marginTop  null is auto, likewise the other margins
     * @param  Length|null  $width  null is auto, likewise $height
     * @param  Length|null  $maxWidth  null is none, likewise $maxHeight
     * @param  list<string>  $fontFamily  Lowercase names in order of preference
     * @param  float  $lineHeight  Used line height in px, already multiplied out
     * @param  float  $baselineShift  From vertical-align, relative to the parent, positive is up
     * @param  string  $textDecoration  Space-separated lines in effect here, including ancestors', or ''
     * @param  string  $breakBefore  auto, avoid or page
     * @param  string  $breakAfter  auto, avoid or page
     * @param  string  $breakInside  auto or avoid
     * @param  array<string, list<\Papyrus\Css\Token>>  $custom  Custom properties, inherited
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
        public float $lineHeight = 19.2,
        public float $baselineShift = 0.0,
        public string $textAlign = 'left',
        public Length $textIndent = new Length(0),
        public string $textDecoration = '',
        public string $textTransform = 'none',
        public string $whiteSpace = 'normal',
        public bool $breakWords = false,
        public float $letterSpacing = 0.0,
        public string $listStyleType = 'disc',
        public bool $visible = true,
        public string $breakBefore = 'auto',
        public string $breakAfter = 'auto',
        public string $breakInside = 'auto',
        public int $orphans = 2,
        public int $widows = 2,
        public array $custom = [],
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
