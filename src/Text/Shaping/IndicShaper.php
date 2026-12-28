<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

use Papyrus\Text\Shaping\BengaliSyllables as Syllables;

/**
 * Prepares Bengali text for a font's substitutions and puts the parts of each syllable in the
 * order they are drawn. A port of the parts of HarfBuzz's hb-ot-shaper-indic.cc and
 * hb-ot-shape-normalize.cc that Bengali uses; the numbered steps are those of the OpenType
 * specification for Indic scripts.
 *
 * @internal
 */
final class IndicShaper
{
    private const VIRAMA = 0x09CD;

    /** Characters written as two; the first part of a vowel sign goes before the consonant */
    private const DECOMPOSED = [0x09CB => [0x09C7, 0x09BE], 0x09CC => [0x09C7, 0x09D7], 0x09DF => [0x09AF, 0x09BC]];

    /** Vowel letters followed by a sign that makes them look like another letter */
    private const CONFUSABLE = [0x0985 => 0x09BE, 0x098B => 0x09C3, 0x098C => 0x09E2];

    /** Canonical combining classes, by which marks in a row are sorted */
    private const COMBINING = [0x09BC => 7, 0x09CD => 9, 0x0952 => 220, 0x0951 => 230, 0x09FE => 230];

    private const MAX_MARKS = 32;

    private const CACHE_MAX = 5000;

    private const CONSONANTS = [
        Syllables::CONSONANT => true, Syllables::RA => true, Syllables::VOWEL => true, Syllables::PREFIXED => true,
        Syllables::PLACEHOLDER => true, Syllables::DOTTED_CIRCLE => true,
    ];

    private readonly int $virama;

    private bool $hasBroken = false;

    /** @var array<int, int> Place of a consonant after the base, by glyph */
    private array $places = [];

    /** @var array<string, bool> Whether a feature joins two glyphs */
    private array $ligates = [];

    public function __construct(
        private readonly FontData $font,
        private readonly Substitution $substitution,
        private readonly ShapePlan $plan,
    ) {
        $this->virama = $font->glyph(self::VIRAMA);
    }

    /** Makes equivalent spellings the same, while the glyphs are still characters. */
    public function normalize(Buffer $buffer): void
    {
        $glyphs = $this->sortMarks($this->decompose($this->separateVowels($buffer->glyphs)));

        // ya + nukta is one letter in most fonts; the other nukta letters are left to them.
        $composed = [];
        foreach ($glyphs as $glyph) {
            $last = $composed[count($composed) - 1] ?? null;
            if ($glyph->character === 0x09BC && $last?->character === 0x09AF && $this->font->glyph(0x09DF) !== 0) {
                $last->character = 0x09DF;
            } else {
                $composed[] = $glyph;
            }
        }
        foreach ($composed as $glyph) {
            [$glyph->category, $glyph->position] = Syllables::classify($glyph->character);
        }
        $buffer->glyphs = $composed;
    }

    /** Finds the syllables, once the glyphs are known. */
    public function findSyllables(Buffer $buffer): void
    {
        $this->hasBroken = Syllables::mark($buffer);
    }

    /** Steps 1 to 3, before the basic features. */
    public function reorderInitially(Buffer $buffer): void
    {
        foreach ($buffer->glyphs as $glyph) {
            if ($glyph->position === Syllables::BASE) {
                $glyph->position = $this->places[$glyph->gid] ??= $this->placeOf($glyph->gid);
            }
        }
        if ($this->hasBroken) {
            $this->insertDottedCircles($buffer);
        }
        foreach ($this->syllables($buffer) as [$start, $end]) {
            if ($buffer->glyphs[$start]->syllableType !== Syllables::NONE) {
                $this->arrange($buffer, $start, $end);
            }
        }
    }

    /** Step 4, after the basic features. */
    public function reorderFinally(Buffer $buffer): void
    {
        foreach ($this->syllables($buffer) as [$start, $end]) {
            $this->rearrange($buffer, $start, $end);
            $first = $buffer->glyphs[$start];
            $before = $buffer->glyphs[$start - 1] ?? null;
            $startsWord = $before === null || ($before->flags & Characters::IN_WORD) === 0;
            if ($startsWord && $first->position === Syllables::BEFORE_BASE_MATRA) {
                $first->mask |= $this->plan->masks['init'] ?? 0;
            }
        }
    }

