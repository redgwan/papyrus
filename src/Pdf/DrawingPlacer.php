<?php

declare(strict_types=1);

namespace Papyrus\Pdf;

use Papyrus\Budget;
use Papyrus\Paint\Command;
use Papyrus\Paint\Drawing;
use Papyrus\Paint\GradientFill;
use Papyrus\Paint\Matrix;
use Papyrus\Pdf\Engine\Page as PdfPage;
use Papyrus\Pdf\Engine\Style\PaperSize;
use Papyrus\Svg\PathData;

/**
 * Shows drawings on pages: each is written once, as a form, and placed wherever it is shown.
 * Apart from the backend, so that documents without drawings do not load it.
 *
 * @internal
 */
final class DrawingPlacer
{
    private const float PT_PER_PX = 0.75;

    /** @var \WeakMap<Drawing, DrawingForm> */
    private \WeakMap $forms;

    /**
     * @param  \WeakMap<GradientFill, array{Engine\PdfShading, Engine\PdfExtGState|null}|null>  $gradients
     * @param  \Closure(PdfPage, Command): void  $draw  Draws the commands that a page knows too
     */
    public function __construct(private readonly \WeakMap $gradients, private readonly \Closure $draw)
    {
        $this->forms = new \WeakMap();
    }

    /**
     * The box is in CSS pixels.
     *
     * @param float $pageHeight In points
     */
    public function place(PdfPage $pdf, Drawing $drawing, float $x, float $y, float $width, float $height, float $pageHeight): void
    {
        if ($width <= 0 || $height <= 0) {
            return;
        }
        $form = $this->forms[$drawing] ??= $this->form($drawing);
        $map = $drawing->viewBox === null
            ? new Matrix(e: $x, f: $y)
            : Drawing::fit($drawing->viewBox, $x, $y, $width, $height, $drawing->align, $drawing->slice);
        $number = static fn (float $value): string => PathData::number($value, 8);
        $name = $pdf->useForm($form);
        // From the drawing's units, y downwards, to points, y upwards. The form starts with what is in
        // force here, and was written for the initial state.
        $pdf->rawContentStream()->raw('q '.implode(' ', array_map($number, [
            $x * self::PT_PER_PX, $pageHeight - ($y + $height) * self::PT_PER_PX, $width * self::PT_PER_PX, $height * self::PT_PER_PX,
        ]))." re W n\n0 g 0 G 0 Tc 1 w 0 J 0 j 10 M [] 0 d\n".implode(' ', array_map($number, [
            $map->a * self::PT_PER_PX, -$map->b * self::PT_PER_PX, $map->c * self::PT_PER_PX, -$map->d * self::PT_PER_PX,
            $map->e * self::PT_PER_PX, $pageHeight - $map->f * self::PT_PER_PX,
        ]))." cm\n/$name Do\nQ\n");
    }

    private function form(Drawing $drawing): DrawingForm
    {
        $canvas = new PdfPage(PaperSize::A4, customDimensionsPt: [1.0, 1.0]);
        $drawer = new DrawingDrawer($canvas, $this->gradients);
        foreach ($drawing->commands as $command) {
            Budget::check();
            if (! $drawer->draw($command)) {
                ($this->draw)($canvas, $command);
            }
        }

        return new DrawingForm($canvas);
    }
}
