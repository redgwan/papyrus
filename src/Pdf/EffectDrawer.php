<?php

declare(strict_types=1);

namespace Papyrus\Pdf;

use Papyrus\Budget;
use Papyrus\Paint\BeginClip;
use Papyrus\Paint\BeginGroup;
use Papyrus\Paint\BeginTransform;
use Papyrus\Paint\Command;
use Papyrus\Paint\EndClip;
use Papyrus\Paint\EndGroup;
use Papyrus\Paint\EndTransform;
use Papyrus\Paint\FillGradient;
use Papyrus\Paint\FillShape;
use Papyrus\Paint\GradientFill;
use Papyrus\Paint\Link;
use Papyrus\Paint\Matrix;
use Papyrus\Paint\Path;
use Papyrus\Paint\Polygon;
use Papyrus\Paint\RoundedRect;
use Papyrus\Paint\Shape;
use Papyrus\Paint\StrokeShape;
use Papyrus\Pdf\Engine\Page as PdfPage;
use Papyrus\Pdf\Engine\PdfExtGState;
use Papyrus\Pdf\Engine\PdfFunction;
use Papyrus\Pdf\Engine\PdfShading;
use Papyrus\Pdf\Engine\PdfStitchingFunction;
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

    /** @var list<array<string, mixed>> */
    private array $scopes = [];

    /** @var list<Matrix> */
    private array $matrices = [];

    /** @var list<BeginGroup> */
    private array $groups = [];

    /**
     * @param  float  $pageHeight  In points
     * @param  \WeakMap<GradientFill, array{PdfShading, PdfExtGState|null}|null>  $gradients  What was made of each gradient, for all pages
     */
    public function __construct(private readonly PdfPage $pdf, private readonly float $pageHeight, private readonly \WeakMap $gradients)
    {
    }

    /** False when the command is not one of an effect. */
    public function draw(Command $command): bool
    {
        switch (true) {
            case $command instanceof BeginTransform:
                $m = $command->matrix;
                $outer = $this->matrices === [] ? new Matrix : $this->matrices[count($this->matrices) - 1];
                $this->matrices[] = $outer->times($m);
                $this->open();
                // The same map in points, with y upwards.
                $this->pdf->rawContentStream()->raw(implode(' ', array_map(self::precise(...), [
                    $m->a, -$m->b, -$m->c, $m->d,
                    $m->c * $this->pageHeight + $m->e * self::PT_PER_PX,
                    (1 - $m->d) * $this->pageHeight - $m->f * self::PT_PER_PX,
                ]))." cm\n");

                return true;

            case $command instanceof EndTransform:
                array_pop($this->matrices);
                $this->close();

                return true;

            case $command instanceof BeginGroup:
                $this->pdf->beginGroup();
                $this->groups[] = $command;

                return true;

            case $command instanceof EndGroup:
                $group = array_pop($this->groups) ?? throw new \LogicException('No group is open.');
                $alpha = $group->opacity < 1 ? $group->opacity : null;
                // "color-dodge" is /ColorDodge in PDF, and so on.
                $blend = $group->blendMode === 'normal' ? null : str_replace('-', '', ucwords($group->blendMode, '-'));
                $this->pdf->endGroup(new PdfExtGState(fillOpacity: $alpha, strokeOpacity: $alpha, blendMode: $blend));

                return true;

            case $command instanceof FillGradient:
                $this->gradient($command);

                return true;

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

    /**
     * The shading of a gradient and the state that gives it its alpha; null when nothing of
     * it would be seen. Neither depends on where the tiles are.
     *
     * @param  array{float, float, float, float}|null  $maskBox  Instead of the tile of $width by $height
     * @return array{PdfShading, PdfExtGState|null}|null
     */
    public static function prepare(GradientFill $fill, ?array $maskBox = null, float $width = 0.0, float $height = 0.0): ?array
    {
        $shading = static function (\Closure $rgb) use ($fill): PdfShading {
            $functions = [];
            $bounds = [];
            $encode = [];
            foreach ($fill->segments as [$from, , $before, $after, $exponent]) {
                if ($functions !== []) {
                    $bounds[] = $from;
                }
                $functions[] = new PdfFunction($rgb($before), $rgb($after), $exponent);
                array_push($encode, 0.0, 1.0);
            }

            return new PdfShading(
                $fill->isRadial() ? PdfShading::TYPE_RADIAL : PdfShading::TYPE_AXIAL,
                $fill->coords,
                count($functions) === 1 ? $functions[0] : new PdfStitchingFunction($functions, $bounds, $encode),
            );
        };
        $alphas = [];
        foreach ($fill->segments as [, , $before, $after]) {
            $alphas[] = $before->alpha;
            $alphas[] = $after->alpha;
        }
        $low = min($alphas);
        $high = max($alphas);
        if ($high <= 0) {
            return null;
        }
        $mask = $low === $high ? null : $shading(static fn (Color $c): array => [$c->alpha, $c->alpha, $c->alpha]);
        $cy = $fill->coords[1];
        $stretch = $fill->isRadial() ? $fill->stretch : 1.0;
        $state = null;
        if ($mask !== null) {
            // The mask is drawn in the space of the shading: the tile, with the ellipse made round.
            $state = new PdfExtGState(mask: $mask, maskBox: $maskBox ?? [
                0.0, $cy - $cy / $stretch, $width, $cy + ($height - $cy) / $stretch,
            ]);
        } elseif ($high < 1) {
            $state = new PdfExtGState(fillOpacity: $high, strokeOpacity: $high);
        }

        return [$shading(static fn (Color $c): array => [$c->red, $c->green, $c->blue]), $state];
    }

    private function gradient(FillGradient $command): void
    {
        $fill = $command->gradient;
        if (! $this->gradients->offsetExists($fill)) {
            $this->gradients[$fill] = self::prepare($fill, width: $command->width, height: $command->height);
        }
        $prepared = $this->gradients[$fill];
        if ($prepared === null) {
            return;
        }
        [$shading, $alpha] = $prepared;
        $name = $this->pdf->registerShading($shading);
        $state = $alpha === null ? null : $this->pdf->registerExtGState($alpha);
        $cy = $fill->coords[1];
        $stretch = $fill->isRadial() ? $fill->stretch : 1.0;

        $stream = $this->pdf->rawContentStream();
        for ($row = 0; $row < $command->rows; $row++) {
            $top = $command->y + $row * $command->height;
            for ($column = 0; $column < $command->columns; $column++) {
                Budget::check();
                $left = $command->x + $column * $command->width;
                $x = max($left, $command->clipX);
                $y = max($top, $command->clipY);
                $width = min($left + $command->width, $command->clipX + $command->clipWidth) - $x;
                $height = min($top + $command->height, $command->clipY + $command->clipHeight) - $y;
                if ($width <= 0 || $height <= 0) {
                    continue;
                }
                $stream->raw('q '.$this->point($x, $y + $height).' '.self::number($width * self::PT_PER_PX).' '
                    .self::number($height * self::PT_PER_PX)." re W n\n"
                    .self::number(self::PT_PER_PX).' 0 0 '.self::number(-self::PT_PER_PX * $stretch).' '
                    .$this->point($left, $top + $cy * (1 - $stretch))." cm\n"
                    .($state === null ? '' : "/$state gs\n")."/$name sh\nQ\n");
            }
        }
    }

    /** Links are not part of the drawing, so they are moved here to where it goes. */
    public function place(Command $command): Command
    {
        if ($this->matrices === [] || ! $command instanceof Link) {
            return $command;
        }
        $matrix = $this->matrices[count($this->matrices) - 1];
        $right = $command->x + $command->width;
        $bottom = $command->y + $command->height;
        $corners = [
            $matrix->apply($command->x, $command->y), $matrix->apply($right, $command->y),
            $matrix->apply($command->x, $bottom), $matrix->apply($right, $bottom),
        ];
        $across = array_column($corners, 0);
        $down = array_column($corners, 1);

        return new Link(min($across), min($down), max($across) - min($across), max($down) - min($down), $command->target);
    }

    private static function precise(float $value): string
    {
        $text = rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');

        return $text === '-0' ? '0' : $text;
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
            } elseif ($shape instanceof Path) {
                foreach ($shape->steps as $i => $step) {
                    $points = implode(' ', array_map(fn (array $at): string => $this->point(...$at), $step));
                    $path .= $points.($i === 0 ? " m\n" : (count($step) === 3 ? " c\n" : " l\n"));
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
        $k = 1 - RoundedRect::ARC;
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