    /**
     * @param list<Glyph> $glyphs
     *
     * @return list<Glyph>
     */
    private function separateVowels(array $glyphs): array
    {
        $separated = [];
        $vowel = 0;
        foreach ($glyphs as $glyph) {
            if (isset(self::CONFUSABLE[$vowel]) && $glyph->character === self::CONFUSABLE[$vowel]) {
                $separated[] = new Glyph(Characters::DOTTED_CIRCLE, 0, $glyph->cluster);
            }
            $separated[] = $glyph;
            if (($glyph->flags & Characters::IGNORABLE) === 0) {
                $vowel = $glyph->character;
            }
        }

        return $separated;
    }

    /**
     * @param list<Glyph> $glyphs
     *
     * @return list<Glyph>
     */
    private function decompose(array $glyphs): array
    {
        $decomposed = [];
        foreach ($glyphs as $glyph) {
            $decomposed[] = $glyph;
            [$first, $second] = self::DECOMPOSED[$glyph->character] ?? [0, 0];
            if ($first !== 0 && $this->font->glyph($first) !== 0 && $this->font->glyph($second) !== 0) {
                $glyph->character = $first;
                $glyph->flags = Characters::flags($first);
                $decomposed[] = new Glyph($second, Characters::flags($second), $glyph->cluster);
            }
        }

        return $decomposed;
    }

    /**
     * @param list<Glyph> $glyphs
     *
     * @return list<Glyph>
     */
    private function sortMarks(array $glyphs): array
    {
        $class = static fn (Glyph $glyph): int => self::COMBINING[$glyph->character] ?? 0;
        $count = count($glyphs);
        for ($start = 0; $start < $count; $start = $end + 1) {
            for ($end = $start; $end < $count && $class($glyphs[$end]) !== 0; $end++);
            if ($end - $start < 2 || $end - $start > self::MAX_MARKS) {
                continue;
            }
            $marks = array_slice($glyphs, $start, $end - $start);
            usort($marks, static fn (Glyph $a, Glyph $b): int => $class($a) <=> $class($b));
            array_splice($glyphs, $start, $end - $start, $marks);
        }

        return $glyphs;
    }

    /** Where a consonant goes when it follows the base, which depends on the forms the font has. */
    private function placeOf(int $consonant): int
    {
        if ($this->virama === 0) {
            return Syllables::BASE;
        }
        // Fonts made for the older specification have the consonant first.
        $has = fn (string $feature): bool => $this->ligates($feature, $this->virama, $consonant)
            || $this->ligates($feature, $consonant, $this->virama);

        return match (true) {
            $has('blwf'), $has('vatu') => Syllables::BELOW_BASE,
            $has('pstf') => Syllables::POST_BASE,
            default => Syllables::BASE,
        };
    }

    private function ligates(string $feature, int $first, int $second): bool
    {
        $key = "$feature $first $second";
        if (count($this->ligates) > self::CACHE_MAX) {
            $this->ligates = [];
        }

        return $this->ligates[$key]
            ??= $this->substitution->wouldLigate($this->plan->stage($feature), $first, $second, !$this->plan->isOldIndic);
    }

    private function insertDottedCircles(Buffer $buffer): void
    {
        $circle = $this->font->glyph(Characters::DOTTED_CIRCLE);
        if ($circle === 0) {
            return;
        }
        $glyphs = [];
        $syllable = 0;
        foreach ($buffer->glyphs as $glyph) {
            if ($glyph->syllable !== $syllable && $glyph->syllableType === Syllables::BROKEN) {
                $added = new Glyph(Characters::DOTTED_CIRCLE, 0, $glyph->cluster);
                $added->gid = $circle;
                $added->syllable = $glyph->syllable;
                $added->syllableType = $glyph->syllableType;
                $added->category = Syllables::DOTTED_CIRCLE;
                $added->position = Syllables::LAST;
                $glyphs[] = $added;
            }
            $syllable = $glyph->syllable;
            $glyphs[] = $glyph;
        }
        $buffer->glyphs = $glyphs;
    }

    /** @return \Generator<array{int, int}> Start and end of each syllable */
    private function syllables(Buffer $buffer): \Generator
    {
        for ($start = 0; isset($buffer->glyphs[$start]); $start = $end) {
            $syllable = $buffer->glyphs[$start]->syllable;
            for ($end = $start + 1; isset($buffer->glyphs[$end]) && $buffer->glyphs[$end]->syllable === $syllable; $end++);
            yield [$start, $end];
        }
    }

