<?php

declare(strict_types=1);

namespace Papyrus\Pdf;

use Papyrus\Paint\BeginClip;
use Papyrus\Paint\Command;
use Papyrus\Paint\EndClip;
use Papyrus\Paint\FillShape;
use Papyrus\Paint\Polygon;
use Papyrus\Paint\RoundedRect;
use Papyrus\Paint\Shape;
use Papyrus\Paint\StrokeShape;
use Papyrus\Pdf\Engine\Page as PdfPage;
use Papyrus\Style\Color;

/**
 * Writes the drawing commands of visual effects. One instance draws one page, as clips
 * open scopes that later commands close.
 *
 * @internal
 */
final class EffectDrawer
{
    private const float PT_PER_PX = 0.75;

    /** How far from an end of a quarter ellipse the control point of its Bezier curve lies */
    private const float ARC = 0.5522847498;

    /** @var list<array<string, mixed>> */
    private array $scopes = [];

    /** @param float $pageHeight In points */
    public function __construct(private readonly PdfPage $pdf, private readonly float $pageHeight)
    {
    }

    /** False when the command is not one of an effect. */
    public function draw(Command $command): bool
    {
        switch (true) {
            case $command instanceof FillShape:
                $path = $this->path($command->shapes);
                $c = $command->color;
                $this->withAlpha($c, fn () => $this->pdf->rawContentStream()->raw(
                    'q '.self::rgb($c)." rg\n".$path."f*\nQ\n",
                ));

                return true;

            case $command instanceof StrokeShape:
                $path = $this->path([$command->shape]);
                $c = $command->color;
                $dash = array_sum($command->dash) > 0
                    ? implode(' ', array_map(fn (float $v): string => self::number($v * self::PT_PER_PX), $command->dash))
                    : '';
                $this->withAlpha($c, fn () => $this->pdf->rawContentStream()->raw(
                    'q '.self::rgb($c).' RG '.self::number($command->width * self::PT_PER_PX).' w '
                    .($command->roundCaps ? 1 : 0).' J ['.$dash."] 0 d\n".$path."S\nQ\n",
                ));

                return true;

            case $command instanceof BeginClip:
                $this->open();
                $this->pdf->rawContentStream()->raw($this->path($command->shapes)."W* n\n");

                return true;

            case $command instanceof EndClip:
                $this->close();

                return true;
        }

        return false;
    }

    private function open(): void
    {
        $this->scopes[] = $this->pdf->rawContentStream()->openScope();
    }

    private function close(): void
    {
        $scope = array_pop($this->scopes) ?? throw new \LogicException('No scope is open.');
        $this->pdf->rawContentStream()->closeScope($scope);
    }

    /** @param \Closure(): mixed $draw */
    private function withAlpha(Color $color, \Closure $draw): void
    {
        if ($color->alpha >= 1) {
            $draw();

            return;
        }
        $this->pdf->withOpacity($color->alpha, $color->alpha, static function () use ($draw): void {
            $draw();
        });
    }

    /** @param list<Shape> $shapes */
    private function path(array $shapes): string
    {
        $path = '';
        foreach ($shapes as $shape) {
            if ($shape instanceof Polygon) {
                foreach ($shape->points as $i => [$x, $y]) {
                    $path .= $this->point($x, $y).($i === 0 ? " m\n" : " l\n");
                }
                $path .= "h\n";
            } elseif ($shape instanceof RoundedRect) {
                $path .= $this->rounded($shape);
            } else {
                throw new \LogicException('Unknown shape: '.$shape::class);
            }
        }

        return $path;
    }

    private function rounded(RoundedRect $rect): string
    {
        $x1 = $rect->x;
        $y1 = $rect->y;
        $x2 = $x1 + $rect->width;
        $y2 = $y1 + $rect->height;
        [$tl, $tr, $br, $bl] = $rect->radii;
        $k = 1 - self::ARC;
        $curve = fn (float $ax, float $ay, float $bx, float $by, float $cx, float $cy): string => $this->point($ax, $ay).' '
            .$this->point($bx, $by).' '.$this->point($cx, $cy)." c\n";

        $path = $this->point($x1 + $tl[0], $y1)." m\n".$this->point($x2 - $tr[0], $y1)." l\n";
        if ($tr[0] > 0) {
            $path .= $curve($x2 - $k * $tr[0], $y1, $x2, $y1 + $k * $tr[1], $x2, $y1 + $tr[1]);
        }
        $path .= $this->point($x2, $y2 - $br[1])." l\n";
        if ($br[0] > 0) {
            $path .= $curve($x2, $y2 - $k * $br[1], $x2 - $k * $br[0], $y2, $x2 - $br[0], $y2);
        }
        $path .= $this->point($x1 + $bl[0], $y2)." l\n";
        if ($bl[0] > 0) {
            $path .= $curve($x1 + $k * $bl[0], $y2, $x1, $y2 - $k * $bl[1], $x1, $y2 - $bl[1]);
        }
        $path .= $this->point($x1, $y1 + $tl[1])." l\n";
        if ($tl[0] > 0) {
            $path .= $curve($x1, $y1 + $k * $tl[1], $x1 + $k * $tl[0], $y1, $x1 + $tl[0], $y1);
        }

        return $path."h\n";
    }

    private function point(float $x, float $y): string
    {
        return self::number($x * self::PT_PER_PX).' '.self::number($this->pageHeight - $y * self::PT_PER_PX);
    }

    private static function rgb(Color $color): string
    {
        return self::number($color->red).' '.self::number($color->green).' '.self::number($color->blue);
    }

    private static function number(float $value): string
    {
        $text = rtrim(rtrim(sprintf('%.4F', $value), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }
}
