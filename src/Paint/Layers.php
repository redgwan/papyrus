<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Style\ComputedStyle;

/**
 * Boxes that are composited as one with all they contain. One instance serves one
 * document, as it counts the groups against Limits.
 */
final class Layers
{
    /**
     * PDF/A allows 28 graphics states saved inside one another. A group takes two, its own
     * and the form's, and a transform one. The rest is for what is drawn innermost.
     */
    private const int MAX_SCOPES = 20;

    private const string TOO_DEEP = 'Effects are nested too deep for PDF/A (transforms count once, "opacity" and "mix-blend-mode" twice, at most 20 together); some boxes are drawn without theirs';

    private int $depth = 0;

    private int $groups = 0;

    /** @var list<Matrix> Of the transforms in force, each with those around it applied */
    private array $matrices = [];

    public function __construct(
        private readonly Warnings $warnings = new Warnings,
        private readonly Limits $limits = new Limits,
    ) {
    }

    /** Whether a box with this style is painted apart from what surrounds it. */
    public function isLayer(ComputedStyle $style): bool
    {
        if (! self::groups($style) && $style->transform === []) {
            return false;
        }
        // Collapsed borders are drawn over all cells together.
        if ($style->borderCollapse && $style->display === 'table-cell') {
            $this->warnings->add('"opacity", "transform" and "mix-blend-mode" on cells of tables with collapsed borders are not supported');

            return false;
        }

        return true;
    }

    /**
     * Opens the effects of a box whose border box is given. What the box holds is painted
     * next, and then the returned commands close them.
     *
     * @return list<Command>|null null when the box is not to be painted at all
     */
    public function open(Page $page, ComputedStyle $style, float $x, float $y, float $width, float $height): ?array
    {
        if (! $this->isLayer($style)) {
            return [];
        }
        $transform = new Matrix;
        $total = null;
        if ($style->transform !== []) {
            $transform = Matrix::of($style->transform, $style->transformOrigin, $x, $y, $width, $height);
            $outer = $this->matrices === [] ? new Matrix : $this->matrices[count($this->matrices) - 1];
            $total = $outer->times($transform);
            // Something flattened to nothing is not shown, as CSS asks.
            if (! $total->isUsable()) {
                if (! $total->isFlat()) {
                    $this->warnings->add('A box was left out: its "transform" leads too far to be drawn');
                }

                return null;
            }
        }
        $close = [];
        if (self::groups($style)) {
            if ($this->depth >= $this->limits->maxGroupDepth || $this->groups >= $this->limits->maxGroups) {
                $this->warnings->add('Too many groups for "opacity" and "mix-blend-mode" (Limits::$maxGroupDepth, $maxGroups); some boxes are drawn without them');
            } elseif ($this->scopes() + 2 > self::MAX_SCOPES) {
                $this->warnings->add(self::TOO_DEEP);
            } else {
                $this->depth++;
                $this->groups++;
                $page->add(new BeginGroup($style->opacity, $style->blendMode));
                $close[] = new EndGroup;
            }
        }
        if ($total !== null) {
            if (count($this->matrices) >= $this->limits->maxTransformDepth) {
                $this->warnings->add('Too many transforms inside one another (Limits::$maxTransformDepth); some boxes are drawn without theirs');
                $total = null;
            } elseif ($this->scopes() + 1 > self::MAX_SCOPES) {
                $this->warnings->add(self::TOO_DEEP);
                $total = null;
            }
        }
        if ($total !== null) {
            $this->matrices[] = $total;
            $page->matrix = $total;
            $page->transformed++;
            $page->add(new BeginTransform($transform));
            array_unshift($close, new EndTransform);
        }

        return $close;
    }

    /** @param list<Command> $commands From open() */
    public function close(Page $page, array $commands): void
    {
        foreach ($commands as $command) {
            if ($command instanceof EndGroup) {
                $this->depth--;
            } elseif ($command instanceof EndTransform) {
                array_pop($this->matrices);
                $page->matrix = $this->matrices === [] ? null : $this->matrices[count($this->matrices) - 1];
                $page->transformed--;
            }
            $page->add($command);
        }
    }

    /** Graphics states saved inside one another by the effects in force */
    private function scopes(): int
    {
        return 2 * $this->depth + count($this->matrices);
    }

    private static function groups(ComputedStyle $style): bool
    {
        return $style->opacity < 1 || $style->blendMode !== 'normal';
    }

    /** Inline boxes are cut into pieces between the lines and texts, so they cannot be grouped. */
    public function checkInline(ComputedStyle $style): void
    {
        foreach (['opacity' => $style->opacity < 1, 'mix-blend-mode' => $style->blendMode !== 'normal'] as $property => $set) {
            if ($set) {
                $this->warnings->add("\"$property\" on inline elements is not supported; use it on a block or an image");
            }
        }
    }
}
