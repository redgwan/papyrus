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
    private int $depth = 0;

    private int $groups = 0;

    public function __construct(
        private readonly Warnings $warnings = new Warnings,
        private readonly Limits $limits = new Limits,
    ) {
    }

    /** Whether a box with this style is painted apart from what surrounds it. */
    public function isLayer(ComputedStyle $style): bool
    {
        if ($style->opacity >= 1) {
            return false;
        }
        // Collapsed borders are drawn over all cells together.
        if ($style->borderCollapse && $style->display === 'table-cell') {
            $this->warnings->add('"opacity" on cells of tables with collapsed borders is not supported');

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
        if ($this->depth >= $this->limits->maxGroupDepth || $this->groups >= $this->limits->maxGroups) {
            $this->warnings->add('Too many groups for "opacity" (Limits::$maxGroupDepth, $maxGroups); some boxes are drawn without it');

            return [];
        }
        $this->depth++;
        $this->groups++;
        $page->add(new BeginGroup($style->opacity));

        return [new EndGroup];
    }

    /** @param list<Command> $commands From open() */
    public function close(Page $page, array $commands): void
    {
        foreach ($commands as $command) {
            $this->depth -= $command instanceof EndGroup ? 1 : 0;
            $page->add($command);
        }
    }

    /** Inline boxes are cut into pieces between the lines and texts, so they cannot be grouped. */
    public function checkInline(ComputedStyle $style): void
    {
        if ($style->opacity < 1) {
            $this->warnings->add('"opacity" on inline elements is not supported; use it on a block or an image');
        }
    }
}
