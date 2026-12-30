<?php

declare(strict_types=1);

namespace Papyrus\Svg;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Paint\Matrix;
use Papyrus\Style\Color;

/** The properties of one element that drawing needs, computed from its parent's. @internal */
final class SvgStyle
{
    private const array CAPS = ['butt' => 0, 'round' => 1, 'square' => 2];

    private const array JOINS = ['miter' => 0, 'round' => 1, 'bevel' => 2, 'miter-clip' => 0];

    private const int MAX_DASHES = 32;

    /** @var array{string|null, Color|null, bool} Gradient id, colour (null with false: none), currentColor */
    public array $fill = [null, null, false];

    /** @var array{string|null, Color|null, bool} */
    public array $stroke = [null, null, false];

    public bool $evenOdd = false;

    public bool $clipEvenOdd = false;

    public float $strokeWidth = 1.0;

    public int $cap = 0;

    public int $join = 0;

    public float $miterLimit = 4.0;

    /** @var list<float> */
    public array $dash = [];

    public float $dashOffset = 0.0;

    public float $fillOpacity = 1.0;

    public float $strokeOpacity = 1.0;

    public Color $color;

    public bool $visible = true;

    /** @var list<string> */
    public array $fontFamily = ['sans-serif'];

    public float $fontSize = 16.0;

    public int $fontWeight = 400;

    public bool $italic = false;

    public string $anchor = 'start';

    public bool $rtl = false;

    public string $baseline = 'alphabetic';

    public bool $preserveSpace = false;

    // The rest is not inherited.

    public float $opacity = 1.0;

    public bool $displayed = true;

    public ?Matrix $transform = null;

    public ?string $clipPath = null;

    public Color $stopColor;

    public float $stopOpacity = 1.0;

    public bool $overflowVisible = false;

    /** The parent's values of what is not inherited, for "inherit" */
    private ?self $parent = null;

    private const array FIELDS = [
        'fill' => 'fill', 'stroke' => 'stroke', 'fill-rule' => 'evenOdd', 'clip-rule' => 'clipEvenOdd',
        'stroke-width' => 'strokeWidth', 'stroke-linecap' => 'cap', 'stroke-linejoin' => 'join',
        'stroke-miterlimit' => 'miterLimit', 'stroke-dasharray' => 'dash', 'stroke-dashoffset' => 'dashOffset',
        'opacity' => 'opacity', 'fill-opacity' => 'fillOpacity', 'stroke-opacity' => 'strokeOpacity', 'color' => 'color',
        'display' => 'displayed', 'visibility' => 'visible', 'transform' => 'transform', 'font-family' => 'fontFamily',
        'font-size' => 'fontSize', 'font-weight' => 'fontWeight', 'font-style' => 'italic', 'text-anchor' => 'anchor',
        'direction' => 'rtl', 'dominant-baseline' => 'baseline', 'clip-path' => 'clipPath', 'stop-color' => 'stopColor',
        'stop-opacity' => 'stopOpacity', 'overflow' => 'overflowVisible',
    ];

    private const array NOT_INHERITED = ['opacity', 'display', 'transform', 'clip-path', 'stop-color', 'stop-opacity', 'overflow'];

    /** Properties that are not supported, with the values that ask for nothing */
    private const array UNREAD = [
        'letter-spacing' => ['normal'], 'word-spacing' => ['normal'], 'text-decoration' => ['none'],
        'text-decoration-line' => ['none'], 'vector-effect' => ['none'], 'paint-order' => ['normal'],
        'baseline-shift' => ['baseline'], 'alignment-baseline' => ['auto', 'baseline'],
        'writing-mode' => ['horizontal-tb', 'lr', 'lr-tb'], 'font-variant' => ['normal'],
        'font-stretch' => ['normal', '100%'], 'text-transform' => ['none'], 'mix-blend-mode' => ['normal'],
        'isolation' => ['auto'],
    ];

    public function __construct()
    {
        $this->color = new Color(0, 0, 0, 1);
        $this->stopColor = new Color(0, 0, 0, 1);
        $this->fill = [null, new Color(0, 0, 0, 1), false];
    }

    /** What a child starts with. */
    public function inherit(): self
    {
        $child = clone $this;
        $child->parent = clone $this;
        $child->parent->parent = null;
        $child->overflowVisible = false;
        $child->opacity = 1.0;
        $child->displayed = true;
        $child->transform = null;
        $child->clipPath = null;
        $child->stopColor = new Color(0, 0, 0, 1);
        $child->stopOpacity = 1.0;

        return $child;
    }

