<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

/**
 * Which lookups of a font apply to text in one script, in order.
 *
 * @internal
 */
final class ShapePlan
{
    /** The mask bit every glyph has */
    public const EVERYWHERE = 1;

    /** Feature flags: applies only where the shaper asks; ZWJ and ZWNJ count as glyphs; stays within a syllable */
    public const WHERE_ASKED = 1;

    public const MANUAL_JOINERS = 2;

    public const PER_SYLLABLE = 4;

    /** Only ZWJ counts as a glyph */
    public const MANUAL_ZWJ = 8;

    private const POSITIONING = [
        'abvm' => 0, 'blwm' => 0, 'mark' => self::MANUAL_JOINERS, 'mkmk' => self::MANUAL_JOINERS,
        'curs' => 0, 'dist' => 0, 'kern' => 0,
    ];

    /** For scripts whose letters need no reordering */
    private const SIMPLE = [
        ['rvrn' => 0],
        [
            'ltra' => 0, 'ltrm' => 0, 'locl' => 0, 'ccmp' => 0, 'rlig' => 0, 'calt' => 0, 'clig' => 0, 'liga' => 0,
            'rclt' => 0,
        ] + self::POSITIONING,
    ];

    private const JOINING_FORM = self::MANUAL_ZWJ | self::WHERE_ASKED;

    /** For Arabic; each joining form is its own stage, as in HarfBuzz */
    private const ARABIC = [
        ['rvrn' => 0],
        ['ltra' => 0, 'ltrm' => 0],
        ['ccmp' => self::MANUAL_ZWJ, 'locl' => self::MANUAL_ZWJ],
        ['isol' => self::JOINING_FORM],
        ['fina' => self::JOINING_FORM],
        ['medi' => self::JOINING_FORM],
        ['init' => self::JOINING_FORM],
        ['rlig' => self::MANUAL_ZWJ],
        ['calt' => self::MANUAL_ZWJ],
        ['rclt' => self::MANUAL_ZWJ, 'liga' => self::MANUAL_ZWJ, 'clig' => self::MANUAL_ZWJ, 'mset' => self::MANUAL_ZWJ] + self::POSITIONING,
    ];

    private const EVERY_SYLLABLE = self::MANUAL_JOINERS | self::PER_SYLLABLE;

    private const SOME_SYLLABLES = self::EVERY_SYLLABLE | self::WHERE_ASKED;

    /** For Indic scripts; IndicShaper rearranges syllables before stage 2 and before the last */
    private const INDIC = [
        ['rvrn' => 0, 'ltra' => 0, 'ltrm' => 0],
        ['locl' => self::PER_SYLLABLE, 'ccmp' => self::PER_SYLLABLE],
        ['nukt' => self::EVERY_SYLLABLE],
        ['akhn' => self::EVERY_SYLLABLE],
        ['rphf' => self::SOME_SYLLABLES],
        ['rkrf' => self::EVERY_SYLLABLE],
        ['pref' => self::SOME_SYLLABLES],
        ['blwf' => self::SOME_SYLLABLES],
        ['abvf' => self::SOME_SYLLABLES],
        ['half' => self::SOME_SYLLABLES],
        ['pstf' => self::SOME_SYLLABLES],
        ['vatu' => self::EVERY_SYLLABLE],
        ['cjct' => self::EVERY_SYLLABLE],
        [
            'init' => self::SOME_SYLLABLES, 'pres' => self::EVERY_SYLLABLE, 'abvs' => self::EVERY_SYLLABLE,
            'blws' => self::EVERY_SYLLABLE, 'psts' => self::EVERY_SYLLABLE, 'haln' => self::EVERY_SYLLABLE,
            'rlig' => 0, 'calt' => 0, 'clig' => 0, 'rclt' => 0,
        ] + self::POSITIONING,
    ];

    /** @var list<list<PlannedLookup>> */
    public array $substitutions = [];

    /** @var list<PlannedLookup> */
    public array $positioning = [];

    /** @var array<string, int> Mask bit of each feature the shaper turns on where needed, if the font has it */
    public array $masks = [];

    /** @var array<string, int> */
    private array $stageOf = [];

    /** Lookup steps per glyph that do not count against what the fonts of a document may use */
    public int $stepsPerGlyph = 128;

    /** Whether words can be shaped one by one, because the space between them matches nothing */
    public bool $wordsAreIndependent = false;

    private function __construct(public readonly bool $isIndic, public readonly bool $isOldIndic) {}