    private function is(Glyph $glyph, string ...$categories): bool
    {
        // A ligature is no longer what its first character was.
        return !$glyph->ligated && in_array($glyph->category, $categories, true);
    }

    private function isConsonant(Glyph $glyph): bool
    {
        return !$glyph->ligated && isset(self::CONSONANTS[$glyph->category]);
    }

    private function isJoiner(Glyph $glyph): bool
    {
        return $this->is($glyph, Syllables::ZWJ, Syllables::ZWNJ);
    }

    private function arrange(Buffer $buffer, int $start, int $end): void
    {
        $glyphs = array_slice($buffer->glyphs, $start, $end - $start);
        $count = count($glyphs);
        [$base, $hasReph] = $this->findBase($glyphs);

        for ($i = 0; $i < $base; $i++) {
            $glyphs[$i]->position = min(Syllables::BEFORE_BASE, $glyphs[$i]->position);
        }
        if ($base < $count) {
            $glyphs[$base]->position = Syllables::BASE;
        }
        if ($hasReph) {
            $glyphs[0]->position = Syllables::REPH;
        }
        if ($this->plan->isOldIndic) {
            $glyphs = $this->moveHalantLast($glyphs, $base);
        }
        $this->attachSigns($glyphs);
        // Consonants after the base own what stands between them and the one before.
        for ($last = $base, $i = $base + 1; $i < $count; $i++) {
            if ($this->isConsonant($glyphs[$i])) {
                for ($j = $last + 1; $j < $i; $j++) {
                    if ($glyphs[$j]->position < Syllables::MARKS) {
                        $glyphs[$j]->position = $glyphs[$i]->position;
                    }
                }
                $last = $i;
            } elseif ($glyphs[$i]->category === Syllables::MATRA) {
                $last = $i;
            }
        }

        $order = range(0, $count - 1);
        usort($order, static fn (int $a, int $b): int => $glyphs[$a]->position <=> $glyphs[$b]->position);
        $order = $this->reverseLeftMatras($glyphs, $order);
        $base = $count;
        $arranged = [];
        foreach ($order as $i => $from) {
            $arranged[] = $glyphs[$from];
            if ($base === $count && $glyphs[$from]->position === Syllables::BASE) {
                $base = $i;
            }
        }
        array_splice($buffer->glyphs, $start, $count, $arranged);
        $this->mergeMoved($buffer, $order, $start, $start + $base, $end);
        $this->askForForms($buffer, $start, $start + $base, $end);
    }

    /**
     * Step 1: the last consonant without a form of its own below or after another one.
     *
     * @param list<Glyph> $glyphs
     *
     * @return array{int, bool} Its index, and whether the syllable starts with a reph
     */
    private function findBase(array $glyphs): array
    {
        $count = count($glyphs);
        $base = $count;
        $limit = 0;
        $hasReph = false;
        if (
            isset($this->plan->masks['rphf']) && $count >= 3 && !$this->isJoiner($glyphs[2])
            && $this->ligates('rphf', $glyphs[0]->gid, $glyphs[1]->gid)
        ) {
            $limit = 2;
            $base = 0;
            $hasReph = true;
        }
        $seenBelow = false;
        for ($i = $count - 1; ; $i--) {
            $glyph = $glyphs[$i];
            if ($this->isConsonant($glyph)) {
                $base = $i;
                if ($glyph->position === Syllables::BELOW_BASE) {
                    $seenBelow = true;
                } elseif ($glyph->position !== Syllables::POST_BASE || $seenBelow) {
                    break;
                }
            } elseif ($i > 0 && $glyph->category === Syllables::ZWJ && $glyphs[$i - 1]->category === Syllables::HALANT) {
                // ZWJ after a halant asks for a half form, so what precedes it is not the base.
                break;
            }
            if ($i <= $limit) {
                break;
            }
        }

        return $hasReph && $base === 0 ? [$base, false] : [$base, $hasReph];
    }

