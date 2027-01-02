<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

/**
 * Applies GPOS lookups. The glyphs are in logical order; Buffer::$rtl says which way they are drawn. Follows HarfBuzz's OT/Layout/GPOS.
 *
 * @internal
 */
final class Positioning extends LookupApplier
{
    private const MAX_ATTACHMENTS = 64;

    protected function applySubtable(int $type, int $offset, int $covered): bool
    {
        return match ($type) {
            1 => $this->single($offset, $covered),
            2 => $this->pair($offset, $covered),
            3 => $this->cursive($offset, $covered),
            4 => $this->markToBase($offset, $covered),
            5 => $this->markToLigature($offset, $covered),
            6 => $this->markToMark($offset, $covered),
            7 => $this->applyContext($offset, $covered),
            8 => $this->applyChainedContext($offset, $covered),
            default => false,
        };
    }

    /** Turns positions relative to another glyph into positions relative to the pen. */
    public function resolveAttachments(Buffer $buffer): void
    {
        foreach ($buffer->glyphs as $i => $glyph) {
            if ($glyph->attachedTo !== 0) {
                $this->resolve($buffer, $i, self::MAX_ATTACHMENTS);
            }
        }
    }

    private function resolve(Buffer $buffer, int $index, int $depth): void
    {
        $glyph = $buffer->glyphs[$index];
        $to = $index + $glyph->attachedTo;
        $glyph->attachedTo = 0;
        $parent = $buffer->glyphs[$to] ?? null;
        if ($parent === null || $depth === 0) {
            return;
        }
        if ($parent->attachedTo !== 0) {
            $this->resolve($buffer, $to, $depth - 1);
        }
        if ($glyph->attachment === Glyph::ATTACH_CURSIVE) {
            $glyph->lift = $parent->yOffset;
            $glyph->yOffset += $glyph->lift;

            return;
        }
        // A mark took the height of its parent when it was attached; only what cursive
        // attachment adds to that is still missing.
        $glyph->lift = $parent->lift;
        $glyph->yOffset += $glyph->lift;
        $glyph->xOffset += $parent->xOffset;
        $buffer->steps -= $index - $to;
        // Drawn from right to left, the mark comes before what it is on.
        [$from, $end, $sign] = $buffer->rtl ? [$to + 1, $index + 1, 1] : [$to, $index, -1];
        for ($i = $from; $i < $end && $buffer->steps > 0; $i++) {
            $glyph->xOffset += $sign * $buffer->glyphs[$i]->advance;
        }
    }

    private function single(int $offset, int $covered): bool
    {
        $format = $this->font->u16($offset);
        $values = $this->font->u16($offset + 4);
        if ($format === 1) {
            $at = $offset + 6;
        } elseif ($format === 2 && $covered < $this->font->u16($offset + 6)) {
            $at = $offset + 8 + $covered * $this->valueSize($values);
        } else {
            return false;
        }
        $this->adjust($this->buffer->glyphs[$this->index], $values, $at);
        $this->index++;

        return true;
    }

    private function pair(int $offset, int $covered): bool
    {
        $font = $this->font;
        $format = $font->u16($offset);
        $second = $this->seek($this->index, 1, false);
        if ($second < 0) {
            return false;
        }
        [$firstGlyph, $secondGlyph] = [$this->buffer->glyphs[$this->index], $this->buffer->glyphs[$second]];
        [$firstValues, $secondValues] = [$font->u16($offset + 4), $font->u16($offset + 6)];
        $firstSize = $this->valueSize($firstValues);
        $size = $firstSize + $this->valueSize($secondValues);
        if ($format === 1) {
            $set = $covered < $font->u16($offset + 8) ? $font->follow($offset, $offset + 10 + $covered * 2) : 0;
            $at = $set === 0 ? 0 : $this->findPair($set, $size + 2, $secondGlyph->gid);
            if ($at === 0) {
                return false;
            }
        } elseif ($format === 2) {
            $firstClass = $this->sets->classOf($font->follow($offset, $offset + 8), $firstGlyph->gid);
            $secondClass = $this->sets->classOf($font->follow($offset, $offset + 10), $secondGlyph->gid);
            if ($firstClass >= $font->u16($offset + 12) || $secondClass >= $font->u16($offset + 14)) {
                return false;
            }
            $at = $offset + 16 + ($firstClass * $font->u16($offset + 14) + $secondClass) * $size;
        } else {
            return false;
        }
        $this->adjust($firstGlyph, $firstValues, $at);
        $this->adjust($secondGlyph, $secondValues, $at + $firstSize);
        // The second glyph starts the next pair, unless this one has positioned it.
        $this->index = $secondValues === 0 ? $second : $second + 1;

        return true;
    }