    /**
     * @param list<string> $tags   OpenType script tags, best first
     * @param bool         $indic  Whether the script needs the Indic shaper
     * @param bool         $arabic Whether it has joining forms
     * @param bool         $rtl    Whether it runs from right to left
     * @param list<string> $languages OpenType language system tags, best first
     */
    public static function create(LayoutTable $substitutions, LayoutTable $positioning, array $tags, bool $indic, bool $arabic = false, bool $rtl = false, array $languages = []): self
    {
        $script = $substitutions->script($tags);
        // A font that only has features for other scripts does not expect reordered text.
        $indic = $indic && !in_array($script, ['DFLT', 'latn'], true);
        $plan = new self($indic, $indic && !str_ends_with((string) $script, '2'));
        $stages = $indic ? self::INDIC : ($arabic ? self::ARABIC : self::SIMPLE);
        if ($rtl) {
            // The features for one direction come where those for the other are; mirrored
            // forms only where a character has no mirror image of its own.
            foreach ($stages as $stage => $tagsOfStage) {
                if (isset($tagsOfStage['ltra'])) {
                    unset($tagsOfStage['ltra'], $tagsOfStage['ltrm']);
                    $stages[$stage] = ['rtla' => 0, 'rtlm' => self::WHERE_ASKED] + $tagsOfStage;
                }
            }
        }
        $features = $script === null ? [] : $substitutions->features($script, $substitutions->language($script, $languages));
        $positionScript = $positioning->script($tags);
        $positionFeatures = $positionScript === null ? []
            : $positioning->features($positionScript, $positioning->language($positionScript, $languages));
        $bit = self::EVERYWHERE;
        foreach ($stages as $stage => $tagsOfStage) {
            foreach ($tagsOfStage as $tag => $flags) {
                $plan->stageOf[$tag] = $stage;
                if (($flags & self::WHERE_ASKED) !== 0 && (isset($features[$tag]) || isset($positionFeatures[$tag]))) {
                    $plan->masks[$tag] = $bit <<= 1;
                }
            }
        }
        foreach ($stages as $stage => $tagsOfStage) {
            $plan->substitutions[] = $plan->lookups($substitutions, $features, $tagsOfStage, $stage === 0);
        }
        $plan->positioning = $plan->lookups($positioning, $positionFeatures, array_merge(...$stages), true);
        if ($arabic) {
            // Nastaliq fonts have hundreds of lookups, and each is tried on every glyph.
            $lookups = count($plan->positioning) + array_sum(array_map(count(...), $plan->substitutions));
            $plan->stepsPerGlyph = min(1024, 128 + 4 * $lookups);
        }

        return $plan;
    }

    /** @return list<PlannedLookup> The lookups applied together with a feature */
    public function stage(string $feature): array
    {
        return $this->substitutions[$this->stageOf[$feature]];
    }

    /** Stops using the font's lookups, for a font that has proved to be hostile. */
    public function clear(): void
    {
        $this->substitutions = array_map(static fn (): array => [], $this->substitutions);
        $this->positioning = [];
    }

    /**
     * @param array<string, list<int>> $features
     * @param array<string, int>       $wanted
     *
     * @return list<PlannedLookup>
     */
    private function lookups(LayoutTable $table, array $features, array $wanted, bool $required): array
    {
        $planned = [];
        if ($required) {
            $wanted = ['required' => 0] + $wanted;
        }
        foreach ($wanted as $tag => $flags) {
            $mask = ($flags & self::WHERE_ASKED) !== 0 ? $this->masks[$tag] ?? 0 : self::EVERYWHERE;
            $skipJoiners = ($flags & self::MANUAL_JOINERS) === 0;
            $skipZwj = $skipJoiners && ($flags & self::MANUAL_ZWJ) === 0;
            $perSyllable = ($flags & self::PER_SYLLABLE) !== 0;
            foreach ($features[$tag] ?? [] as $index) {
                $lookup = $table->lookup($index);
                if ($lookup === null) {
                    continue;
                }
                $known = $planned[$index] ?? null;
                if ($known === null) {
                    $planned[$index] = new PlannedLookup($lookup, $mask, $skipJoiners, $skipZwj, $perSyllable);
                } else {
                    $known->mask |= $mask;
                    $known->skipZwnj = $known->skipZwnj && $skipJoiners;
                    $known->skipZwj = $known->skipZwj && $skipZwj;
                    $known->perSyllable = $known->perSyllable || $perSyllable;
                }
            }
        }
        ksort($planned);

        return array_values($planned);
    }
}