    /**
     * Fonts for the older specification expect the halant after the last consonant.
     *
     * @param list<Glyph> $glyphs
     *
     * @return list<Glyph>
     */
    private function moveHalantLast(array $glyphs, int $base): array
    {
        $count = count($glyphs);
        for ($i = $base + 1; $i < $count; $i++) {
            if ($glyphs[$i]->category !== Syllables::HALANT) {
                continue;
            }
            for ($j = $count - 1; $j > $i && !$this->isConsonant($glyphs[$j]); $j--);
            if ($j > $i) {
                $halant = array_splice($glyphs, $i, 1);
                array_splice($glyphs, $j, 0, $halant);
            }
            break;
        }

        return $glyphs;
    }

    /**
     * Nuktas, halants and joiners stay with what they follow.
     *
     * @param list<Glyph> $glyphs
     */
    private function attachSigns(array $glyphs): void
    {
        $position = 0;
        foreach ($glyphs as $i => $glyph) {
            if (in_array($glyph->category, [Syllables::NUKTA, Syllables::HALANT, Syllables::ZWJ, Syllables::ZWNJ], true)) {
                $glyph->position = $position;
                if ($glyph->category === Syllables::HALANT && $position === Syllables::BEFORE_BASE_MATRA) {
                    // The halant does not move along with a matra that goes to the left.
                    for ($j = $i - 1; $j >= 0; $j--) {
                        if ($glyphs[$j]->position !== Syllables::BEFORE_BASE_MATRA) {
                            $glyph->position = $glyphs[$j]->position;
                            break;
                        }
                    }
                }
            } elseif ($glyph->position !== Syllables::MARKS) {
                $position = $glyph->position;
            }
        }
    }

    /**
     * Of several matras on the left, the last one typed is the leftmost.
     *
     * @param list<Glyph> $glyphs
     * @param list<int>   $order
     *
     * @return list<int>
     */
    private function reverseLeftMatras(array $glyphs, array $order): array
    {
        $groups = [];
        $first = null;
        $length = 0;
        $group = [];
        foreach ($order as $i => $from) {
            if ($glyphs[$from]->position > Syllables::BEFORE_BASE_MATRA) {
                break;
            }
            if ($glyphs[$from]->position === Syllables::BEFORE_BASE_MATRA) {
                $first ??= $i;
                $length++;
                if ($glyphs[$from]->category === Syllables::MATRA && $group !== []) {
                    array_unshift($groups, $group);
                    $group = [];
                }
                $group[] = $from;
            }
        }
        if ($first === null || $length < 2) {
            return $order;
        }
        array_splice($order, $first, $length, array_merge($group, ...$groups));

        return $order;
    }

    /**
     * Glyphs that changed places from the base on share a cluster with those they passed.
     *
     * @param list<int> $order
     */
    private function mergeMoved(Buffer $buffer, array $order, int $start, int $base, int $end): void
    {
        if ($this->plan->isOldIndic) {
            $buffer->mergeClusters($base, $end);

            return;
        }
        $seen = [];
        for ($i = $base - $start; $i < $end - $start; $i++) {
            if (isset($seen[$i])) {
                continue;
            }
            $lowest = $highest = $i;
            for ($j = $order[$i]; $j !== $i; $j = $order[$j]) {
                $lowest = min($lowest, $j);
                $highest = max($highest, $j);
                $seen[$j] = true;
            }
            $buffer->mergeClusters(max($base, $start + $lowest), $start + $highest + 1);
        }
    }

    /** Turns on the features that make half, below-base and post-base forms where they belong. */
    private function askForForms(Buffer $buffer, int $start, int $base, int $end): void
    {
        $masks = $this->plan->masks;
        $half = $masks['half'] ?? 0;
        $before = $half | ($this->plan->isOldIndic ? 0 : $masks['blwf'] ?? 0);
        $after = ($masks['blwf'] ?? 0) | ($masks['abvf'] ?? 0) | ($masks['pstf'] ?? 0);
        $inReph = true;
        for ($i = $start; $i < $end; $i++) {
            $glyph = $buffer->glyphs[$i];
            $inReph = $inReph && $glyph->position === Syllables::REPH;
            if ($inReph) {
                $glyph->mask |= $masks['rphf'] ?? 0;
            }
            if ($i !== $base) {
                $glyph->mask |= $i < $base ? $before : $after;
            }
        }
        for ($i = $start + 1; $i < $end; $i++) {
            if ($this->is($buffer->glyphs[$i], Syllables::ZWNJ)) {
                $j = $i;
                do {
                    $j--;
                    $buffer->glyphs[$j]->mask &= ~$half;
                } while ($j > $start && !$this->isConsonant($buffer->glyphs[$j]));
            }
        }
    }

