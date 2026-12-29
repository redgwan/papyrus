<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

use Papyrus\Budget;

/**
 * Applies lookups to a buffer: finding where they start, matching the glyphs they need, and the
 * contextual lookups that GSUB and GPOS share. Follows HarfBuzz's hb-ot-layout-gsubgpos.hh.
 *
 * @internal
 */
abstract class LookupApplier
{
    protected const ANY = 0;

    protected const BY_GLYPH = 1;

    protected const BY_CLASS = 2;

    protected const BY_COVERAGE = 3;

    private const MAX_CONTEXT = 64;

    private const MAX_NESTING = 16;

    protected Buffer $buffer;

    /** The glyph being worked on; a lookup that applies moves it past what it matched */
    protected int $index = 0;

    protected int $nesting = 0;

    protected int $flags = 0;

    private int $markSet = 0;

    private int $mask = 0;

    private bool $skipZwnj = true;

    private bool $skipZwj = true;

    private bool $perSyllable = false;

    public function __construct(
        protected readonly FontData $font,
        protected readonly GlyphSets $sets,
        protected readonly GlyphClasses $classes,
        protected readonly LayoutTable $table,
    ) {}

    /** Applies one subtable at the current glyph. */
    abstract protected function applySubtable(int $type, int $offset, int $covered): bool;

    public function apply(PlannedLookup $planned, Buffer $buffer): void
    {
        $lookup = $planned->lookup;
        $mask = $this->mask = $planned->mask;
        Budget::check();
        $buffer->steps -= 1 + (count($buffer->glyphs) >> 4);
        if ($mask === 0 || $lookup->subtables === []) {
            return;
        }
        $this->buffer = $buffer;
        $this->nesting = 0;
        $this->flags = $lookup->flags;
        $this->markSet = $lookup->markSet;
        $this->skipZwnj = $planned->skipZwnj;
        $this->skipZwj = $planned->skipZwj;
        $this->perSyllable = $planned->perSyllable;
        if (!$this->table->positions && $lookup->type === 8) {
            for ($this->index = count($buffer->glyphs) - 1; $this->index >= 0 && $buffer->steps > 0; $this->index--) {
                $this->applyHere($lookup);
            }

            return;
        }
        $this->index = 0;
        while (isset($buffer->glyphs[$this->index]) && $buffer->steps > 0) {
            if (!$this->applyHere($lookup)) {
                $this->index++;
            }
        }
    }

    private function applyHere(Lookup $lookup): bool
    {
        $glyph = $this->buffer->glyphs[$this->index];
        $starts = $lookup->starts[$glyph->gid] ?? $this->starts($lookup, $glyph->gid);

        return $starts !== []
            && ($glyph->mask & $this->mask) !== 0
            && !$this->isIgnored($glyph)
            && $this->applySubtables($lookup, $starts);
    }

    /** @return list<array{int, int}> */
    private function starts(Lookup $lookup, int $gid): array
    {
        if (!isset($lookup->starts[$gid])) {
            $this->buffer->steps -= count($lookup->subtables) >> 2;
        }

        return $this->table->starts($lookup, $gid);
    }

    /** @param list<array{int, int}> $starts */
    private function applySubtables(Lookup $lookup, array $starts): bool
    {
        foreach ($starts as [$offset, $covered]) {
            if (--$this->buffer->steps <= 0) {
                return false;
            }
            if ($this->applySubtable($lookup->type, $offset, $covered)) {
                return true;
            }
        }

        return false;
    }

    /** Whether the current lookup's flags make it step over a glyph. */
    protected function isIgnored(Glyph $glyph, ?int $flags = null): bool
    {
        $flags ??= $this->flags;
        $properties = $glyph->properties;
        if (($properties & $flags & 0x0E) !== 0) {
            return true;
        }
        if (($properties & Glyph::MARK) === 0) {
            return false;
        }
        if (($flags & Lookup::MARK_FILTERING_SET) !== 0) {
            return !$this->classes->inMarkSet($this->markSet, $glyph->gid);
        }

        return ($flags & 0xFF00) !== 0 && ($flags & 0xFF00) !== ($properties & 0xFF00);
    }

