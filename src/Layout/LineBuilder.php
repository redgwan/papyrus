<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Style\ComputedStyle;
use Papyrus\Text\FontProvider;

/** Breaks inline content into lines, filling each as far as it goes. Text stays in logical order. */
final class LineBuilder implements InlineLayout
{
    /** Absorbs rounding, so content that fits exactly stays on its line. */
    private const float EPSILON = 0.01;

    /** Blocks measured with one TextMeasurer. Cells repeat each other's text, but its caches only grow. */
    private const int SHARED = 500;

    private ?TextMeasurer $shared = null;

    private int $uses = 0;

    public function __construct(private readonly FontProvider $fonts)
    {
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
        [$pieces] = BidiPieces::prepare(InlineCollector::collect($block, null), $block);
        foreach ($splitter->words($pieces, $block) as $word) {
            Budget::check();
            $needed = $word->fit();
            foreach ($word->pieces as $piece) {
                $needed -= $piece->flexible ? $piece->width : 0.0;
            }
            if ($breakWords && $needed > $narrowest && $this->mayBreak($word)) {
                $needed = 0.0;
                foreach ($splitter->breakWord($word, 0.0, 0.0) as $part) {
                    $needed = max($needed, $part->fit());
                }
            }
            $narrowest = max($narrowest, $needed + $first);
            $first = 0.0;
            $line += $word->width;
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

    /** @return list<Line> */
    private function build(Box $block, float $width): array
    {
        $measurer = new TextMeasurer($this->fonts);
        $splitter = new WordSplitter($measurer);
        [$pieces, $bidi] = BidiPieces::prepare(InlineCollector::collect($block, $width), $block);
        $composer = new LineComposer($measurer, $block->style, $width, $bidi);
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

        foreach ($splitter->words($pieces, $block) as $word) {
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
