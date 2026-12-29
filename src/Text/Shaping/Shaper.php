<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

use Papyrus\Text\Bidi\BidiData;
use Papyrus\Text\FontBudget;

/**
 * Turns text into positioned glyphs with the OpenType features of one font. It is for text with
 * an Indic script, Arabic or Hebrew in it, which other scripts, digits and punctuation may
 * surround, and for text of any script that is shown from right to left.
 *
 * The font is not trusted: a damaged table is ignored, and what its lookups may cost and how many
 * glyphs they may make is limited for all fonts that share a budget.
 */
final class Shaper
{
    /** What belongs to no script in particular */
    private const NEUTRAL = '(?>[^\p{L}'.self::INDIC.self::DIGITS.']|[\x{1CE9}-\x{1CF6}\x{1CFA}])';

    /** Arabic-Indic digits, which are of the Arabic script though they are not letters */
    private const DIGITS = '\x{0660}-\x{0669}\x{06F0}-\x{06F9}';

    /** Characters of Indic scripts, without the marks and full stops they share */
    private const INDIC = '\x{0900}-\x{0950}\x{0955}-\x{0963}\x{0966}-\x{0D7F}\x{A8E0}-\x{A8FF}';

    /** Characters of each script told apart, in ranges because what \p{Latin} means depends on the PCRE version */
    private const SCRIPTS = [
        'hebr' => '\x{0591}-\x{05F4}\x{FB1D}-\x{FB4F}',
        'arab' => '\x{0600}-\x{0604}\x{0606}-\x{060B}\x{060D}-\x{061A}\x{061C}-\x{061E}\x{0620}-\x{064A}'
            .'\x{0656}-\x{066F}\x{0671}-\x{06DC}\x{06DE}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08E1}\x{08E3}-\x{08FF}'
            .'\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFC}',
        'deva' => '\x{0900}-\x{0950}\x{0955}-\x{0963}\x{0966}-\x{097F}\x{A8E0}-\x{A8FF}',
        'beng' => '\x{0980}-\x{09FF}',
        'guru' => '\x{0A00}-\x{0A7F}',
        'gujr' => '\x{0A80}-\x{0AFF}',
        'orya' => '\x{0B00}-\x{0B7F}',
        'taml' => '\x{0B80}-\x{0BFF}',
        'telu' => '\x{0C00}-\x{0C7F}',
        'knda' => '\x{0C80}-\x{0CFF}',
        'mlym' => '\x{0D00}-\x{0D7F}',
        'latn' => 'A-Za-z\x{AA}\x{BA}\x{C0}-\x{02B8}\x{1D00}-\x{1D25}\x{1D2C}-\x{1D5C}\x{1D62}-\x{1D65}\x{1D6B}-\x{1D77}\x{1D79}-\x{1DBE}'
            .'\x{1E00}-\x{1EFF}\x{2C60}-\x{2C7F}\x{A722}-\x{A7FF}\x{FB00}-\x{FB06}\x{FF21}-\x{FF3A}\x{FF41}-\x{FF5A}',
        'grek' => '\x{0370}-\x{03FF}\x{1F00}-\x{1FFF}',
        'cyrl' => '\x{0400}-\x{052F}\x{1C80}-\x{1C8F}\x{2DE0}-\x{2DFF}\x{A640}-\x{A69F}',
    ];

    /** Scripts written from right to left */
    private const RIGHT_TO_LEFT = ['arab' => true, 'hebr' => true];

    /** Characters shaped together at most, to limit the memory it takes */
    private const MAX_PIECE = 4000;

    private const MAX_CACHED_GLYPHS = 50_000;

    /** What the dotted circles and split vowels of a short word may add */
    private const SMALL_SURPLUS = 8;

    private const STEPS_PER_GLYPH = 128;

    private const ARABIC_EFFORT = 5;

    /** Matches a stretch of one script. Neutral text joins the one before it, or the one after it at the start. */
    private static string $stretches = '';

