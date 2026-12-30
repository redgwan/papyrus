<?php

declare(strict_types=1);

namespace Papyrus\Pdf;

use Papyrus\Budget;
use Papyrus\Paint\BeginGroup;
use Papyrus\Paint\BeginPathClip;
use Papyrus\Paint\BeginTransform;
use Papyrus\Paint\Command;
use Papyrus\Paint\DrawPath;
use Papyrus\Paint\EndClip;
use Papyrus\Paint\EndGroup;
use Papyrus\Paint\EndTransform;
use Papyrus\Paint\GradientFill;
use Papyrus\Paint\Matrix;
use Papyrus\Paint\PathGradient;
use Papyrus\Pdf\Engine\Page as PdfPage;
use Papyrus\Pdf\Engine\PdfExtGState;
use Papyrus\Pdf\Engine\PdfPattern;
use Papyrus\Pdf\Engine\PdfShading;
use Papyrus\Style\Color;
use Papyrus\Svg\PathData;

/**
 * Writes the commands of one drawing to the canvas of its form. Text and images it leaves to
 * the backend, which writes them in points with y upwards: BeginTransform, which drawings put
 * around them, turns that back into drawing units.
 *
 * @internal
 */
final class DrawingDrawer
{
    private const float PT_PER_PX = 0.75;

    /** Gradient coordinates have no bounds worth computing: the mask covers any that are written. */
    private const array MASK_BOX = [-2 * PathData::LIMIT, -2 * PathData::LIMIT, 2 * PathData::LIMIT, 2 * PathData::LIMIT];

    /** @var list<array<string, mixed>> */
    private array $scopes = [];

    /** @var list<BeginGroup> */
    private array $groups = [];

    /** Bytes of the outlines written so far */
    private int $written = 0;

    /** @param \WeakMap<GradientFill, array{PdfShading, PdfExtGState|null}|null> $gradients */
    public function __construct(private readonly PdfPage $pdf, private readonly \WeakMap $gradients)
    {
    }

    /** False for text and images. */
    public function draw(Command $command): bool
    {
        switch (true) {
            case $command instanceof DrawPath:
                $this->path($command);

                return true;

            case $command instanceof BeginTransform:
                $this->open();
                $m = $command->matrix->times(new Matrix(1 / self::PT_PER_PX, 0.0, 0.0, -1 / self::PT_PER_PX));
                $this->pdf->rawContentStream()->raw(self::matrix($m));

                return true;

            case $command instanceof BeginPathClip:
                $this->room($command->path);
                $this->open();
                $this->pdf->rawContentStream()->raw($command->path.($command->evenOdd ? "W* n\n" : "W n\n"));

                return true;

            case $command instanceof EndTransform:
            case $command instanceof EndClip:
                $this->pdf->rawContentStream()->closeScope(array_pop($this->scopes) ?? throw new \LogicException('No scope is open.'));

                return true;

            case $command instanceof BeginGroup:
                $this->pdf->beginGroup();
                $this->groups[] = $command;

                return true;

            case $command instanceof EndGroup:
                $opacity = (array_pop($this->groups) ?? throw new \LogicException('No group is open.'))->opacity;
                $this->pdf->endGroup(new PdfExtGState(fillOpacity: $opacity, strokeOpacity: $opacity));

                return true;
        }

        return false;
    }

    /** The stream grows by copying itself, which one check between two paths would not see. */
    private function room(string $path): void
    {
        $this->written += strlen($path);
        Budget::need($this->written + 3 * strlen($path));
    }

    private function open(): void
    {
        $this->scopes[] = $this->pdf->rawContentStream()->openScope();
    }

