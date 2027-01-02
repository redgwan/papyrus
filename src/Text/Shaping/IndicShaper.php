<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

use Papyrus\Text\Shaping\IndicSyllables as Syllables;

/**
 * Prepares text in an Indic script for a font's substitutions and puts the parts of each syllable in the
 * order they are drawn. A port of HarfBuzz's hb-ot-shaper-indic.cc and the parts of
 * hb-ot-shape-normalize.cc that these scripts use; the numbered steps are those of the OpenType
 * specification for Indic scripts.
 *
 * @internal
 */
final class IndicShaper
{
    private const MAX_MARKS = 32;

    private const CACHE_MAX = 5000;

    private const CONSONANTS = [
        Syllables::CONSONANT => true, Syllables::RA => true, Syllables::VOWEL => true, Syllables::PREFIXED => true,
        Syllables::PLACEHOLDER => true, Syllables::DOTTED_CIRCLE => true, Syllables::MEDIAL => true,
    ];

    private const MATRAS = [Syllables::MATRA, Syllables::LATE_MATRA];

    /** What stays with the character before it */
    private const ATTACHED = [Syllables::NUKTA, Syllables::HALANT, Syllables::ZWJ, Syllables::ZWNJ, Syllables::MEDIAL];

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
        private readonly IndicScript $script,
    ) {
        $this->virama = $font->glyph($script->virama());
    }

    /** Makes equivalent spellings the same, while the glyphs are still characters. */
    public function normalize(Buffer $buffer): void
    {
        $composed = $this->compose($this->sortMarks($this->decompose($this->separateVowels($buffer->glyphs))));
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
        $before = $vowel = 0;
        foreach ($glyphs as $glyph) {
            $character = $glyph->character;
            // Ra, virama and i look like the letter ii.
            if (
                IndicScript::areConfusable($vowel, $character)
                || ($character === 0x0907 && $vowel === 0x094D && $before === 0x0930)
            ) {
                $separated[] = new Glyph(Characters::DOTTED_CIRCLE, 0, $glyph->cluster);
                $character = 0;
            }
            $separated[] = $glyph;
            // Marathi has a joiner between a letter and its sign on purpose, to write a letter it once lacked.
            if (($glyph->flags & Characters::IGNORABLE) === 0 || $this->script !== IndicScript::Bengali) {
                [$before, $vowel] = [$vowel, $character];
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
            foreach ($this->parts($glyph->character) as $i => $part) {
                if ($i === 0) {
                    $glyph->character = $part;
                    $glyph->flags = Characters::flags($part);
                } else {
                    $decomposed[] = new Glyph($part, Characters::flags($part), $glyph->cluster);
                }
            }
        }

        return $decomposed;
    }

    /** @return list<int> The characters one consists of, if the font has them */
    private function parts(int $character): array
    {
        [$first, $second] = IndicTable::PARTS[$character] ?? [0, 0];
        if ($first === 0 || $this->font->glyph($second) === 0) {
            return [];
        }
        $start = $this->parts($first);
        if ($start === [] && $this->font->glyph($first) !== 0) {
            $start = [$first];
        }

        return $start === [] ? [] : [...$start, $second];
    }

    /**
     * Puts letters with a nukta back together where the font has them as one.
     *
     * @param list<Glyph> $glyphs
     *
     * @return list<Glyph>
     */
    private function compose(array $glyphs): array
    {
        $composed = [];
        $letter = null;
        $last = 0;
        foreach ($glyphs as $glyph) {
            $class = IndicTable::COMBINING[$glyph->character] ?? 0;
            $whole = $letter === null ? 0 : IndicTable::COMPOSED[$glyph->character][$letter->character] ?? 0;
            // Marks of a lower class may stand between the two.
            if ($whole !== 0 && ($last < $class || $letter === $composed[count($composed) - 1]) && $this->font->glyph($whole) !== 0) {
                $letter->character = $whole;

                continue;
            }
            $composed[] = $glyph;
            $last = $class;
            if ($class === 0) {
                $letter = $glyph;
            }
        }

        return $composed;
    }

    /**
     * @param list<Glyph> $glyphs
     *
     * @return list<Glyph>
     */
    private function sortMarks(array $glyphs): array
    {
        $class = static fn (Glyph $glyph): int => IndicTable::COMBINING[$glyph->character] ?? 0;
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
            $has('pstf'), $has('pref') => Syllables::POST_BASE,
            default => Syllables::BASE,
        };
    }

    private function ligates(string $feature, int ...$glyphs): bool
    {
        $key = $feature.' '.implode(' ', $glyphs);
        if (count($this->ligates) > self::CACHE_MAX) {
            $this->ligates = [];
        }

        // Malayalam fonts may look at the surroundings whichever specification they follow.
        $alone = !$this->plan->isOldIndic && $this->script !== IndicScript::Malayalam;

        return $this->ligates[$key] ??= $this->substitution->wouldLigate($this->plan->stage($feature), array_values($glyphs), $alone);
    }

    private function insertDottedCircles(Buffer $buffer): void
    {
        $circle = $this->font->glyph(Characters::DOTTED_CIRCLE);
        if ($circle === 0) {
            return;
        }
        $glyphs = [];
        foreach ($this->syllables($buffer) as [$start, $end]) {
            $first = $buffer->glyphs[$start];
            // A reph that is a character stays in front.
            $at = $first->syllableType !== Syllables::BROKEN ? $end : ($first->category === Syllables::REPHA ? $start + 1 : $start);
            for ($i = $start; $i < $at; $i++) {
                $glyphs[] = $buffer->glyphs[$i];
            }
            if ($first->syllableType === Syllables::BROKEN) {
                $added = new Glyph(Characters::DOTTED_CIRCLE, 0, $first->cluster);
                $added->gid = $circle;
                $added->syllable = $first->syllable;
                $added->syllableType = $first->syllableType;
                $added->category = Syllables::DOTTED_CIRCLE;
                $added->position = Syllables::LAST;
                $glyphs[] = $added;
            }
            for (; $i < $end; $i++) {
                $glyphs[] = $buffer->glyphs[$i];
            }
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

    private function isLigature(Glyph $glyph): bool
    {
        return $glyph->ligated && !$glyph->multiplied;
    }

    private function isMatra(Glyph $glyph): bool
    {
        return $this->is($glyph, Syllables::MATRA, Syllables::LATE_MATRA);
    }

    private function isJoiner(Glyph $glyph): bool
    {
        return $this->is($glyph, Syllables::ZWJ, Syllables::ZWNJ);
    }

    private function arrange(Buffer $buffer, int $start, int $end): void
    {
        if ($this->script === IndicScript::Kannada && $end - $start > 2 && $this->startsWithExplicitReph($buffer->glyphs, $start)) {
            // In older texts this order asks for a ra that does not become a reph.
            $buffer->mergeClusters($start + 1, $start + 3);
            $buffer->move($start + 2, $start + 1);
        }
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
            } elseif (in_array($glyphs[$i]->category, self::MATRAS, true)) {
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
        $limit = $this->lengthOfReph($glyphs);
        $hasReph = $limit > 0;
        if ($hasReph) {
            $base = 0;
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

        // Without another consonant there is no reph, unless a joiner asks for it.
        return [$base, $hasReph && ($base !== 0 || $limit > 2)];
    }

    /**
     * The number of glyphs at the start that become a reph, if a base follows.
     *
     * @param list<Glyph> $glyphs
     */
    private function lengthOfReph(array $glyphs): int
    {
        $length = $glyphs[0]->category === Syllables::REPHA ? 1 : 0;
        if ($length === 0 && isset($this->plan->masks['rphf']) && count($glyphs) >= 3) {
            [$ra, $halant, $next] = $glyphs;
            $isReph = $this->script->hasExplicitReph()
                ? $next->category === Syllables::ZWJ
                    && ($this->ligates('rphf', $ra->gid, $halant->gid) || $this->ligates('rphf', $ra->gid, $halant->gid, $next->gid))
                : !$this->isJoiner($next) && $this->ligates('rphf', $ra->gid, $halant->gid);
            $length = $isReph ? 2 : 0;
        }
        while ($length > 0 && isset($glyphs[$length]) && $this->isJoiner($glyphs[$length])) {
            $length++;
        }

        return $length;
    }

    /** @param list<Glyph> $glyphs */
    private function startsWithExplicitReph(array $glyphs, int $start): bool
    {
        return $this->is($glyphs[$start], Syllables::RA) && $this->is($glyphs[$start + 1], Syllables::HALANT)
            && $this->is($glyphs[$start + 2], Syllables::ZWJ);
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
        // Kannada fonts want no second halant at the end.
        $stopsAtHalant = $this->script === IndicScript::Kannada;
        for ($i = $base + 1; $i < $count; $i++) {
            if ($glyphs[$i]->category !== Syllables::HALANT) {
                continue;
            }
            $stops = fn (Glyph $glyph): bool => $this->isConsonant($glyph) || ($stopsAtHalant && $glyph->category === Syllables::HALANT);
            for ($j = $count - 1; $j > $i && !$stops($glyphs[$j]); $j--);
            if ($j > $i && $glyphs[$j]->category !== Syllables::HALANT) {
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
            if (in_array($glyph->category, self::ATTACHED, true)) {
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
                if ($glyph->category === Syllables::LATE_MATRA && $i > 0 && $glyphs[$i - 1]->category === Syllables::MODIFIER) {
                    $glyphs[$i - 1]->position = $glyph->position;
                }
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
                if (in_array($glyphs[$from]->category, self::MATRAS, true) && $group !== []) {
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
        $before = $half | ($this->plan->isOldIndic || !$this->script->hasFormsBelowBeforeBase() ? 0 : $masks['blwf'] ?? 0);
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
        if ($this->plan->isOldIndic && $this->script === IndicScript::Devanagari) {
            $this->askForEyelashRa($buffer->glyphs, $start, $base);
        }
        if (isset($masks['pref'])) {
            $this->askForLeftForm($buffer->glyphs, $base, $end);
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

    /**
     * In fonts for the older specification a ra below a half letter takes the form it has below the base.
     *
     * @param list<Glyph> $glyphs
     */
    private function askForEyelashRa(array $glyphs, int $start, int $base): void
    {
        for ($i = $start; $i + 1 < $base; $i++) {
            if (
                $glyphs[$i]->category === Syllables::RA && $glyphs[$i + 1]->category === Syllables::HALANT
                && ($i + 2 === $base || $glyphs[$i + 2]->category !== Syllables::ZWJ)
            ) {
                $glyphs[$i]->mask |= $this->plan->masks['blwf'] ?? 0;
                $glyphs[$i + 1]->mask |= $this->plan->masks['blwf'] ?? 0;
            }
        }
    }

    /**
     * Some scripts write a ra after the base to the left of it.
     *
     * @param list<Glyph> $glyphs
     */
    private function askForLeftForm(array $glyphs, int $base, int $end): void
    {
        for ($i = $base + 1; $base + 2 < $end && $i + 1 < $end; $i++) {
            if ($this->ligates('pref', $glyphs[$i]->gid, $glyphs[$i + 1]->gid)) {
                $glyphs[$i]->mask |= $this->plan->masks['pref'];
                $glyphs[$i + 1]->mask |= $this->plan->masks['pref'];

                return;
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
        [$base, $hasLeftForm] = $this->findBaseAgain($glyphs, $start, $end);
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
        // A reph that is a character must move unless the font has joined it to something.
        $isReph = $this->isLigature($first) !== ($first->category === Syllables::REPHA);
        if ($start + 1 < $end && $first->position === Syllables::REPH && $isReph) {
            $to = $this->placeOfReph($glyphs, $start, $base, $end);
            $buffer->mergeClusters($start, $to + 1);
            $buffer->move($start, $to);
            if ($start < $base && $base <= $to) {
                $base--;
            }
        }
        if ($hasLeftForm) {
            $this->placeLeftForm($buffer, $start, $base, $end);
        }
    }

    /**
     * @param list<Glyph> $glyphs
     *
     * @return array{int, bool} Index of the base, and whether a form left of it may have been made
     */
    private function findBaseAgain(array $glyphs, int $start, int $end): array
    {
        $hasLeftForm = isset($this->plan->masks['pref']);
        for ($base = $start; $base < $end && $glyphs[$base]->position < Syllables::BASE; $base++);
        if ($base === $end) {
            return [$base, $hasLeftForm];
        }
        $left = $hasLeftForm ? $this->findLeftForm($glyphs, $base, $end) : null;
        if ($left !== null && !($glyphs[$left]->substituted && $this->isLigature($glyphs[$left]))) {
            // The font has no such form here, so that is where the base is.
            $hasLeftForm = false;
            for ($base = $left; $base < $end && $this->is($glyphs[$base], Syllables::HALANT); $base++);
            if ($base === $end) {
                return [$base, false];
            }
            $glyphs[$base]->position = Syllables::BASE;
        }
        if ($this->script === IndicScript::Malayalam) {
            $base = $this->skipUnformedBelow($glyphs, $base, $end);
        }

        return [$start < $base && $glyphs[$base]->position > Syllables::BASE ? $base - 1 : $base, $hasLeftForm];
    }

    /**
     * The first glyph after the base that was to become a form left of it.
     *
     * @param list<Glyph> $glyphs
     */
    private function findLeftForm(array $glyphs, int $base, int $end): ?int
    {
        for ($i = $base + 1; $i < $end; $i++) {
            if (($glyphs[$i]->mask & $this->plan->masks['pref']) !== 0) {
                return $i;
            }
        }

        return null;
    }

    /**
     * Consonants that did not take their form below the base are bases themselves.
     *
     * @param list<Glyph> $glyphs
     */
    private function skipUnformedBelow(array $glyphs, int $base, int $end): int
    {
        for ($i = $base + 1; $i < $end; $i++) {
            for (; $i < $end && $this->isJoiner($glyphs[$i]); $i++);
            if ($i === $end || !$this->is($glyphs[$i], Syllables::HALANT)) {
                break;
            }
            for ($i++; $i < $end && $this->isJoiner($glyphs[$i]); $i++);
            if ($i < $end && $this->isConsonant($glyphs[$i]) && $glyphs[$i]->position === Syllables::BELOW_BASE) {
                $base = $i;
                $glyphs[$base]->position = Syllables::BASE;
            }
        }

        return $base;
    }

    /** Moves matras on the left closer to the base, after the last halant that is still visible. */
    private function placeLeftMatras(Buffer $buffer, int $start, int $base, int $end): int
    {
        if ($start + 1 >= $end || $start >= $base) {
            return $base;
        }
        $glyphs = &$buffer->glyphs;
        $to = $base === $end ? $base - 2 : $base - 1;
        while ($this->script->hasHalfForms()) {
            while ($to > $start && !$this->isMatra($glyphs[$to]) && !$this->is($glyphs[$to], Syllables::HALANT)) {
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
     * The reph goes after a visible halant before the base, or else to the place it has in the script.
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
        $place = $this->script->rephPlace();
        if ($place !== Syllables::LAST && $base < $end) {
            $passes = $place === Syllables::AFTER_BASE
                ? static fn (int $position): bool => $position <= Syllables::AFTER_BASE
                : static fn (int $position): bool => !in_array($position, [Syllables::POST_BASE, Syllables::AFTER_POST, Syllables::MARKS], true);
            for ($to = $base; $to + 1 < $end && $passes($glyphs[$to + 1]->position); $to++);

            return $to;
        }
        for ($to = $end - 1; $to > $start && $glyphs[$to]->position === Syllables::MARKS; $to--);
        if ($this->is($glyphs[$to], Syllables::HALANT)) {
            // Before a halant on a matra, so that the reph and the matra can be joined.
            for ($i = $base + 1; $i < $to; $i++) {
                if (in_array($glyphs[$i]->category, self::MATRAS, true)) {
                    $to--;
                }
            }
        }

        return $to;
    }

    /** Moves a consonant's form left of the base there. */
    private function placeLeftForm(Buffer $buffer, int $start, int $base, int $end): void
    {
        $from = $this->findLeftForm($buffer->glyphs, $base, $end);
        if ($from === null || !$this->isLigature($buffer->glyphs[$from])) {
            return;
        }
        $to = $base;
        $isStop = fn (Glyph $glyph): bool => $this->isMatra($glyph) || $this->is($glyph, Syllables::HALANT);
        for (; $this->script->hasHalfForms() && $to > $start && !$isStop($buffer->glyphs[$to - 1]); $to--);
        if ($to > $start && $this->is($buffer->glyphs[$to - 1], Syllables::HALANT) && $this->isJoiner($buffer->glyphs[$to])) {
            $to++;
        }
        $buffer->mergeClusters($to, $from + 1);
        $buffer->move($from, $to);
    }
}
