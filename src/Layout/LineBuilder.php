<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Style\ComputedStyle;
use Papyrus\Text\FontProvider;

/** Breaks inline content into lines, filling each as far as it goes. Text stays in logical order until a line is composed. */
final class LineBuilder implements InlineLayout
{
    /** Absorbs rounding, so content that fits exactly stays on its line. */
    private const float EPSILON = 0.01;

    public function __construct(private readonly FontProvider $fonts)
    {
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

        foreach ($splitter->words(BidiParagraphs::apply(InlineCollector::collect($block, $width), $block), $block) as $word) {
            Budget::check();
            $fit = $word->fit();
            if ($hasContent && $fit > 0 && $used + $fit > $width + self::EPSILON) {
                $finish(true, true);
            }
            if (! $hasContent && $used + $fit > $width + self::EPSILON && $this->mayBreak($word)) {
                foreach ($splitter->breakWord($word, $width - $used, $width) as $i => $part) {
                    if ($i > 0) {
                        $finish(true, true);
                    }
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

    private function mayBreak(InlineWord $word): bool
    {
        return array_any(
            $word->pieces,
            static fn (InlinePiece $piece): bool => $piece->kind === InlinePieceKind::Text && $piece->box->style->breakWords && $piece->wraps(),
        );
    }
}
