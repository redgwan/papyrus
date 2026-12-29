<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

use Papyrus\Text\FontBudget;

/**
 * The scripts, features and lookups of a GSUB or GPOS table.
 *
 * @internal
 */
final class LayoutTable
{
    private const MAX_SCRIPTS = 500;

    private const MAX_FEATURES = 500;

    private const MAX_LOOKUPS_PER_FEATURE = 1000;

    private const MAX_SUBTABLES = 2000;

    private const MAX_SUBTABLES_IN_ALL = 100_000;

    private const CACHE_MAX = 200_000;

    /** Scripts to try when a font has none of those asked for */
    private const FALLBACK_SCRIPTS = ['DFLT', 'dflt', 'latn'];

    private readonly int $start;

    private readonly int $extensionType;

    /** @var array<int, Lookup|null> */
    private array $lookups = [];

    private int $cached = 0;

    private int $subtablesRead = 0;

    public function __construct(
        private readonly FontData $font,
        private readonly GlyphSets $sets,
        public readonly bool $positions,
        private readonly FontBudget $budget = new FontBudget(),
    ) {
        $start = $font->table($positions ? 'GPOS' : 'GSUB');
        $this->start = $start !== 0 && $font->u16($start) === 1 ? $start : 0;
        $this->extensionType = $positions ? 9 : 7;
    }

    /**
     * The first of the scripts the table has.
     *
     * @param list<string> $tags
     */
    public function script(array $tags): ?string
    {
        foreach ([...$tags, ...self::FALLBACK_SCRIPTS] as $tag) {
            if ($this->findScript($tag) !== 0) {
                return $tag;
            }
        }

        return null;
    }

    /**
     * The first of the languages that the script has features of its own for.
     *
     * @param list<string> $tags
     */
    public function language(string $script, array $tags): ?string
    {
        $table = $this->findScript($script);
        foreach ($tags as $tag) {
            if ($table !== 0 && $this->findLanguage($table, $tag) !== 0) {
                return $tag;
            }
        }

        return null;
    }

    /**
     * The lookups of each feature of a script's default language, or of another. The one every
     * text in the script requires is listed under "required" too.
     *
     * @return array<string, list<int>>
     */
    public function features(string $script, ?string $tag = null): array
    {
        $table = $this->findScript($script);
        // A font may list a language system for "no language in particular".
        $language = $tag === null ? 0 : $this->findLanguage($table, $tag);
        $language = $language ?: $this->findLanguage($table, 'dflt') ?: $this->font->follow($table, $table);
        $features = $this->font->follow($this->start, $this->start + 6);
        if ($language === 0 || $features === 0) {
            return [];
        }
        $found = [];
        $available = $this->font->u16($features);
        $required = $this->font->u16($language + 2);
        if ($required < $available) {
            $found['required'] = $this->feature($features, $required)[1];
        }
        $count = min($this->font->u16($language + 4), self::MAX_FEATURES);
        for ($i = 0; $i < $count; $i++) {
            $index = $this->font->u16($language + 6 + $i * 2);
            // Only the first feature with a tag counts, so the others need not be read.
            if ($index < $available && !isset($found[pack('N', $this->font->u32($features + 2 + $index * 6))])) {
                [$tag, $lookups] = $this->feature($features, $index);
                $found[$tag] = $lookups;
            }
        }

        return $found;
    }

    public function lookup(int $index): ?Lookup
    {
        if (!array_key_exists($index, $this->lookups)) {
            $this->lookups[$index] = $this->read($index);
        }

        return $this->lookups[$index];
    }

    /** @return list<array{int, int}> The subtables that can apply at a glyph, with its coverage index */
    public function starts(Lookup $lookup, int $glyph): array
    {
        if (isset($lookup->starts[$glyph])) {
            return $lookup->starts[$glyph];
        }
        $starts = [];
        foreach ($lookup->subtables as $offset) {
            $index = $this->sets->coverage($this->firstCoverage($lookup->type, $offset), $glyph);
            if ($index >= 0) {
                $starts[] = [$offset, $index];
            }
        }
        $this->cached += 1 + 8 * count($starts);
        if ($this->cached > self::CACHE_MAX) {
            foreach ($this->lookups as $other) {
                if ($other !== null) {
                    $other->starts = [];
                }
            }
            $this->cached = 0;
        }

        return $lookup->starts[$glyph] = $starts;
    }