    /** Offset of the values for the second glyph, or 0. */
    private function findPair(int $set, int $size, int $gid): int
    {
        $low = 0;
        $high = $this->font->u16($set) - 1;
        while ($low <= $high) {
            $middle = ($low + $high) >> 1;
            $record = $set + 2 + $middle * $size;
            $found = $this->font->u16($record);
            if ($found === $gid) {
                return $record + 2;
            }
            $found < $gid ? $low = $middle + 1 : $high = $middle - 1;
        }

        return 0;
    }

    private function cursive(int $offset, int $covered): bool
    {
        $font = $this->font;
        $count = $font->u16($offset + 4);
        $entry = $covered < $count ? $font->follow($offset, $offset + 6 + $covered * 4) : 0;
        if ($font->u16($offset) !== 1 || $entry === 0) {
            return false;
        }
        $before = $this->seek($this->index, -1, false);
        if ($before < 0) {
            return false;
        }
        $previous = $this->buffer->glyphs[$before];
        $glyph = $this->buffer->glyphs[$this->index];
        $index = $this->sets->coverage($font->follow($offset, $offset + 2), $previous->gid);
        $exit = $index >= 0 && $index < $count ? $font->follow($offset, $offset + 8 + $index * 4) : 0;
        if ($exit === 0) {
            return false;
        }
        [$entryX, $entryY] = $this->anchor($entry);
        [$exitX, $exitY] = $this->anchor($exit);
        if ($this->buffer->rtl) {
            $shift = $exitX + $previous->xOffset;
            $previous->advance -= $shift;
            $previous->xOffset -= $shift;
            $glyph->advance = $entryX + $glyph->xOffset;
        } else {
            $previous->advance = $exitX + $previous->xOffset;
            $shift = $entryX + $glyph->xOffset;
            $glyph->advance -= $shift;
            $glyph->xOffset -= $shift;
        }

        [$child, $parent, $yOffset] = ($this->flags & 0x01) !== 0
            ? [$before, $this->index, $entryY - $exitY]
            : [$this->index, $before, $exitY - $entryY];
        $this->turnAround($child, $parent);
        $this->buffer->glyphs[$child]->attachedTo = $parent - $child;
        $this->buffer->glyphs[$child]->attachment = Glyph::ATTACH_CURSIVE;
        $this->buffer->glyphs[$child]->yOffset = $yOffset;
        if ($this->buffer->glyphs[$parent]->attachedTo === $child - $parent) {
            $this->buffer->glyphs[$parent]->attachedTo = 0;
            $this->buffer->glyphs[$parent]->yOffset = 0;
        }
        $this->index++;

        return true;
    }

    /** Makes the glyphs that $index hangs on hang on it instead, up to $newParent. */
    private function turnAround(int $index, int $newParent): void
    {
        $glyphs = $this->buffer->glyphs;
        $distance = $glyphs[$index]->attachedTo;
        $yOffset = $glyphs[$index]->yOffset;
        if ($distance === 0 || $glyphs[$index]->attachment !== Glyph::ATTACH_CURSIVE) {
            return;
        }
        $glyphs[$index]->attachedTo = 0;
        for ($depth = 0; $depth < self::MAX_ATTACHMENTS; $depth++) {
            $index += $distance;
            if ($index === $newParent || !isset($glyphs[$index])) {
                return;
            }
            $next = $glyphs[$index];
            $hangs = $next->attachedTo !== 0 && $next->attachment === Glyph::ATTACH_CURSIVE;
            [$oldDistance, $oldOffset] = [$next->attachedTo, $next->yOffset];
            $next->attachedTo = -$distance;
            $next->attachment = Glyph::ATTACH_CURSIVE;
            $next->yOffset = -$yOffset;
            if (!$hangs) {
                return;
            }
            [$distance, $yOffset] = [$oldDistance, $oldOffset];
        }
    }

    private function markToBase(int $offset, int $covered): bool
    {
        $bases = $this->font->follow($offset, $offset + 4);
        $base = $this->baseBefore($bases);
        if ($this->font->u16($offset) !== 1 || $base < 0) {
            return false;
        }
        $row = $this->sets->coverage($bases, $this->buffer->glyphs[$base]->gid);

        return $row >= 0 && $this->attach($offset, $covered, $this->font->follow($offset, $offset + 10), $row, $base);
    }

