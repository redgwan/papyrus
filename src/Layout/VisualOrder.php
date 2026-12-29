<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Text\Bidi\Bidi;

/**
 * Puts the items of one line in visual order (rule L2) and finds what each inline box covers
 * then. A box may come apart into several areas. Its starting edge goes on the outermost side of
 * its first line, its ending edge on that of its last: left and right, or right and left in a
 * right-to-left box.
 *
 * Positions are kept as a natural x and the number of spaces before it, for justification.
 *
 * @phpstan-type Item array{box: Box, x: float, width: float, shift: float, text: string, font: ?\Papyrus\Text\Font, height: float, spaces: int, own: int, level: int, node: ?InlineNode, before: float, advance: float}
 * @phpstan-type Area array{node: InlineNode, x: float, spaces: int, end: float, endSpaces: int, isFirst: bool, isLast: bool, left: bool, right: bool}
 */
final class VisualOrder
{
    /**
     * @param  list<Item>  $items  In logical order
     * @return array{list<Item>, list<Area>, float, int} Items and areas with their positions, outer boxes first, and the line's width and spaces
     */
    public static function arrange(array $items): array
    {
        $order = Bidi::order(array_column($items, 'level'));
        $ordered = [];
        foreach ($order as $i) {
            $ordered[] = $items[$i];
        }
        // The last item of each box; walking back, what is set already need not be set again.
        for ($i = count($ordered) - 1; $i >= 0; $i--) {
            for ($node = $ordered[$i]['node']; $node !== null && $node->last < 0; $node = $node->parent) {
                $node->last = $i;
            }
        }

        $x = 0.0;
        $spaces = 0;
        $areas = [];
        /** @var array<int, int> $current The open area of each open box, by depth */
        $current = [];
        /** @var \SplObjectStorage<InlineNode, true> $seen */
        $seen = new \SplObjectStorage;
        $deepest = null;
        $close = static function (InlineNode $node, int $at) use (&$areas, &$current, &$x, &$spaces): void {
            $area = &$areas[$current[$node->depth]];
            $rtl = $node->box->style->direction === 'rtl';
            $isLast = $node->last === $at;
            $atEnd = $isLast && ($rtl ? $node->starts : $node->ends);
            [$width, $margin] = $rtl ? $node->start : $node->end;
            $area['end'] = $x + ($atEnd ? $width - $margin : 0.0);
            $area['endSpaces'] = $spaces;
            $area['right'] = $atEnd;
            $area['isLast'] = $node->ends && $isLast;
            $x += $atEnd ? $width : 0.0;
        };

        foreach ($ordered as $i => &$item) {
            Budget::check();
            // Leave the boxes that do not hold this item, and enter those that do.
            $opening = [];
            $node = $item['node'];
            while ($deepest !== $node) {
                Budget::check();
                if ($node === null || ($deepest !== null && $deepest->depth >= $node->depth)) {
                    assert($deepest !== null);
                    $close($deepest, $i - 1);
                    $deepest = $deepest->parent;
                } else {
                    $opening[] = $node;
                    $node = $node->parent;
                }
            }
            foreach (array_reverse($opening) as $node) {
                $rtl = $node->box->style->direction === 'rtl';
                $isFirst = ! $seen->offsetExists($node);
                $seen[$node] = true;
                $atStart = $isFirst && ($rtl ? $node->ends : $node->starts);
                [$width, $margin] = $rtl ? $node->end : $node->start;
                $current[$node->depth] = count($areas);
                $areas[] = [
                    'node' => $node, 'x' => $x + ($atStart ? $margin : 0.0), 'spaces' => $spaces, 'end' => 0.0, 'endSpaces' => 0,
                    'isFirst' => $node->starts && $isFirst, 'isLast' => false, 'left' => $atStart, 'right' => false,
                ];
                $x += $atStart ? $width : 0.0;
                $deepest = $node;
            }
            // The space that justification adds to a right-to-left run is on its left, where its spaces are.
            $item['x'] = $x + $item['before'];
            $item['spaces'] = $spaces + ($item['level'] % 2 === 1 ? $item['own'] : 0);
            $x += $item['advance'];
            $spaces += $item['own'];
        }
        unset($item);
        for (; $deepest !== null; $deepest = $deepest->parent) {
            $close($deepest, count($ordered) - 1);
        }
        // Outer boxes are painted first.
        usort($areas, static fn (array $a, array $b): int => $a['node']->depth <=> $b['node']->depth);

        return [$ordered, $areas, $x, $spaces];
    }
}