    /**
     * Applies what an element declares, over what it inherits.
     *
     * @param  array<string, string>  $declared  By property
     * @param  array{float, float}  $viewport  For percentages
     */
    public function declare(array $declared, array $viewport, Warnings $warnings): void
    {
        // Sizes in "em" and "currentColor" go by these.
        foreach (['color', 'font-size'] as $first) {
            if (isset($declared[$first])) {
                $this->set($first, $declared[$first], $viewport, $warnings);
                unset($declared[$first]);
            }
        }
        foreach ($declared as $property => $value) {
            $this->set($property, $value, $viewport, $warnings);
        }
    }

    /** @param array{float, float} $viewport */
    private function set(string $property, string $value, array $viewport, Warnings $warnings): void
    {
        // Read for each element that declares it, so not at any length; of font names the first count.
        if (strlen($value) > Node::MAX_VALUE) {
            if ($property !== 'font-family') {
                $warnings->add("SVG: a value of \"$property\" over ".Node::MAX_VALUE.' bytes is ignored');

                return;
            }
            $value = substr($value, 0, Node::MAX_VALUE);
        }
        $value = trim($value);
        $keyword = strtolower($value);
        if (in_array($keyword, ['inherit', 'initial', 'unset', 'revert'], true)) {
            $this->reset($property, $keyword);

            return;
        }
        if (str_contains($keyword, 'var(')) {
            $warnings->add('SVG: var() is not supported in SVG styles');

            return;
        }
        $diagonal = hypot($viewport[0], $viewport[1]) / M_SQRT2;
        $known = true;
        switch ($property) {
            case 'fill':
            case 'stroke':
                $paint = $this->paint($value, $warnings);
                if ($paint === null) {
                    $known = false;
                } else {
                    $this->$property = $paint;
                }
                break;
            case 'fill-rule':
                $this->evenOdd = $keyword === 'evenodd';
                break;
            case 'clip-rule':
                $this->clipEvenOdd = $keyword === 'evenodd';
                break;
            case 'stroke-width':
                $width = Values::length($value, $diagonal, $this->fontSize);
                if ($width !== null && $width >= 0) {
                    $this->strokeWidth = $width;
                } else {
                    $known = false;
                }
                break;
            case 'stroke-linecap':
                $this->cap = self::CAPS[$keyword] ?? $this->cap;
                break;
            case 'stroke-linejoin':
                $this->join = self::JOINS[$keyword] ?? $this->join;
                break;
            case 'stroke-miterlimit':
                $limit = Values::number($value);
                $this->miterLimit = $limit !== null && $limit >= 1 ? min(1000.0, $limit) : $this->miterLimit;
                break;
            case 'stroke-dasharray':
                $this->dash = $this->dashes($value, $diagonal, $warnings);
                break;
            case 'stroke-dashoffset':
                $offset = Values::length($value, $diagonal, $this->fontSize);
                $this->dashOffset = $offset ?? $this->dashOffset;
                $known = $offset !== null;
                break;
            case 'opacity':
            case 'fill-opacity':
            case 'stroke-opacity':
            case 'stop-opacity':
                $amount = Values::fraction($value);
                if ($amount !== null) {
                    $name = ['opacity' => 'opacity', 'fill-opacity' => 'fillOpacity', 'stroke-opacity' => 'strokeOpacity', 'stop-opacity' => 'stopOpacity'][$property];
                    $this->$name = max(0.0, min(1.0, $amount));
                } else {
                    $known = false;
                }
                break;
            case 'color':
            case 'stop-color':
                $color = Values::color($value, $this->color);
                if ($color === null) {
                    $known = false;
                } elseif ($property === 'color') {
                    $this->color = $color;
                } else {
                    $this->stopColor = $color;
                }
                break;
            case 'display':
                $this->displayed = $keyword !== 'none';
                break;
            case 'visibility':
                $this->visible = $keyword === 'visible';
                break;
            case 'transform':
                $this->transform = Values::transform($value);
                $known = $this->transform !== null;
                break;
            case 'transform-origin':
                $warnings->add('SVG: "transform-origin" is not supported');
                break;
            case 'font-family':
                $families = [];
                foreach (explode(',', substr($value, 0, 500)) as $family) {
                    $family = trim($family, " \t\r\n\f\"'");
                    if ($family !== '') {
                        $families[] = $family;
                    }
                }
                $this->fontFamily = $families === [] ? $this->fontFamily : $families;
                break;
            case 'font-size':
                $size = Values::length($value, $this->fontSize, $this->fontSize)
                    ?? ['xx-small' => 9.0, 'x-small' => 10.0, 'small' => 13.0, 'medium' => 16.0, 'large' => 18.0, 'x-large' => 24.0, 'xx-large' => 32.0][$keyword] ?? null;
                if ($size !== null && $size >= 0) {
                    $this->fontSize = min(100_000.0, $size);
                } else {
                    $known = false;
                }
                break;
            case 'font-weight':
                $weight = ['normal' => 400, 'bold' => 700, 'bolder' => 700, 'lighter' => 300][$keyword] ?? Values::number($value);
                $this->fontWeight = $weight === null ? $this->fontWeight : (int) max(1, min(1000, $weight));
                break;
            case 'font-style':
                $this->italic = $keyword === 'italic' || str_starts_with($keyword, 'oblique');
                break;
            case 'text-anchor':
                $this->anchor = in_array($keyword, ['start', 'middle', 'end'], true) ? $keyword : $this->anchor;
                break;
            case 'direction':
                $this->rtl = $keyword === 'rtl';
                break;
            case 'dominant-baseline':
                if (in_array($keyword, ['auto', 'alphabetic', 'middle', 'central', 'hanging', 'text-before-edge', 'text-after-edge'], true)) {
                    $this->baseline = $keyword;
                } else {
                    $warnings->add('SVG: this "dominant-baseline" is not supported');
                }
                break;
            case 'clip-path':
                if (preg_match('~^url\(\s*+["\']?#([^"\')]{1,200}+)["\']?\s*+\)$~', $value, $match) === 1) {
                    $this->clipPath = $match[1];
                } elseif ($keyword !== 'none') {
                    $warnings->add('SVG: "clip-path" can only name a <clipPath> in the same document');
                }
                break;
            case 'filter':
            case 'mask':
            case 'marker':
            case 'marker-start':
            case 'marker-mid':
            case 'marker-end':
                if ($keyword !== 'none') {
                    $warnings->add('SVG: '.($property === 'filter' ? 'filters' : ($property === 'mask' ? 'masks' : 'markers')).' are not supported');
                }
                break;
            case 'overflow':
                $this->overflowVisible = $keyword === 'visible';
                break;
            case 'x':
            case 'y':
            case 'width':
            case 'height':
            case 'cx':
            case 'cy':
            case 'r':
            case 'rx':
            case 'ry':
            case 'd':
                if ($keyword !== 'auto') {
                    $warnings->add("SVG: \"$property\" set in CSS is not supported; only the attribute counts");
                }
                break;
            default:
                // Left out silently, these would draw something else than asked for.
                if (isset(self::UNREAD[$property]) && ! in_array($keyword, self::UNREAD[$property], true)
                    && Values::length($keyword, 0.0) !== 0.0) {
                    $warnings->add("SVG: \"$property\" is not supported");
                }
        }
        if (! $known) {
            $warnings->add("SVG: ignored invalid value for \"$property\"");
        }
    }