    private readonly FontData $font;

    private readonly GlyphClasses $classes;

    private readonly GlyphSets $sets;

    private readonly Substitution $substitution;

    private readonly Positioning $positioning;

    private readonly LayoutTable $gsub;

    private readonly LayoutTable $gpos;

    /** @var array<string, ShapePlan> */
    private array $plans = [];

    /** @var array<string, IndicShaper> By script */
    private array $indic = [];

    /** @var array<string, list<ShapedGlyph>> Glyphs of words shaped before, by script and word */
    private array $words = [];

    /** @var array<string, int> Glyphs beyond the allowed number that each remembered word adds */
    private array $surplus = [];

    private int $cachedGlyphs = 0;

    private readonly FontBudget $budget;

    /** @param string $fontBytes A TrueType or OpenType font file */
    public function __construct(string $fontBytes, ?FontBudget $budget = null)
    {
        $this->budget = $budget ?? new FontBudget();
        $this->font = new FontData($fontBytes);
        $this->sets = new GlyphSets($this->font);
        $this->classes = new GlyphClasses($this->font, $this->sets);
        $this->gsub = new LayoutTable($this->font, $this->sets, false, $this->budget);
        $this->gpos = new LayoutTable($this->font, $this->sets, true, $this->budget);
        $this->substitution = new Substitution($this->font, $this->sets, $this->classes, $this->gsub);
        $this->positioning = new Positioning($this->font, $this->sets, $this->classes, $this->gpos);
    }

    /** Whether the text has letters or signs that need this shaper. */
    public static function handles(string $text): bool
    {
        // U+0590 to U+06FF, U+0750 to U+077F, U+08A0 to U+08FF, U+0900 to U+0963, U+0966 to U+0D7F,
        // U+A8E0 to U+A8FF, U+FB1D to U+FDFF and U+FE70 to U+FEFE
        return preg_match('/\xD6[\x90-\xBF]|[\xD7-\xDB][\x80-\xBF]|\xDD[\x90-\xBF]|\xE0(?>[\xA4\xA6-\xB5][\x80-\xBF]|\xA5[\x80-\xA3\xA6-\xBF]'
            .'|\xA2[\xA0-\xBF]|\xA3[\x80-\xBF])|\xEA\xA3[\xA0-\xBF]|\xEF(?>\xAC[\x9D-\xBF]|[\xAD-\xB7][\x80-\xBF]|\xB9[\xB0-\xBF]|\xBA[\x80-\xBF]|\xBB[\x80-\xBE])/', $text) === 1;
    }