    /**
     * The next glyph from $from that is not stepped over, going forwards or backwards; -1 when
     * it does not match.
     *
     * @param bool $context Whether the glyph is only looked at, not changed
     * @param int  $base    Offset of the class table, or that coverage offsets count from
     */
    protected function seek(int $from, int $step, bool $context, int $kind = self::ANY, int $base = 0, int $value = 0, ?int $flags = null): int
    {
        $glyphs = $this->buffer->glyphs;
        $syllable = $this->perSyllable ? $glyphs[$this->index]->syllable : 0;
        $positions = $this->table->positions;
        for ($i = $from + $step; isset($glyphs[$i]); $i += $step) {
            $this->buffer->steps--;
            $glyph = $glyphs[$i];
            if ($syllable !== 0 && $glyph->syllable !== $syllable) {
                return -1;
            }
            if ($this->isIgnored($glyph, $flags)) {
                continue;
            }
            $optional = $glyph->isIgnorable()
                && ($glyph->character !== Characters::ZWNJ || $positions || ($context && $this->skipZwnj))
                && ($glyph->character !== Characters::ZWJ || $context || $this->skipZwj);
            $matches = ($context || ($glyph->mask & $this->mask) !== 0) && match ($kind) {
                self::ANY => !$optional,
                self::BY_GLYPH => $glyph->gid === $value,
                self::BY_CLASS => $this->sets->classOf($base, $glyph->gid) === $value,
                default => $value !== 0 && $this->sets->coverage($base + $value, $glyph->gid) >= 0,
            };
            if ($matches) {
                return $i;
            }
            if (!$optional) {
                return -1;
            }
        }

        return -1;
    }

    /**
     * Matches the glyphs after the current one that a ligature or context consists of.
     *
     * @param int $count  Including the current glyph
     * @param int $values Offset of what to match the second and later glyphs with
     *
     * @return non-empty-list<int>|null Where they are
     */
    protected function matchInput(int $count, int $values, int $kind, int $base): ?array
    {
        if ($count < 1 || $count > self::MAX_CONTEXT) {
            return null;
        }
        $at = $this->index;
        $positions = [$at];
        $first = $this->buffer->glyphs[$at];
        $ligature = $first->ligature;
        $component = $first->componentOfLigature();
        $mayLeaveComponent = null;
        for ($i = 1; $i < $count; $i++) {
            $at = $this->seek($at, 1, false, $kind, $base, $this->font->u16($values + ($i - 1) * 2));
            if ($at < 0) {
                return null;
            }
            $positions[] = $at;
            $glyph = $this->buffer->glyphs[$at];
            if ($ligature !== 0 && $component !== 0) {
                // Marks on different components of a ligature do not combine, unless the ligature is ignored.
                if ($glyph->ligature !== $ligature || $glyph->componentOfLigature() !== $component) {
                    $mayLeaveComponent ??= $this->ignoresLigatureBefore($ligature);
                    if (!$mayLeaveComponent) {
                        return null;
                    }
                }
            } elseif ($glyph->ligature !== 0 && $glyph->componentOfLigature() !== 0 && $glyph->ligature !== $ligature) {
                return null;
            }
        }

        return $positions;
    }

    private function ignoresLigatureBefore(int $ligature): bool
    {
        for ($i = $this->index - 1; $i >= 0 && $this->buffer->glyphs[$i]->ligature === $ligature; $i--) {
            $this->buffer->steps--;
            if ($this->buffer->glyphs[$i]->componentOfLigature() === 0) {
                return $this->isIgnored($this->buffer->glyphs[$i]);
            }
        }

        return false;
    }

    protected function applyContext(int $offset, int $covered): bool
    {
        $font = $this->font;
        $format = $font->u16($offset);
        if ($format === 3) {
            $count = $font->u16($offset + 2);

            return $this->applyRule($count, $offset + 8, self::BY_COVERAGE, $offset, $offset + 6 + $count * 2, $font->u16($offset + 4));
        }
        if ($format === 1) {
            [$kind, $classes, $sets, $set] = [self::BY_GLYPH, 0, $offset + 4, $covered];
        } elseif ($format === 2) {
            $classes = $font->follow($offset, $offset + 4);
            [$kind, $sets, $set] = [self::BY_CLASS, $offset + 6, $this->sets->classOf($classes, $this->buffer->glyphs[$this->index]->gid)];
        } else {
            return false;
        }
        foreach ($this->rules($offset, $sets, $set) as $rule) {
            $count = $font->u16($rule);
            if ($this->applyRule($count, $rule + 4, $kind, $classes, $rule + 2 + $count * 2, $font->u16($rule + 2))) {
                return true;
            }
        }

        return false;
    }

    protected function applyChainedContext(int $offset, int $covered): bool
    {
        $font = $this->font;
        $format = $font->u16($offset);
        if ($format === 3) {
            return $this->applyChainedRule($offset + 2, self::BY_COVERAGE, $offset, $offset, $offset);
        }
        if ($format === 1) {
            [$kind, $before, $input, $after, $sets, $set] = [self::BY_GLYPH, 0, 0, 0, $offset + 4, $covered];
        } elseif ($format === 2) {
            $before = $font->follow($offset, $offset + 4);
            $input = $font->follow($offset, $offset + 6);
            $after = $font->follow($offset, $offset + 8);
            [$kind, $sets, $set] = [self::BY_CLASS, $offset + 10, $this->sets->classOf($input, $this->buffer->glyphs[$this->index]->gid)];
        } else {
            return false;
        }
        foreach ($this->rules($offset, $sets, $set) as $rule) {
            if ($this->applyChainedRule($rule, $kind, $before, $input, $after)) {
                return true;
            }
        }

        return false;
    }