    /** Applies a keyword that every property takes. */
    private function reset(string $property, string $keyword): void
    {
        $field = self::FIELDS[$property] ?? null;
        $inherited = ! in_array($property, self::NOT_INHERITED, true);
        // What is inherited already is the parent's value.
        if ($field === null || ($inherited && $keyword !== 'initial')) {
            return;
        }
        if ($keyword === 'inherit') {
            $this->$field = $this->parent->$field ?? $this->$field;
        } else {
            $this->$field = (new self)->$field;
        }
    }

    /** @return array{string|null, Color|null, bool}|null */
    private function paint(string $value, Warnings $warnings): ?array
    {
        $id = null;
        if (preg_match('~^url\(\s*+["\']?([^"\')]*+)["\']?\s*+\)\s*+(.*)$~s', $value, $match) === 1) {
            if (str_starts_with($match[1], '#')) {
                $id = substr($match[1], 1);
            } else {
                $warnings->add('SVG: external references are not loaded');
            }
            $value = trim($match[2]);
            if ($value === '') {
                return [$id, null, false];
            }
        }
        $keyword = strtolower($value);
        if ($keyword === 'none' || $keyword === 'context-fill' || $keyword === 'context-stroke') {
            return [$id, null, false];
        }
        if ($keyword === 'currentcolor') {
            return [$id, null, true];
        }
        $color = Values::color($value, $this->color);

        return $color === null ? null : [$id, $color, false];
    }

    /** @return list<float> */
    private function dashes(string $value, float $base, Warnings $warnings): array
    {
        if (strtolower($value) === 'none') {
            return [];
        }
        $parts = preg_split('~[ \t\r\n\f,]++~', $value, self::MAX_DASHES + 1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($parts) > self::MAX_DASHES) {
            $warnings->add('SVG: a dash pattern with more than '.self::MAX_DASHES.' lengths is drawn solid');

            return [];
        }
        $dashes = [];
        foreach ($parts as $part) {
            $length = Values::length($part, $base, $this->fontSize);
            if ($length === null || $length < 0) {
                return [];
            }
            $dashes[] = $length;
        }
        if (array_sum($dashes) <= 0) {
            return [];
        }
        // Dashes far below a pixel cost a viewer dearly and look solid anyway.
        if (array_sum($dashes) < 0.01) {
            $warnings->add('SVG: a dash pattern too fine to see is drawn solid');

            return [];
        }

        return count($dashes) % 2 === 1 ? [...$dashes, ...$dashes] : $dashes;
    }
}