    /** Offset of the coverage table for the first glyph a subtable matches. */
    private function firstCoverage(int $type, int $offset): int
    {
        $context = $this->positions ? 7 : 5;
        $at = $offset + 2;
        if ($this->font->u16($offset) === 3) {
            if ($type === $context) {
                $at = $offset + 6;
            } elseif ($type === $context + 1) {
                $before = $this->font->u16($offset + 2);
                if ($this->font->u16($offset + 4 + $before * 2) === 0) {
                    return 0;
                }
                $at = $offset + 6 + $before * 2;
            }
        }

        return $this->font->follow($offset, $at);
    }

    private function findLanguage(int $script, string $tag): int
    {
        if ($script === 0) {
            return 0;
        }
        $wanted = (int) hexdec(bin2hex($tag));
        $count = min($this->font->u16($script + 2), self::MAX_SCRIPTS);
        for ($i = 0; $i < $count; $i++) {
            if ($this->font->u32($script + 4 + $i * 6) === $wanted) {
                return $this->font->follow($script, $script + 8 + $i * 6);
            }
        }

        return 0;
    }

    private function findScript(string $tag): int
    {
        $list = $this->start === 0 ? 0 : $this->font->follow($this->start, $this->start + 4);
        if ($list === 0) {
            return 0;
        }
        $wanted = (int) hexdec(bin2hex($tag));
        $count = min($this->font->u16($list), self::MAX_SCRIPTS);
        for ($i = 0; $i < $count; $i++) {
            if ($this->font->u32($list + 2 + $i * 6) === $wanted) {
                return $this->font->follow($list, $list + 6 + $i * 6);
            }
        }

        return 0;
    }

    /** @return array{string, list<int>} */
    private function feature(int $features, int $index): array
    {
        $record = $features + 2 + $index * 6;
        $feature = $this->font->follow($features, $record + 4);
        $lookups = [];
        if ($feature !== 0) {
            $count = max(0, min($this->font->u16($feature + 2), self::MAX_LOOKUPS_PER_FEATURE, $this->budget->reads));
            $this->budget->reads -= $count;
            for ($i = 0; $i < $count; $i++) {
                $lookups[] = $this->font->u16($feature + 4 + $i * 2);
            }
        }

        return [pack('N', $this->font->u32($record)), $lookups];
    }

    private function read(int $index): ?Lookup
    {
        $list = $this->start === 0 ? 0 : $this->font->follow($this->start, $this->start + 8);
        if ($list === 0 || $index >= $this->font->u16($list) || $this->subtablesRead > self::MAX_SUBTABLES_IN_ALL) {
            return null;
        }
        $lookup = $this->font->follow($list, $list + 2 + $index * 2);
        if ($lookup === 0) {
            return null;
        }
        $type = $this->font->u16($lookup);
        $flags = $this->font->u16($lookup + 2);
        $all = $this->font->u16($lookup + 4);
        $count = min($all, self::MAX_SUBTABLES);
        $this->subtablesRead += $count;
        $this->budget->reads -= 1 + $count;
        if ($this->budget->reads < 0) {
            return null;
        }
        $subtables = [];
        $extended = null;
        for ($i = 0; $i < $count; $i++) {
            $subtable = $this->font->follow($lookup, $lookup + 6 + $i * 2);
            if ($subtable === 0) {
                continue;
            }
            if ($type === $this->extensionType) {
                $extended ??= $this->font->u16($subtable + 2);
                $offset = $this->font->u32($subtable + 4);
                if ($this->font->u16($subtable) !== 1 || $this->font->u16($subtable + 2) !== $extended || $offset === 0) {
                    continue;
                }
                $subtable += $offset;
            }
            $subtables[] = $subtable;
        }
        $markSet = ($flags & Lookup::MARK_FILTERING_SET) !== 0 ? $this->font->u16($lookup + 6 + $all * 2) : 0;

        // An extension may not point at another extension.
        return $extended === $this->extensionType ? null : new Lookup($extended ?? $type, $flags, $markSet, $subtables);
    }
}
