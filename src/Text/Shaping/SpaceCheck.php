<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

use Papyrus\Text\FontBudget;

/**
 * Finds out whether any lookup of a plan looks at a space, or past one. If none does, words can
 * be shaped one by one and remembered. When in doubt the answer is that one does.
 *
 * @internal
 */
final class SpaceCheck
{
    private const MAX_STEPS = 50_000;

    private int $steps;

    private int $space = 0;

    private function __construct(
        private readonly FontData $font,
        private readonly GlyphSets $sets,
        private readonly GlyphClasses $classes,
        int $steps,
    ) {
        $this->steps = $steps;
    }

    public static function wordsAreIndependent(ShapePlan $plan, FontData $font, GlyphSets $sets, GlyphClasses $classes, FontBudget $budget): bool
    {
        $allowed = max(0, min(self::MAX_STEPS, $budget->checks));
        $check = new self($font, $sets, $classes, $allowed);
        $independent = $check->plan($plan);
        $budget->checks -= $allowed - max(0, $check->steps);

        return $independent;
    }

    private function plan(ShapePlan $plan): bool
    {
        $this->space = $this->font->glyph(0x20);
        if ($this->space === 0 || $this->steps === 0) {
            return false;
        }
        foreach (array_merge(...$plan->substitutions) as $planned) {
            // Lookups that stay within a syllable never reach a space.
            if ($this->spend(1) || (!$planned->perSyllable && $this->involved($planned->lookup, false))) {
                return false;
            }
        }

        return !array_any($plan->positioning, fn (PlannedLookup $planned): bool => $this->spend(1) || $this->involved($planned->lookup, true));
    }

    private function involved(Lookup $lookup, bool $positions): bool
    {
        $type = $lookup->type;
        $context = $positions ? 7 : 5;
        $reaches = match (true) {
            $type === $context, $type === $context + 1 => true,
            $positions => $type === 2 || $type === 3,
            default => $type === 4 || $type === 8,
        };
        if ($reaches && ($lookup->flags & $this->classes->properties($this->space) & 0x0E) !== 0) {
            return true;
        }
        foreach ($lookup->subtables as $offset) {
            $involved = $this->spend(1) || match (true) {
                $type === $context => $this->inContext($offset),
                $type === $context + 1 => $this->inChainedContext($offset),
                $positions && $type === 2 => $this->inPairs($offset),
                $positions && $type >= 4 => $this->covers($offset, $offset + 2) || $this->covers($offset, $offset + 4),
                !$positions && $type === 4 => $this->inLigatures($offset),
                !$positions && $type === 8 => $this->covers($offset, $offset + 2)
                    || $this->anyCovers($offset, $offset + 4)
                    || $this->anyCovers($offset, $offset + 6 + $this->font->u16($offset + 4) * 2),
                default => $this->covers($offset, $offset + 2),
            };
            if ($involved) {
                return true;
            }
        }

        return false;
    }

    /** @phpstan-impure */
    private function spend(int $steps): bool
    {
        return ($this->steps -= $steps) < 0;
    }

    private function covers(int $offset, int $at): bool
    {
        return $this->sets->coverage($this->font->follow($offset, $at), $this->space) >= 0;
    }

    /** Whether a counted list of coverage tables has one with the space. */
    private function anyCovers(int $offset, int $list, ?int $count = null): bool
    {
        $count ??= $this->font->u16($list);
        for ($i = 0; $i < $count; $i++) {
            if ($this->spend(1) || $this->covers($offset, $list + 2 + $i * 2)) {
                return true;
            }
        }

        return false;
    }

    private function listed(int $at, int $count, int $value): bool
    {
        for ($i = 0; $i < $count; $i++) {
            if ($this->spend(1) || $this->font->u16($at + $i * 2) === $value) {
                return true;
            }
        }

        return false;
    }

    private function inLigatures(int $offset): bool
    {
        if ($this->covers($offset, $offset + 2)) {
            return true;
        }
        foreach ($this->items($offset, $offset + 4) as $ligature) {
            if ($this->listed($ligature + 4, $this->font->u16($ligature + 2) - 1, $this->space)) {
                return true;
            }
        }

        return $this->steps < 0;
    }

