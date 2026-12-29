<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Text\LineBreakOpportunities;

/** Marks where the lines of a block may wrap, as the `line-break` and `word-break` of its elements say. */
final class LineBreakStyles
{
    /**
     * @param string            $flat   The text of the pieces, images as U+FFFC and forced breaks as "\n"
     * @param list<InlinePiece> $pieces
     */
    public static function mark(string $flat, array $pieces): string
    {
        $styles = [];
        $at = 0;
        $current = ['auto', 'normal'];
        foreach ($pieces as $piece) {
            $length = match ($piece->kind) {
                InlinePieceKind::Text => strlen($piece->text),
                InlinePieceKind::Image => 3,
                InlinePieceKind::Break => 1,
                default => 0,
            };
            if ($length === 0) {
                continue;
            }
            $style = [$piece->box->style->lineBreak, $piece->box->style->wordBreak];
            if ($style !== $current) {
                $styles[] = [$at, ...$style];
                $current = $style;
            }
            $at += $length;
        }

        return LineBreakOpportunities::mark($flat, $styles);
    }
}
