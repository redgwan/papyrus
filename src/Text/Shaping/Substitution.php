<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

/**
 * Applies GSUB lookups. Follows HarfBuzz's OT/Layout/GSUB.
 *
 * @internal
 */
final class Substitution extends LookupApplier
{
    /** Rules that may be looked at to find out which forms the font has */
    private const MAX_PROBES = 500_000;

    private int $probes = 0;

    protected function applySubtable(int $type, int $offset, int $covered): bool
    {
        return match ($type) {
            1 => $this->single($offset, $covered),
            2 => $this->multiple($offset, $covered),
            3 => $this->alternate($offset, $covered),
            4 => $this->ligature($offset, $covered),
            5 => $this->applyContext($offset, $covered),
            6 => $this->applyChainedContext($offset, $covered),
            8 => $this->reverse($offset, $covered),
            default => false,
        };
    }

    /**
     * Whether one of the lookups would replace exactly these glyphs.
     *
     * @param list<PlannedLookup> $lookups
     * @param list<int>           $glyphs  Two or more
     * @param bool                $alone   Whether rules that need other glyphs around do not count
     */
    public function wouldLigate(array $lookups, array $glyphs, bool $alone): bool
    {
        foreach ($lookups as $planned) {
            $lookup = $planned->lookup;
            // Looking for subtables that start here takes time even when there is none.
            $this->probes += 1 + (count($lookup->subtables) >> 4);
            if ($this->probes > self::MAX_PROBES) {
                return false;
            }
            foreach ($this->table->starts($lookup, $glyphs[0]) as [$offset, $covered]) {
                if (++$this->probes > self::MAX_PROBES) {
                    return false;
                }
                if ($this->matches($lookup->type, $offset, $covered, $glyphs, $alone)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @param list<int> $glyphs */
    private function matches(int $type, int $offset, int $covered, array $glyphs, bool $alone): bool
    {
        $font = $this->font;
        $format = $font->u16($offset);
        $count = count($glyphs);
        $equals = static fn (int $at, array $values): bool => array_all(
            array_slice($values, 1),
            static fn (int $value, int $i): bool => $font->u16($at + $i * 2) === $value,
        );
        if ($type === 4) {
            foreach ($this->list($offset, $offset + 4, $covered) as $ligature) {
                if ($font->u16($ligature + 2) === $count && $equals($ligature + 4, $glyphs)) {
                    return true;
                }
            }

            return false;
        }
        if ($type !== 5 && $type !== 6) {
            return false;
        }
        $chained = $type === 6;
        if ($format === 3) {
            // A counted list of coverage tables, which a count of lookups precedes if not chained.
            $input = $chained ? $offset + 4 + $font->u16($offset + 2) * 2 : $offset + 2;
            $tables = $input + ($chained ? 2 : 4);

            return $font->u16($input) === $count
                && array_all($glyphs, fn (int $glyph, int $i): bool => $this->sets->coverage($font->follow($offset, $tables + $i * 2), $glyph) >= 0)
                && !($chained && $alone && ($font->u16($offset + 2) !== 0 || $font->u16($tables + $count * 2) !== 0));
        }
        if ($format !== 1 && $format !== 2) {
            return false;
        }
        $classes = $format === 2 ? $font->follow($offset, $offset + ($chained ? 6 : 4)) : 0;
        $values = $format === 2 ? array_map(fn (int $glyph): int => $this->sets->classOf($classes, $glyph), $glyphs) : $glyphs;
        $sets = $offset + ($format === 1 ? 4 : ($chained ? 10 : 6));
        foreach ($this->list($offset, $sets, $format === 2 ? $values[0] : $covered) as $rule) {
            $input = $chained ? $rule + 2 + $font->u16($rule) * 2 : $rule;
            if (
                $font->u16($input) === $count
                && $equals($input + ($chained ? 2 : 4), $values)
                && !($chained && $alone && ($font->u16($rule) !== 0 || $font->u16($input + 2 * $count) !== 0))
            ) {
                return true;
            }
        }

        return false;
    }

    /** @return \Generator<int> Offsets of what one of the sets counted at $sets lists */
    private function list(int $offset, int $sets, int $set): \Generator
    {
        $start = $set < $this->font->u16($sets) ? $this->font->follow($offset, $sets + 2 + $set * 2) : 0;
        $count = $start === 0 ? 0 : min($this->font->u16($start), 2000);
        for ($i = 0; $i < $count && ++$this->probes <= self::MAX_PROBES; $i++) {
            $item = $this->font->follow($start, $start + 2 + $i * 2);
            if ($item !== 0) {
                yield $item;
            }
        }
    }

    private function single(int $offset, int $covered): bool
    {
        $format = $this->font->u16($offset);
        $glyph = $this->buffer->glyphs[$this->index];
        if ($format === 1) {
            $gid = ($glyph->gid + $this->font->u16($offset + 4)) & 0xFFFF;
        } elseif ($format === 2 && $covered < $this->font->u16($offset + 4)) {
            $gid = $this->font->u16($offset + 6 + $covered * 2);
        } else {
            return false;
        }
        $this->replace($glyph, $gid);
        $this->index++;

        return true;
    }

    private function multiple(int $offset, int $covered): bool
    {
        if ($this->font->u16($offset) !== 1 || $covered >= $this->font->u16($offset + 4)) {
            return false;
        }
        $sequence = $this->font->follow($offset, $offset + 6 + $covered * 2);
        $count = $sequence === 0 ? 0 : $this->font->u16($sequence);
        $glyph = $this->buffer->glyphs[$this->index];
        if ($count === 0) {
            $this->buffer->delete($this->index);

            return true;
        }
        if ($count === 1) {
            $this->replace($glyph, $this->font->u16($sequence + 2));
            $this->index++;

            return true;
        }
        if (count($this->buffer->glyphs) + $count > $this->buffer->maxLength) {
            $this->buffer->steps = 0;

            return false;
        }
        $this->buffer->steps -= $count;
        $fallback = ($glyph->properties & Glyph::LIGATURE) !== 0 ? Glyph::BASE : 0;
        $parts = [];
        for ($i = 0; $i < $count; $i++) {
            $part = clone $glyph;
            if ($part->ligature === 0) {
                $part->attachToComponent(0, $i);
            }
            $this->replace($part, $this->font->u16($sequence + 2 + $i * 2), $fallback);
            $part->multiplied = true;
            $parts[] = $part;
        }
        array_splice($this->buffer->glyphs, $this->index, 1, $parts);
        $this->index += $count;

        return true;
    }

    private function alternate(int $offset, int $covered): bool
    {
        $set = $covered < $this->font->u16($offset + 4) ? $this->font->follow($offset, $offset + 6 + $covered * 2) : 0;
        if ($this->font->u16($offset) !== 1 || $set === 0 || $this->font->u16($set) === 0) {
            return false;
        }
        $this->replace($this->buffer->glyphs[$this->index], $this->font->u16($set + 2));
        $this->index++;

        return true;
    }

    private function ligature(int $offset, int $covered): bool
    {
        $font = $this->font;
        $set = $covered < $font->u16($offset + 4) ? $font->follow($offset, $offset + 6 + $covered * 2) : 0;
        if ($font->u16($offset) !== 1 || $set === 0) {
            return false;
        }
        $count = $font->u16($set);
        for ($i = 0; $i < $count && $this->buffer->steps > 0; $i++) {
            $this->buffer->steps--;
            $ligature = $font->follow($set, $set + 2 + $i * 2);
            if ($ligature === 0) {
                continue;
            }
            $length = $font->u16($ligature + 2);
            if ($length === 1) {
                $this->replace($this->buffer->glyphs[$this->index], $font->u16($ligature));
                $this->index++;

                return true;
            }
            $positions = $this->matchInput($length, $ligature + 4, self::BY_GLYPH, 0);
            if ($positions !== null) {
                $this->ligate($positions, $font->u16($ligature));

                return true;
            }
        }

        return false;
    }

    /** @param non-empty-list<int> $positions The glyphs to replace by one, which need not be adjacent */
    private function ligate(array $positions, int $gid): void
    {
        $buffer = $this->buffer;
        $last = $positions[count($positions) - 1];
        $buffer->mergeClusters($this->index, $last + 1);
        $first = $buffer->glyphs[$this->index];
        $kind = $first->properties & (Glyph::BASE | Glyph::MARK);
        $total = $first->componentCount();
        foreach (array_slice($positions, 1) as $position) {
            $part = $buffer->glyphs[$position];
            if (($part->properties & Glyph::MARK) === 0) {
                $kind = 0;
            }
            $total += $this->componentsAdded($part);
        }
        // A base that takes in its marks stays a base, and marks that join stay a mark.
        $isLigature = $kind === 0;
        $name = $isLigature ? ++$buffer->ligatures : 0;
        $oldName = $first->ligature;
        $components = $first->componentCount();
        $done = $components;
        if ($isLigature) {
            $first->ligature = $name;
            $first->component = $total & 0x0F;
            $first->isLigature = true;
        }
        $this->replace($first, $gid, $isLigature ? Glyph::LIGATURE : 0);
        $first->ligated = true;
        $first->multiplied = false;

        $kept = [$first];
        foreach (array_slice($positions, 1) as $i => $position) {
            for ($between = $positions[$i] + 1; $between < $position; $between++) {
                $mark = $buffer->glyphs[$between];
                if ($isLigature) {
                    $mark->attachToComponent($name, $done - $components + min($mark->componentOfLigature() ?: $components, $components));
                }
                $kept[] = $mark;
            }
            $part = $buffer->glyphs[$position];
            $oldName = $part->ligature;
            $components = $this->componentsAdded($part);
            $done += $components;
        }
        array_splice($buffer->glyphs, $this->index, $last + 1 - $this->index, $kept);
        $this->index += count($kept);

        if ($kind !== Glyph::MARK && $oldName !== 0) {
            // Marks after a ligature that became part of this one move along.
            for ($i = $this->index; isset($buffer->glyphs[$i]) && $buffer->glyphs[$i]->ligature === $oldName; $i++) {
                $buffer->steps--;
                $component = $buffer->glyphs[$i]->componentOfLigature();
                if ($component === 0) {
                    break;
                }
                $buffer->glyphs[$i]->attachToComponent($name, $done - $components + min($component, $components));
            }
        }
    }

    /** Glyphs that replaced a single one count as that one. */
    private function componentsAdded(Glyph $glyph): int
    {
        return $glyph->multiplied && $glyph->componentOfLigature() !== 0 ? 0 : $glyph->componentCount();
    }

    private function reverse(int $offset, int $covered): bool
    {
        if ($this->nesting > 0 || $this->font->u16($offset) !== 1) {
            return false;
        }
        $font = $this->font;
        $before = $offset + 4;
        $after = $before + 2 + $font->u16($before) * 2;
        $substitutes = $after + 2 + $font->u16($after) * 2;
        if (
            $covered >= $font->u16($substitutes)
            || !$this->surroundedBy($this->index, -1, $font->u16($before), $before + 2, self::BY_COVERAGE, $offset)
            || !$this->surroundedBy($this->index, 1, $font->u16($after), $after + 2, self::BY_COVERAGE, $offset)
        ) {
            return false;
        }
        $this->replace($this->buffer->glyphs[$this->index], $font->u16($substitutes + 2 + $covered * 2));

        return true;
    }

    /** @param int $fallback Glyph properties for a font without glyph classes */
    private function replace(Glyph $glyph, int $gid, int $fallback = 0): void
    {
        $glyph->gid = $gid;
        $glyph->substituted = true;
        if ($this->classes->known()) {
            $glyph->properties = $this->classes->properties($gid);
        } elseif ($fallback !== 0) {
            $glyph->properties = $fallback;
        }
    }
}