    private function inPairs(int $offset): bool
    {
        $font = $this->font;
        $format = $font->u16($offset);
        $size = 2 * substr_count(decbin($font->u16($offset + 4) & 0xFF).decbin($font->u16($offset + 6) & 0xFF), '1');
        if ($format === 1) {
            if ($this->covers($offset, $offset + 2)) {
                return true;
            }
            for ($i = 0, $sets = $font->u16($offset + 8); $i < $sets; $i++) {
                // An empty set takes time too.
                if ($this->spend(1)) {
                    return true;
                }
                $set = $font->follow($offset, $offset + 10 + $i * 2);
                for ($j = 0, $pairs = $font->u16($set); $j < $pairs; $j++) {
                    $second = $font->u16($set + 2 + $j * ($size + 2));
                    if ($this->spend(1) || $second === $this->space) {
                        return true;
                    }
                    if ($second > $this->space) {
                        break;
                    }
                }
            }

            return false;
        }
        [$rows, $columns] = [$font->u16($offset + 12), $font->u16($offset + 14)];
        $row = $this->sets->classOf($font->follow($offset, $offset + 8), $this->space);
        $column = $this->sets->classOf($font->follow($offset, $offset + 10), $this->space);
        $covered = $this->covers($offset, $offset + 2);
        if ($format !== 2 || $this->spend($rows + $columns)) {
            return $format === 2;
        }
        for ($i = 0; $i < $rows && $column < $columns; $i++) {
            if ($this->hasValue($offset + 16 + ($i * $columns + $column) * $size, $size)) {
                return true;
            }
        }
        for ($i = 0; $i < $columns && $covered && $row < $rows; $i++) {
            if ($this->hasValue($offset + 16 + ($row * $columns + $i) * $size, $size)) {
                return true;
            }
        }

        return false;
    }

    private function hasValue(int $at, int $size): bool
    {
        for ($i = 0; $i < $size; $i += 2) {
            if ($this->font->u16($at + $i) !== 0) {
                return true;
            }
        }

        return false;
    }

    private function inContext(int $offset): bool
    {
        $font = $this->font;
        $format = $font->u16($offset);
        if ($format === 3) {
            return $this->anyCovers($offset, $offset + 4, $font->u16($offset + 2));
        }
        if ($this->covers($offset, $offset + 2)) {
            return true;
        }
        $value = $format === 2 ? $this->sets->classOf($font->follow($offset, $offset + 4), $this->space) : $this->space;
        foreach ($this->items($offset, $offset + ($format === 2 ? 6 : 4)) as $rule) {
            if ($this->listed($rule + 4, $font->u16($rule) - 1, $value)) {
                return true;
            }
        }

        return $this->steps < 0;
    }

    private function inChainedContext(int $offset): bool
    {
        $font = $this->font;
        $format = $font->u16($offset);
        if ($format === 3) {
            $list = $offset + 2;
            for ($i = 0; $i < 3; $i++) {
                if ($this->anyCovers($offset, $list)) {
                    return true;
                }
                $list += 2 + $font->u16($list) * 2;
            }

            return false;
        }
        if ($this->covers($offset, $offset + 2)) {
            return true;
        }
        $values = [$this->space, $this->space, $this->space];
        if ($format === 2) {
            foreach ([4, 6, 8] as $i => $at) {
                $values[$i] = $this->sets->classOf($font->follow($offset, $offset + $at), $this->space);
            }
        }
        foreach ($this->items($offset, $offset + ($format === 2 ? 10 : 4)) as $rule) {
            foreach ($values as $i => $value) {
                $count = $font->u16($rule) - ($i === 1 ? 1 : 0);
                if ($this->listed($rule + 2, $count, $value)) {
                    return true;
                }
                $rule += 2 + $count * 2;
            }
        }

        return $this->steps < 0;
    }

    /** @return \Generator<int> Offsets of everything in a counted list of sets, until the steps run out */
    private function items(int $offset, int $sets): \Generator
    {
        for ($i = 0, $count = $this->font->u16($sets); $i < $count; $i++) {
            $set = $this->font->follow($offset, $sets + 2 + $i * 2);
            for ($j = 0, $items = $set === 0 ? 0 : $this->font->u16($set); $j < $items; $j++) {
                if ($this->spend(1)) {
                    return;
                }
                $item = $this->font->follow($set, $set + 2 + $j * 2);
                if ($item !== 0) {
                    yield $item;
                }
            }
            if ($this->spend(1)) {
                return;
            }
        }
    }
}
