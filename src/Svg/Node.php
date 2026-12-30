<?php

declare(strict_types=1);

namespace Papyrus\Svg;

use Papyrus\Diagnostics\Warnings;

/** An element of an SVG, read from XML or from the HTML document. @internal */
final class Node
{
    /** Bytes of a value, where no longer one says more */
    public const int MAX_VALUE = 1000;

    /** Attributes read again each time their element is shown; properties are bounded where declared */
    private const array BOUNDED = [
        'viewBox', 'preserveAspectRatio', 'gradientTransform', 'gradientUnits', 'spreadMethod', 'clipPathUnits',
        'width', 'height', 'cx', 'cy', 'r', 'rx', 'ry', 'fx', 'fy', 'fr', 'x1', 'y1', 'x2', 'y2', 'offset',
    ];

    /** @var list<Node|string> Text is kept only where it is drawn or read */
    public array $children = [];

    /** @var array<string, string> What the style sheets declare for this element */
    public array $sheet = [];

    /** @var array<string, string> The same, marked !important */
    public array $important = [];

    /** @param array<string, string> $attributes "xlink:href" is read as "href" */
    public function __construct(public readonly string $name, public array $attributes = [])
    {
    }

    /**
     * The attributes without the values that are too long to mean anything.
     *
     * @param  array<string, string>  $attributes
     * @return array<string, string>
     */
    public static function bounded(string $name, array $attributes, Warnings $warnings): array
    {
        foreach (self::BOUNDED as $attribute) {
            if (strlen($attributes[$attribute] ?? '') > self::MAX_VALUE) {
                unset($attributes[$attribute]);
                $warnings->add("SVG: a value of \"$attribute\" over ".self::MAX_VALUE.' bytes is ignored');
            }
        }
        // Text may position each letter, of which the first is read; elsewhere there is one value.
        foreach (['x', 'y', 'dx', 'dy'] as $attribute) {
            if (strlen($attributes[$attribute] ?? '') <= self::MAX_VALUE) {
                continue;
            }
            if ($name === 'text' || $name === 'tspan') {
                $attributes[$attribute] = substr($attributes[$attribute], 0, self::MAX_VALUE);
            } else {
                unset($attributes[$attribute]);
                $warnings->add("SVG: a value of \"$attribute\" over ".self::MAX_VALUE.' bytes is ignored');
            }
        }

        return $attributes;
    }

    /** Text that only comments divide is one, so that there are no more texts than elements. */
    public function addText(string $text): void
    {
        $last = count($this->children) - 1;
        if ($last >= 0 && is_string($this->children[$last])) {
            $this->children[$last] .= $text;
        } else {
            $this->children[] = $text;
        }
    }
}