    private function rearrange(Buffer $buffer, int $start, int $end): void
    {
        $glyphs = &$buffer->glyphs;
        for ($i = $start; $i < $end; $i++) {
            if ($glyphs[$i]->gid === $this->virama && $this->virama !== 0 && $glyphs[$i]->ligated && $glyphs[$i]->multiplied) {
                // A conjunct the font took apart again: this is a halant after all.
                $glyphs[$i]->category = Syllables::HALANT;
                $glyphs[$i]->ligated = $glyphs[$i]->multiplied = false;
            }
        }
        for ($base = $start; $base < $end; $base++) {
            if ($glyphs[$base]->position >= Syllables::BASE) {
                if ($start < $base && $glyphs[$base]->position > Syllables::BASE) {
                    $base--;
                }
                break;
            }
        }
        if ($base === $end && $start < $base && $this->is($glyphs[$base - 1], Syllables::ZWJ)) {
            $base--;
        }
        if ($base < $end) {
            while ($start < $base && $this->is($glyphs[$base], Syllables::NUKTA, Syllables::HALANT)) {
                $base--;
            }
        }
        $base = $this->placeLeftMatras($buffer, $start, $base, $end);
        $first = $glyphs[$start];
        if ($start + 1 < $end && $first->position === Syllables::REPH && $first->ligated && !$first->multiplied) {
            $to = $this->placeOfReph($glyphs, $start, $base, $end);
            $buffer->mergeClusters($start, $to + 1);
            $buffer->move($start, $to);
        }
    }

    /** Moves matras on the left closer to the base, after the last halant that is still visible. */
    private function placeLeftMatras(Buffer $buffer, int $start, int $base, int $end): int
    {
        if ($start + 1 >= $end || $start >= $base) {
            return $base;
        }
        $glyphs = &$buffer->glyphs;
        $to = $base === $end ? $base - 2 : $base - 1;
        while (true) {
            while ($to > $start && !$this->is($glyphs[$to], Syllables::MATRA, Syllables::HALANT)) {
                $to--;
            }
            if (!$this->is($glyphs[$to], Syllables::HALANT) || $glyphs[$to]->position === Syllables::BEFORE_BASE_MATRA) {
                $to = $start;
                break;
            }
            // ZWJ after the halant keeps the matra to the left of it.
            if ($to + 1 < $end && $glyphs[$to + 1]->category === Syllables::ZWJ && $to > $start) {
                $to--;
                continue;
            }
            break;
        }
        if ($start < $to && $glyphs[$to]->position !== Syllables::BEFORE_BASE_MATRA) {
            for ($i = $to; $i > $start; $i--) {
                if ($glyphs[$i - 1]->position === Syllables::BEFORE_BASE_MATRA) {
                    if ($i - 1 < $base && $base <= $to) {
                        $base--;
                    }
                    $buffer->move($i - 1, $to);
                    $buffer->mergeClusters($to, min($end, $base + 1));
                    $to--;
                }
            }

            return $base;
        }
        for ($i = $start; $i < $base; $i++) {
            if ($glyphs[$i]->position === Syllables::BEFORE_BASE_MATRA) {
                $buffer->mergeClusters($i, min($end, $base + 1));
                break;
            }
        }

        return $base;
    }

    /**
     * In Bengali the reph goes after a visible halant before the base, or else after the
     * consonants below the base.
     *
     * @param list<Glyph> $glyphs
     */
    private function placeOfReph(array $glyphs, int $start, int $base, int $end): int
    {
        for ($to = $start + 1; $to < $base; $to++) {
            if ($this->is($glyphs[$to], Syllables::HALANT)) {
                return $to + 1 < $base && $this->isJoiner($glyphs[$to + 1]) ? $to + 1 : $to;
            }
        }
        if ($base < $end) {
            $to = $base;
            $after = [Syllables::POST_BASE, Syllables::AFTER_POST, Syllables::MARKS];
            while ($to + 1 < $end && !in_array($glyphs[$to + 1]->position, $after, true)) {
                $to++;
            }

            return $to;
        }
        for ($to = $end - 1; $to > $start && $glyphs[$to]->position === Syllables::MARKS; $to--);

        return $to;
    }
}
