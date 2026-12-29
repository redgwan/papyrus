<?php

declare(strict_types=1);

namespace Papyrus\Pdf;

use Papyrus\Import\PageRanges;

/** A watermark ready to be placed: centred on the page and turned. @internal */
final readonly class Stamped
{
    /**
     * @param  float|null  $scale  null fits the turned drawing into the page
     * @param  float  $angle  Degrees, counterclockwise
     */
    public function __construct(
        public CanvasForm $form,
        public ?float $scale,
        public float $angle,
        public float $opacity,
        public bool $behind,
        public ?PageRanges $pages,
    ) {
    }

    /** @return array{float, float, float, float, float, float} */
    public function matrix(float $width, float $height): array
    {
        $cos = cos(deg2rad($this->angle));
        $sin = sin(deg2rad($this->angle));
        $w = $this->form->width;
        $h = $this->form->height;
        $scale = $this->scale
            ?? 0.8 * min($width / ($w * abs($cos) + $h * abs($sin)), $height / ($w * abs($sin) + $h * abs($cos)));
        [$a, $b] = [$scale * $cos, $scale * $sin];

        return [$a, $b, -$b, $a, $width / 2 - ($a * $w - $b * $h) / 2, $height / 2 - ($b * $w + $a * $h) / 2];
    }
}