    private function path(DrawPath $command): void
    {
        $this->room($command->path);
        $stream = $this->pdf->rawContentStream();
        $fill = $command->fill;
        $stroke = $command->stroke;
        $line = '';
        $alpha = 1.0;
        if ($stroke !== null) {
            $line = PathData::number($command->width).' w '.$command->cap.' J '.$command->join.' j '
                .PathData::number($command->miterLimit).' M ['
                .implode(' ', array_map(PathData::number(...), $command->dash)).'] '
                .PathData::number($command->dash === [] ? 0.0 : $command->dashOffset)." d\n";
            if ($stroke instanceof Color) {
                $line .= self::rgb($stroke)." RG\n";
                $alpha = $stroke->alpha;
            } else {
                [$line, $alpha] = $this->pattern($stroke, $command->matrix, $line);
            }
        }
        $solid = $fill instanceof Color ? $fill : null;
        $state = null;
        $fillAlpha = $solid->alpha ?? 1.0;
        if ($fillAlpha < 1 || $alpha < 1) {
            $state = $this->pdf->registerExtGState(new PdfExtGState(fillOpacity: $fillAlpha, strokeOpacity: $alpha));
        }
        $out = "q\n".self::matrix($command->matrix);
        if ($fill instanceof PathGradient) {
            $out .= $this->shade($fill, $command->path, $command->evenOdd);
        }
        if ($solid !== null || $stroke !== null) {
            $operator = match (true) {
                $solid === null => 'S',
                $stroke === null => $command->evenOdd ? 'f*' : 'f',
                default => $command->evenOdd ? 'B*' : 'B',
            };
            // Where the stroke lets the fill through, one operator for both is a knockout group
            // to some viewers.
            if ($solid !== null && $stroke !== null && $alpha < 1) {
                $operator = ($command->evenOdd ? 'f*' : 'f')."\n".$command->path.'S';
                $this->written += strlen($command->path);
            }
            $out .= ($state === null ? '' : "/$state gs\n")
                .($solid === null ? '' : self::rgb($solid)." rg\n")
                .$line.$command->path.$operator."\n";
        }
        $stream->raw($out."Q\n");
    }

    /** @return array{PdfShading, PdfExtGState|null}|null */
    private function prepared(GradientFill $gradient): ?array
    {
        if (! $this->gradients->offsetExists($gradient)) {
            $this->gradients[$gradient] = EffectDrawer::prepare($gradient, self::MASK_BOX);
        }

        return $this->gradients[$gradient];
    }

    private function shade(PathGradient $paint, string $path, bool $evenOdd): string
    {
        $prepared = $this->prepared($paint->gradient);
        if ($prepared === null) {
            return '';
        }
        [$shading, $alpha] = $prepared;
        $name = $this->pdf->registerShading($shading);
        $state = $alpha === null ? null : $this->pdf->registerExtGState($alpha);

        return "q\n".$path.($evenOdd ? "W* n\n" : "W n\n").self::matrix($paint->matrix)
            .($state === null ? '' : "/$state gs\n")."/$name sh\nQ\n";
    }

    /**
     * A stroke can take a gradient only as a pattern, whose alpha cannot vary.
     *
     * @return array{string, float} What to write before the path, and the alpha
     */
    private function pattern(PathGradient $paint, Matrix $matrix, string $line): array
    {
        $segments = $paint->gradient->segments;
        $alphas = [];
        foreach ($segments as [, , $before, $after]) {
            $alphas[] = $before->alpha;
            $alphas[] = $after->alpha;
        }
        $alpha = array_sum($alphas) / count($alphas);
        $prepared = $this->prepared($paint->gradient);
        if ($prepared === null) {
            return [$line."0 0 0 RG\n", 0.0];
        }
        // A pattern lies in the space of the form, not in that of the path.
        $m = $matrix->times($paint->matrix);
        $name = $this->pdf->registerShadingPattern(new PdfPattern($prepared[0], [$m->a, $m->b, $m->c, $m->d, $m->e, $m->f]));

        return [$line."/Pattern CS /$name SCN\n", $alpha];
    }

    private static function matrix(Matrix $m): string
    {
        if ($m->a === 1.0 && $m->b === 0.0 && $m->c === 0.0 && $m->d === 1.0 && $m->e === 0.0 && $m->f === 0.0) {
            return '';
        }

        return implode(' ', array_map(static fn (float $v): string => PathData::number($v, 8), [$m->a, $m->b, $m->c, $m->d, $m->e, $m->f]))." cm\n";
    }

    private static function rgb(Color $color): string
    {
        return PathData::number($color->red, 4).' '.PathData::number($color->green, 4).' '.PathData::number($color->blue, 4);
    }
}
