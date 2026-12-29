<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

/** The OpenType language system tags that a BCP 47 language tag stands for, as HarfBuzz reads it. */
final class LanguageTags
{
    /** @return list<string> Best first; empty when the language has no tag of its own */
    public static function of(string $language): array
    {
        $parts = explode('-', strtolower($language));
        $primary = $parts[0];
        $second = $parts[1] ?? '';
        // An extended language subtag says more than the one it extends: "zh-yue".
        if (strlen($primary) === 2 && strlen($second) === 3 && ctype_alpha($second)) {
            $primary = $second;
        }
        $rest = array_slice($parts, 1);
        // Where a region or script changes the tag
        if ($primary === 'zh') {
            foreach (['hk' => ['ZHH '], 'mo' => ['ZHTM', 'ZHH '], 'tw' => ['ZHT '], 'hant' => ['ZHT '], 'hans' => ['ZHS ']] as $part => $tags) {
                if (in_array($part, $rest, true)) {
                    return $tags;
                }
            }
        }
        if ($primary === 'ro' && in_array('md', $rest, true)) {
            return ['MOL ', 'ROM '];
        }
        $known = LanguageData::TAGS[$primary] ?? null;
        if ($known !== null) {
            return $known === '' ? [] : str_split($known, 4);
        }

        return strlen($primary) === 3 && ctype_alpha($primary) ? [strtoupper($primary).' '] : [];
    }
}