    /** @return \Generator<int> Offsets of the rules in one of the rule sets counted at $sets */
    private function rules(int $offset, int $sets, int $set): \Generator
    {
        $start = $set < $this->font->u16($sets) ? $this->font->follow($offset, $sets + 2 + $set * 2) : 0;
        $count = $start === 0 ? 0 : $this->font->u16($start);
        for ($i = 0; $i < $count && $this->buffer->steps > 0; $i++) {
            $this->buffer->steps--;
            $rule = $this->font->follow($start, $start + 2 + $i * 2);
            if ($rule !== 0) {
                yield $rule;
            }
        }
    }

    private function applyRule(int $count, int $values, int $kind, int $base, int $records, int $recordCount): bool
    {
        $positions = $this->matchInput($count, $values, $kind, $base);
        if ($positions === null) {
            return false;
        }
        $this->applyRecords($positions, $records, $recordCount);

        return true;
    }

    private function applyChainedRule(int $at, int $kind, int $before, int $input, int $after): bool
    {
        $font = $this->font;
        $beforeCount = $font->u16($at);
        $beforeAt = $at + 2;
        $at = $beforeAt + $beforeCount * 2;
        $inputCount = $font->u16($at);
        // Rules by coverage list the first glyph too, the others leave it out.
        $inputAt = $at + ($kind === self::BY_COVERAGE ? 4 : 2);
        $at = $inputAt + ($inputCount - 1) * 2;
        $afterCount = $font->u16($at);
        $positions = $this->matchInput($inputCount, $inputAt, $kind, $input);
        if (
            $positions === null
            || !$this->surroundedBy($positions[$inputCount - 1], 1, $afterCount, $at + 2, $kind, $after)
            || !$this->surroundedBy($this->index, -1, $beforeCount, $beforeAt, $kind, $before)
        ) {
            return false;
        }
        $at += 2 + $afterCount * 2;
        $this->applyRecords($positions, $at + 2, $font->u16($at));

        return true;
    }

    /** Whether the glyphs before or after a match are as a rule wants them. */
    protected function surroundedBy(int $from, int $step, int $count, int $values, int $kind, int $base): bool
    {
        for ($i = 0; $i < $count; $i++) {
            $from = $this->seek($from, $step, true, $kind, $base, $this->font->u16($values + $i * 2));
            if ($from < 0) {
                return false;
            }
        }

        return true;
    }

    /** @param list<int> $positions The glyphs a rule matched; its records name lookups to apply at some of them */
    private function applyRecords(array $positions, int $records, int $count): void
    {
        $buffer = $this->buffer;
        $matched = count($positions);
        $end = $positions[$matched - 1] + 1;
        for ($i = 0; $i < $count && $buffer->steps > 0; $i++) {
            $buffer->steps--;
            $at = $this->font->u16($records + $i * 4);
            $before = count($buffer->glyphs);
            if ($at >= $matched || $positions[$at] >= $before) {
                continue;
            }
            $this->index = $positions[$at];
            if (!$this->recurse($this->font->u16($records + $i * 4 + 2))) {
                continue;
            }
            $change = count($buffer->glyphs) - $before;
            if ($change === 0) {
                continue;
            }
            // Added glyphs are taken to follow this one, and removed ones to have followed it.
            $end += $change;
            if ($end < $positions[$at]) {
                $change += $positions[$at] - $end;
                $end = $positions[$at];
            }
            if ($change > 0) {
                if ($change + $matched > self::MAX_CONTEXT) {
                    break;
                }
                $added = range($positions[$at] + 1, $positions[$at] + $change);
                $rest = array_slice($positions, $at + 1);
            } else {
                $change = max($change, $at + 1 - $matched);
                $added = [];
                $rest = array_slice($positions, $at + 1 - $change);
            }
            foreach ($rest as &$position) {
                $position += $change;
            }
            unset($position);
            $positions = [...array_slice($positions, 0, $at + 1), ...$added, ...$rest];
            $matched = count($positions);
        }
        $this->index = max(0, $end);
    }

    private function recurse(int $index): bool
    {
        $lookup = $this->table->lookup($index);
        if ($lookup === null || $this->nesting >= self::MAX_NESTING) {
            return false;
        }
        [$flags, $markSet] = [$this->flags, $this->markSet];
        [$this->flags, $this->markSet] = [$lookup->flags, $lookup->markSet];
        $this->nesting++;
        $applied = $this->applySubtables($lookup, $this->starts($lookup, $this->buffer->glyphs[$this->index]->gid));
        $this->nesting--;
        [$this->flags, $this->markSet] = [$flags, $markSet];

        return $applied;
    }
}