    /**
     * The glyphs from left to right. Bytes that are not UTF-8 count as question marks.
     *
     * @param ?bool $rtl Whether the text, in logical order, runs from right to left; null to
     *                   go by the script it is in. Brackets are mirrored if it does.
     *
     * @return list<ShapedGlyph>
     */
    public function shape(string $text, ?bool $rtl = null): array
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = $this->repair($text);
        }
        $stretches = $this->stretches($text);
        // Digits alone read from left to right, whatever their script.
        $rtl ??= isset(self::RIGHT_TO_LEFT[$stretches[0][0] ?? '']) && preg_match('/\p{L}/u', $stretches[0][1]) === 1;
        $parts = [];
        $offset = 0;
        foreach ($stretches as [$script, $stretch]) {
            $plan = $this->plan($script);
            // Each script is shaped in its own direction, and neutral text in that of the whole.
            // As HarfBuzz: numbers without letters read from left to right in any script.
            $native = isset(self::RIGHT_TO_LEFT[$script])
                ? $rtl || preg_match('/\p{L}/u', $stretch) === 1 || preg_match('/\p{Nd}/u', $stretch) !== 1
                : $script === 'DFLT' && $rtl;
            $glyphs = [];
            foreach ($plan->wordsAreIndependent && $native === $rtl ? $this->words($stretch) : $this->pieces($stretch) as $word) {
                foreach ($this->shapeWord($plan, $script, $word, $rtl, $native) as $glyph) {
                    $glyphs[] = $offset === 0
                        ? $glyph
                        : new ShapedGlyph($glyph->gid, $glyph->advance, $glyph->xOffset, $glyph->yOffset, $offset + $glyph->cluster);
                }
                $offset += strlen($word);
            }
            if ($native) {
                $glyphs = array_reverse($glyphs);
            }
            $parts[] = $glyphs;
        }

        return array_merge(...($rtl ? array_reverse($parts) : $parts));
    }

    private function reverseClusters(Buffer $buffer): void
    {
        $glyphs = $buffer->glyphs;
        $reversed = [];
        for ($end = count($glyphs); $end > 0; $end = $start) {
            for ($start = $end - 1; $start > 0 && $glyphs[$start - 1]->cluster === $glyphs[$end - 1]->cluster; $start--);
            for ($i = $start; $i < $end; $i++) {
                $reversed[] = $glyphs[$i];
            }
        }
        $buffer->glyphs = $reversed;
    }

    private function repair(string $text): string
    {
        $valid = '[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|\xED[\x80-\x9F][\x80-\xBF]'
            .'|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}';

        return (string) preg_replace("~(?:$valid)(*SKIP)(*FAIL)|.~s", '?', $text);
    }

    /** @return list<array{string, string}> Script tag and text */
    private function stretches(string $text): array
    {
        if (self::$stretches === '') {
            [$neutral, $indic, $digits] = [self::NEUTRAL, self::INDIC, self::DIGITS];
            $patterns = [];
            foreach (self::SCRIPTS as $tag => $class) {
                $patterns[] = "(?=[\\p{L}$indic$digits])[$class](?>[$class]|$neutral)*+(*MARK:$tag)";
            }
            $other = '(?!['.implode('', self::SCRIPTS).'])\p{L}';
            $patterns[] = "$other(?>$other|$neutral)*+(*MARK:DFLT)";
            self::$stretches = "~\\G$neutral*+(?>".implode('|', $patterns).'|(*MARK:DFLT))~u';
        }
        // Marks with no letter anywhere still have their script.
        if (preg_match('/\p{L}/u', $text) !== 1 && preg_match('/([\x{0591}-\x{05C7}])|[\x{064B}-\x{065F}\x{0670}]/u', $text, $mark) === 1) {
            return [[isset($mark[1]) ? 'hebr' : 'arab', $text]];
        }
        $found = [];
        for ($offset = 0, $length = strlen($text); $offset < $length; $offset += strlen($match[0])) {
            if (preg_match(self::$stretches, $text, $match, 0, $offset) !== 1 || $match[0] === '') {
                $found[] = ['DFLT', substr($text, $offset)];
                break;
            }
            $found[] = [(string) ($match['MARK'] ?? 'DFLT'), $match[0]];
        }

        return $found;
    }

    /** @return list<string> Words and the spaces between them; a space keeps a mark that follows it */
    private function words(string $text): array
    {
        if (!str_contains($text, ' ')) {
            return $this->pieces($text);
        }
        $words = preg_split('/(?<! )(?= )|(?<= )(?![ \p{M}\p{Cf}\x{0B53}\x{0B54}])/u', $text, -1, PREG_SPLIT_NO_EMPTY);

        return $words === false ? [$text] : array_merge(...array_map($this->pieces(...), $words));
    }

    /** @return list<string> The text, cut up if it is too long to shape in one go */
    private function pieces(string $text): array
    {
        if (strlen($text) <= self::MAX_PIECE) {
            return [$text];
        }
        $size = self::MAX_PIECE;
        preg_match_all("~.{1,$size}\\z|.{0,$size} |.{1,$size}(?![\\p{M}\\p{Cf}])|.{1,$size}~su", $text, $pieces);

        return $pieces[0];
    }

    private function plan(string $script): ShapePlan
    {
        if (!isset($this->plans[$script])) {
            $indic = IndicScript::tryFrom($script);
            $tags = $indic?->tags() ?? ($script === 'DFLT' ? [] : [$script]);
            $plan = ShapePlan::create($this->gsub, $this->gpos, $tags, $indic !== null);
            $plan->wordsAreIndependent = SpaceCheck::wordsAreIndependent($plan, $this->font, $this->sets, $this->classes, $this->budget);
            $this->plans[$script] = $plan;
        }

        return $this->plans[$script];
    }

    /** @return list<ShapedGlyph> With clusters counted from the start of the word */
    private function shapeWord(ShapePlan $plan, string $script, string $word, bool $mirrored, bool $backward): array
    {
        $key = $script.($mirrored ? '<' : '').($backward ? '<' : '').$word;
        if (isset($this->words[$key])) {
            $surplus = $this->surplus[$key] ?? 0;
            // A repeated word takes as much memory as a new one. One that was multiplied while
            // that was still allowed is shaped again once it is not.
            if ($surplus <= self::SMALL_SURPLUS || $this->budget->glyphs >= 0) {
                $this->budget->glyphs -= $surplus;

                return $this->words[$key];
            }
        }
        $mayMultiply = $this->budget->glyphs >= 0;
        $glyphs = $this->shapeAnew($plan, $script, $word, $mirrored, $backward);
        $length = mb_strlen($word, 'UTF-8');
        // Arabic fonts take letters apart into their skeletons and dots, Nastaliq ones further.
        $surplus = count($glyphs) - ($script === 'arab' ? 3 * $length : $length + ($length >> 2));
        if ($surplus > 0) {
            $this->budget->glyphs -= $surplus;
        }
        // Long words count for their text too, which a font may turn into no glyphs at all.
        $size = 1 + count($glyphs) + (strlen($word) >> 6);
        $this->cachedGlyphs += $size;
        if ($this->cachedGlyphs > self::MAX_CACHED_GLYPHS) {
            $this->words = $this->surplus = [];
            $this->cachedGlyphs = $size;
        }
        // Shaping it again would not make a word shorter that was not multiplied.
        if ($surplus > 0 && $mayMultiply) {
            $this->surplus[$key] = $surplus;
        } else {
            unset($this->surplus[$key]);
        }

        return $this->words[$key] = $glyphs;
    }

    /** @return list<ShapedGlyph> */
    private function shapeAnew(ShapePlan $plan, string $script, string $text, bool $mirrored, bool $backward): array
    {
        // Once an allowance is used up, a word gets no more than real fonts need of it.
        // Nastaliq fonts step through long chains of contexts to place each letter.
        $effort = $script === 'arab' ? self::ARABIC_EFFORT : 1;
        $buffer = new Buffer($this->characters($text), $this->budget->glyphs >= 0, $this->budget->steps >= 0, $effort);
        if (isset(self::RIGHT_TO_LEFT[$script])) {
            ArabicShaper::normalize($buffer, $this->font);
        }
        if ($mirrored) {
            foreach ($buffer->glyphs as $glyph) {
                $mirror = BidiData::MIRRORS[$glyph->character] ?? 0;
                if ($mirror !== 0 && $this->font->glyph($mirror) !== 0) {
                    $glyph->character = $mirror;
                }
            }
        }
        // Text shown against the direction of its script is turned around first, cluster by cluster.
        if ($mirrored !== $backward) {
            $this->reverseClusters($buffer);
        }
        if ($script === 'arab') {
            ArabicShaper::join($buffer, $plan);
        }
        $this->positioning->rtl = $backward;
        $length = count($buffer->glyphs);
        $indic = null;
        if ($plan->isIndic) {
            $indic = $this->indic[$script] ??= new IndicShaper($this->font, $this->substitution, $plan, IndicScript::from($script));
            $indic->normalize($buffer);
        }
        foreach ($buffer->glyphs as $glyph) {
            $glyph->gid = $this->glyphFor($glyph->character);
            $glyph->properties = $this->classes->known()
                ? $this->classes->properties($glyph->gid)
                : (($glyph->flags & (Characters::NON_SPACING | Characters::IGNORABLE)) === Characters::NON_SPACING ? Glyph::MARK : Glyph::BASE);
        }
        $last = count($plan->substitutions) - 1;
        foreach ($plan->substitutions as $stage => $lookups) {
            if ($indic !== null) {
                match ($stage) {
                    1 => $indic->findSyllables($buffer),
                    2 => $indic->reorderInitially($buffer),
                    $last => $indic->reorderFinally($buffer),
                    default => null,
                };
            }
            foreach ($lookups as $lookup) {
                $this->substitution->apply($lookup, $buffer);
            }
        }
        $this->position($plan, $buffer);
        $used = $buffer->stepsUsed();
        $earned = $effort * self::STEPS_PER_GLYPH * $length;
        $this->budget->steps += $earned - $used;
        // Another font may have used up the allowance, so only one that needs more than usual stops.
        if ($this->budget->steps < 0 && $used > $earned) {
            foreach ($this->plans as $known) {
                $known->clear();
            }
        }

        return $this->finish($buffer);
    }

    /** @return list<Glyph> */
    private function characters(string $text): array
    {
        $glyphs = [];
        $offset = 0;
        $cluster = 0;
        foreach (mb_str_split($text, 1, 'UTF-8') as $character) {
            $code = mb_ord($character, 'UTF-8');
            $flags = Characters::flags($code);
            // Marks share the cluster of what they are on.
            if (($flags & Characters::MARK) === 0 && $code !== Characters::ZWJ) {
                $cluster = $offset;
            }
            $glyphs[] = new Glyph($code, $flags, $cluster);
            $offset += strlen($character);
        }

        return $glyphs;
    }

    private function glyphFor(int $character): int
    {
        $glyph = $this->font->glyph($character);
        if ($glyph === 0 && (Characters::flags($character) & Characters::SPACE) !== 0) {
            return $this->font->glyph(0x20);
        }

        // A non-breaking hyphen is a hyphen.
        return $glyph === 0 && $character === 0x2011 ? $this->font->glyph(0x2010) : $glyph;
    }

    private function position(ShapePlan $plan, Buffer $buffer): void
    {
        foreach ($buffer->glyphs as $glyph) {
            $glyph->advance = $this->font->advance($glyph->gid);
            if (($glyph->flags & Characters::SPACE) !== 0 && !$glyph->ligated && $this->font->glyph($glyph->character) === 0) {
                $glyph->advance = Characters::spaceWidth($glyph->character, $glyph->advance, $this->font->unitsPerEm);
            }
        }
        foreach ($plan->positioning as $lookup) {
            $this->positioning->apply($lookup, $buffer);
        }
        foreach ($buffer->glyphs as $glyph) {
            if (!$plan->isIndic && ($glyph->properties & Glyph::MARK) !== 0) {
                $glyph->advance = 0;
            }
            if ($glyph->isIgnorable()) {
                $glyph->advance = $glyph->xOffset = 0;
            }
        }
        $this->positioning->resolveAttachments($buffer);
    }

    /** @return list<ShapedGlyph> */
    private function finish(Buffer $buffer): array
    {
        $space = $this->font->glyph(0x20);
        if ($space === 0) {
            for ($i = count($buffer->glyphs) - 1; $i >= 0; $i--) {
                if ($buffer->glyphs[$i]->isIgnorable()) {
                    $buffer->delete($i);
                }
            }
        }
        $shaped = [];
        foreach ($buffer->glyphs as $glyph) {
            $gid = $glyph->isIgnorable() ? $space : $glyph->gid;
            $shaped[] = new ShapedGlyph(
                $gid < $this->font->glyphCount ? $gid : 0,
                $glyph->advance,
                $glyph->xOffset,
                $glyph->yOffset,
                $glyph->cluster,
            );
        }

        return $shaped;
    }
}
