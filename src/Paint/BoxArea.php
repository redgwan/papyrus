<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Style\ComputedStyle;

/** A border box and the borders and padding inside it, each as top, right, bottom, left. */
final readonly class BoxArea
{
    /**
     * @param  array{float, float, float, float}  $border
     * @param  array{float, float, float, float}  $padding
     */
    public function __construct(
        public float $x,
        public float $y,
        public float $width,
        public float $height,
        public array $border = [0.0, 0.0, 0.0, 0.0],
        public array $padding = [0.0, 0.0, 0.0, 0.0],
        public ?RoundedRect $rounded = null,
        /** @var array{bool, bool, bool, bool} Which edges are not cut off a sliced box */
        public array $edges = [true, true, true, true],
    ) {
    }

    /**
     * The flags leave out the edges of a sliced box.
     *
     * @param  float  $container  Width that percentage padding refers to
     */
    public static function of(
        ComputedStyle $style,
        float $x,
        float $y,
        float $width,
        float $height,
        float $container,
        bool $top = true,
        bool $right = true,
        bool $bottom = true,
        bool $left = true,
    ): self {
        return new self($x, $y, $width, $height, [
            $top ? $style->borderTopWidth : 0.0,
            $right ? $style->borderRightWidth : 0.0,
            $bottom ? $style->borderBottomWidth : 0.0,
            $left ? $style->borderLeftWidth : 0.0,
        ], [
            $top ? $style->paddingTop->resolve($container) : 0.0,
            $right ? $style->paddingRight->resolve($container) : 0.0,
            $bottom ? $style->paddingBottom->resolve($container) : 0.0,
            $left ? $style->paddingLeft->resolve($container) : 0.0,
        ], RoundedRect::of($style, $x, $y, $width, $height, $top, $right, $bottom, $left), [$top, $right, $bottom, $left]);
    }

    /**
     * The rounded outline of one of the box's rectangles, or null when it is a plain one.
     *
     * @param  string  $box  border-box, padding-box or content-box
     */
    public function shape(string $box): ?RoundedRect
    {
        if ($this->rounded === null) {
            return null;
        }
        $shape = $this->rounded->inset(...match ($box) {
            'padding-box' => $this->border,
            'content-box' => array_map(static fn (float $a, float $b): float => $a + $b, $this->border, $this->padding),
            default => [0.0, 0.0, 0.0, 0.0],
        });

        return $shape->isSquare() ? null : $shape;
    }

    /**
     * @param  string  $box  border-box, padding-box or content-box
     * @return array{float, float, float, float} x, y, width and height
     */
    public function rectangle(string $box): array
    {
        $inset = match ($box) {
            'padding-box' => $this->border,
            'content-box' => array_map(static fn (float $a, float $b): float => $a + $b, $this->border, $this->padding),
            default => [0.0, 0.0, 0.0, 0.0],
        };

        return [
            $this->x + $inset[3],
            $this->y + $inset[0],
            max(0.0, $this->width - $inset[1] - $inset[3]),
            max(0.0, $this->height - $inset[0] - $inset[2]),
        ];
    }
}
