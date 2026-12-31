<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Style\ComputedStyle;
use Papyrus\Text\FontProvider;
use Papyrus\Text\KernsAcrossSpaces;

/** Breaks inline content into lines, filling each as far as it goes. Text stays in logical order until a line is composed. */
final class LineBuilder implements InlineLayout
{
    /** Absorbs rounding, so content that fits exactly stays on its line. */
    private const float EPSILON = 0.01;

    /** Blocks measured with one TextMeasurer. Cells repeat each other's text, but its caches only grow. */
    private const int SHARED = 500;

    private ?TextMeasurer $shared = null;

    private int $uses = 0;

    private ?Atomics $atomics = null;

    public function __construct(private readonly FontProvider $fonts)
    {
    }

    /** Lays out inline-blocks with the caches of the render. Without it they have their own. */
    public function atomicsWith(Atomics $atomics): void
    {
        $this->atomics = $atomics;
    }

    private function atomics(): Atomics
    {
        return $this->atomics ??= new Atomics($this, new TableModels($this));
    }

    public function widths(Box $block, bool $breakWords): array
    {
        if ($this->shared === null || ++$this->uses % self::SHARED === 0) {
            $this->shared = new TextMeasurer($this->fonts);
        }
        $splitter = new WordSplitter($this->shared);
        $narrowest = $widest = 0.0;
        $line = max(0.0, $block->style->textIndent->px);
        $first = $line;
        $trailing = 0.0;
        $before = null;
        // Directions first, as for the lines themselves: they cut the text, and a line must not
        // come out wider when it is built than it was measured here.
        foreach ($splitter->words(BidiParagraphs::apply(InlineCollector::collect($block, null, $this->atomics()), $block), $block) as $word) {
            Budget::check();
            $needed = $word->fit();
            foreach ($word->pieces as $piece) {
                $needed -= $piece->flexible ? $piece->width : 0.0;
                $needed -= $piece instanceof AtomicPiece ? $piece->width - $piece->least : 0.0;
            }
            if ($breakWords && $needed > $narrowest && self::mayBreak($word)) {
                $needed = 0.0;
                foreach ($splitter->breakWord($word, 0.0, 0.0) as $part) {
                    $needed = max($needed, $part->fit());
                }
            }
            $narrowest = max($narrowest, $needed + $first);
            $first = 0.0;
            if ($before !== null && ($word->pieces[0]->level ?? 0) !== 0) {
                $line += self::kerning($this->shared, $before, $word);
            }
            $line += $word->width;
            $before = $word->forced ? null : $word;
            $trailing = $word->trailing;
            if ($word->forced) {
                $widest = max($widest, $line - $trailing);
                $line = $trailing = 0.0;
            }
        }

        return [$narrowest, max($narrowest, $widest, $line - $trailing)];
    }

    public function strutHeight(ComputedStyle $style): float
    {
        return $style->lineHeight ?? array_sum((new TextMeasurer($this->fonts))->metrics($style));
    }

    public function lines(Box $block, float $width): array
    {
        // Layout creates no reference cycles, and collector runs over a large box tree
        // would cost more than the layout itself.
        $collects = gc_enabled();
        gc_disable();
        try {
            return $this->build($block, $width);
        } finally {
            if ($collects) {
                gc_enable();
            }
        }
    }

    public function text(Box $block, float $width): InlineText
    {
        $pieces = BidiParagraphs::apply(InlineCollector::collect($block, $width, $this->atomics()), $block);

        return new InlineText($block, $width, $pieces, WordSplitter::marked($pieces));
    }

    public function steps(InlineText $text, ?InlinePosition $from = null): LineSteps
    {
        return new LineSteps($text, new TextMeasurer($this->fonts), $from);
    }

    /** @return list<Line> */
    private function build(Box $block, float $width): array
    {
        $measurer = new TextMeasurer($this->fonts);
        $splitter = new WordSplitter($measurer);
        $composer = new LineComposer($measurer, $block->style, $width);
        $indent = $block->style->textIndent->resolve($width);

        $lines = [];
        /** @var list<InlineWord> $words */
        $words = [];
        $used = $indent;
        $hasContent = false;
        $finish = function (bool $wrapped, bool $justify) use (&$lines, &$words, &$used, &$hasContent, $composer, $indent): void {
            $lines[] = $composer->compose($words, $lines === [] ? $indent : 0.0, $wrapped, $justify);
            $words = [];
            $used = 0.0;
            $hasContent = false;
        };
        $add = function (InlineWord $word) use (&$words, &$used, &$hasContent): void {
            $words[] = $word;
            $used += $word->width;
            $hasContent = $hasContent || $word->hasContent;
        };

        foreach ($splitter->words(BidiParagraphs::apply(InlineCollector::collect($block, $width, $this->atomics()), $block), $block) as $word) {
            Budget::check();
            $fit = $word->fit();
            // Only the fonts of right-to-left scripts do this, and their text is never at level 0.
            $kerning = $words === [] || ($word->pieces[0]->level ?? 0) === 0
                ? 0.0
                : self::kerning($measurer, $words[count($words) - 1], $word);
            if ($hasContent && $fit > 0 && $used + $kerning + $fit > $width + self::EPSILON) {
                $finish(true, true);
                $kerning = 0.0;
            }
            $used += $kerning;
            if (! $hasContent && $used + $fit > $width + self::EPSILON && self::mayBreak($word)) {
                $isFirst = true;
                foreach ($splitter->breakWord($word, $width - $used, $width) as $part) {
                    if (! $isFirst) {
                        $finish(true, true);
                    }
                    $isFirst = false;
                    $add($part);
                }
            } else {
                $add($word);
            }
            if ($word->forced) {
                $finish(false, false);
            }
        }
        if ($hasContent) {
            $finish(false, false);
        }

        return $lines;
    }

    /**
     * What a font adds or takes away between two words that are drawn as one run, which is
     * measured here as it will be drawn: with the space between them.
     */
    public static function kerning(TextMeasurer $measurer, InlineWord $before, InlineWord $after): float
    {
        // Asked of the new word alone first.
        $next = $after->pieces[0] ?? null;
        if ($next === null || $next->kind !== InlinePieceKind::Text || ! $next->font instanceof KernsAcrossSpaces
            || ! $next->font->kernsAcrossSpaces($next->text, $next->box->style->language)) {
            return 0.0;
        }
        $text = $space = '';
        $spaceWidth = 0.0;
        for ($i = count($before->pieces) - 1; $i >= 0; $i--) {
            $piece = $before->pieces[$i];
            if ($piece->box !== $next->box || $piece->font !== $next->font) {
                return 0.0;
            }
            if ($piece->kind === InlinePieceKind::Text) {
                $text = $piece->text;
                break;
            }
            if ($piece->kind !== InlinePieceKind::Space) {
                return 0.0;
            }
            $space = $piece->text.$space;
            $spaceWidth += $piece->width;
        }
        $style = $next->box->style;
        if ($text === '' || $space === '') {
            return 0.0;
        }

        return $measurer->width($text.$space.$next->text, $next->font, $style)
            - $measurer->width($text, $next->font, $style) - $spaceWidth - $next->width;
    }

    public static function mayBreak(InlineWord $word): bool
    {
        return array_any(
            $word->pieces,
            static fn (InlinePiece $piece): bool => $piece->kind === InlinePieceKind::Text && $piece->box->style->breakWords && $piece->wraps(),
        );
    }
}