    private function markToLigature(int $offset, int $covered): bool
    {
        $font = $this->font;
        $ligatures = $font->follow($offset, $offset + 4);
        $base = $this->baseBefore($ligatures);
        if ($font->u16($offset) !== 1 || $base < 0) {
            return false;
        }
        $ligature = $this->buffer->glyphs[$base];
        $index = $this->sets->coverage($ligatures, $ligature->gid);
        $all = $font->follow($offset, $offset + 10);
        $components = $all !== 0 && $index >= 0 && $index < $font->u16($all) ? $font->follow($all, $all + 2 + $index * 2) : 0;
        $count = $components === 0 ? 0 : $font->u16($components);
        if ($count === 0) {
            return false;
        }
        $mark = $this->buffer->glyphs[$this->index];
        $component = $mark->componentOfLigature();
        $belongs = $ligature->ligature !== 0 && $ligature->ligature === $mark->ligature && $component > 0;

        return $this->attach($offset, $covered, $components, ($belongs ? min($count, $component) : $count) - 1, $base);
    }

    private function markToMark(int $offset, int $covered): bool
    {
        // The flags may filter marks here, but not step over them all.
        $before = $this->seek($this->index, -1, false, flags: $this->flags & ~0x0E);
        if ($this->font->u16($offset) !== 1 || $before < 0) {
            return false;
        }
        $mark = $this->buffer->glyphs[$this->index];
        $other = $this->buffer->glyphs[$before];
        if (($other->properties & Glyph::MARK) === 0) {
            return false;
        }
        [$component, $otherComponent] = [$mark->componentOfLigature(), $other->componentOfLigature()];
        $together = $mark->ligature === $other->ligature
            ? $mark->ligature === 0 || $component === $otherComponent
            : ($mark->ligature > 0 && $component === 0) || ($other->ligature > 0 && $otherComponent === 0);
        if (!$together) {
            return false;
        }
        $row = $this->sets->coverage($this->font->follow($offset, $offset + 4), $other->gid);

        return $row >= 0 && $this->attach($offset, $covered, $this->font->follow($offset, $offset + 10), $row, $before);
    }

    /** The glyph a mark belongs to, or -1. */
    private function baseBefore(int $coverage): int
    {
        $at = $this->index;
        while (($at = $this->seek($at, -1, false, flags: Glyph::MARK)) >= 0) {
            // Of the glyphs that replaced a single one, marks go on the first.
            $glyphs = $this->buffer->glyphs;
            $glyph = $glyphs[$at];
            $previous = $glyphs[$at - 1] ?? null;
            $component = $glyph->componentOfLigature();
            if (
                !$glyph->multiplied || $component === 0 || $previous === null
                || ($previous->properties & Glyph::MARK) !== 0 || !$previous->multiplied
                || $glyph->ligature !== $previous->ligature || $component !== $previous->componentOfLigature() + 1
                || $this->sets->coverage($coverage, $glyph->gid) >= 0
            ) {
                return $at;
            }
        }

        return -1;
    }

    /** @param int $rows Offset of the anchors of the glyphs marks attach to: a row per glyph, a column per class of mark */
    private function attach(int $offset, int $covered, int $rows, int $row, int $to): bool
    {
        $font = $this->font;
        $classes = $font->u16($offset + 6);
        $marks = $font->follow($offset, $offset + 8);
        if ($marks === 0 || $rows === 0 || $covered >= $font->u16($marks) || $row >= $font->u16($rows)) {
            return false;
        }
        $class = $font->u16($marks + 2 + $covered * 4);
        $anchor = $class < $classes ? $font->follow($rows, $rows + 2 + ($row * $classes + $class) * 2) : 0;
        if ($anchor === 0) {
            return false;
        }
        [$x, $y] = $this->anchor($anchor);
        [$markX, $markY] = $this->anchor($font->follow($marks, $marks + 4 + $covered * 4));
        $mark = $this->buffer->glyphs[$this->index];
        $mark->attachedTo = $to - $this->index;
        $mark->attachment = Glyph::ATTACH_MARK;
        $mark->xOffset = $x - $markX;
        $mark->yOffset = $y - $markY + $this->buffer->glyphs[$to]->yOffset;
        $this->index++;

        return true;
    }

    /** @return array{int, int} */
    private function anchor(int $offset): array
    {
        $format = $offset === 0 ? 0 : $this->font->u16($offset);

        return $format >= 1 && $format <= 3 ? [$this->font->i16($offset + 2), $this->font->i16($offset + 4)] : [0, 0];
    }

    private function valueSize(int $format): int
    {
        return 2 * substr_count(decbin($format & 0xFF), '1');
    }

    /** Adds the values stored at $at; $format says which of them there are. */
    private function adjust(Glyph $glyph, int $format, int $at): void
    {
        if (($format & 0x01) !== 0) {
            $glyph->xOffset += $this->font->i16($at);
            $at += 2;
        }
        if (($format & 0x02) !== 0) {
            $glyph->yOffset += $this->font->i16($at);
            $at += 2;
        }
        if (($format & 0x04) !== 0) {
            $glyph->advance += $this->font->i16($at);
        }
    }
}
