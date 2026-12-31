<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Paint\BarcodePainter;
use Papyrus\Budget;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;
use Papyrus\Text\Clusters;

/**
 * Flattens a block's inline boxes into pieces, applying white-space and text-transform.
 * Text pieces are not yet split into words or measured.
 */
final class InlineCollector
{
    private const int TAB_SIZE = 8;

    /** Characters looked at on either side of an element's edge */
    private const int CLUSTER_MAX = 16;

    /**
     * East Asian wide characters that are not Hangul: a source line end between two is no space,
     * and a justified line may widen the gap after one.
     */
    public const string WIDE = '[\x{2E80}-\x{312F}\x{3190}-\x{A4CF}\x{F900}-\x{FAFF}\x{FE10}-\x{FE6F}\x{FF00}-\x{FF9F}\x{FFE0}-\x{FFE6}\x{20000}-\x{3FFFD}]';

    /** @var list<InlinePiece> */
    private array $pieces = [];

    /** The next collapsible space is dropped */
    private bool $collapsed = true;

    /** Characters since the last forced break, for tab stops */
    private int $column = 0;

    /** The end of the previous text, for capitalize */
    private string $previous = '';

    /** @param bool $measuring  The block's width is not known yet: percentages count as auto */
    private function __construct(private readonly float $width, private readonly bool $measuring = false, private readonly ?Atomics $atomics = null)
    {
    }

    /** @return list<InlinePiece> */
    public static function collect(Box $block, ?float $width, ?Atomics $atomics = null): array
    {
        $collector = new self($width ?? 0.0, $width === null, $atomics);
        foreach ($block->children as $child) {
            $collector->add($child);
        }

        return self::joinClusters($collector->pieces);
    }

    /**
     * A syllable or accented letter that goes on in the next element is drawn whole, in the style
     * of the element it starts in. Its parts could not join otherwise.
     *
     * @param  list<InlinePiece>  $pieces
     * @return list<InlinePiece>
     */
    private static function joinClusters(array $pieces): array
    {
        $previous = null;
        foreach ($pieces as $piece) {
            Budget::check();
            if ($piece->kind !== InlinePieceKind::Text) {
                $isPlainEdge = in_array($piece->kind, [InlinePieceKind::Open, InlinePieceKind::Close, InlinePieceKind::Float, InlinePieceKind::Place], true) && $piece->width === 0.0;
                $previous = $isPlainEdge ? $previous : null;

                continue;
            }
            if ($previous !== null && ($piece->text[0] ?? '') > "\x7F") {
                // Cut from the end in bytes first: the text may be very long.
                $end = mb_strcut($previous->text, max(0, strlen($previous->text) - 4 * self::CLUSTER_MAX), null, 'UTF-8');
                $tail = mb_substr($end, -self::CLUSTER_MAX, null, 'UTF-8');
                $end = 0;
                foreach (Clusters::split($tail.mb_substr($piece->text, 0, self::CLUSTER_MAX, 'UTF-8')) as $cluster) {
                    $end += strlen($cluster);
                    if ($end >= strlen($tail)) {
                        break;
                    }
                }
                $size = $end - strlen($tail);
                $previous->text .= substr($piece->text, 0, $size);
                $piece->text = substr($piece->text, $size);
            }
            $previous = $piece->text === '' ? $previous : $piece;
        }

        return array_values(array_filter(
            $pieces,
            static fn (InlinePiece $piece): bool => $piece->kind !== InlinePieceKind::Text || $piece->text !== '',
        ));
    }

    private function add(Box $box): void
    {
        Budget::check();
        match ($box->kind) {
            BoxKind::Text => $this->text($box),
            BoxKind::LineBreak => $this->forceBreak($box),
            BoxKind::Image => $this->image($box),
            BoxKind::Float => $this->pieces[] = new InlinePiece(InlinePieceKind::Float, $box),
            BoxKind::Positioned => $this->pieces[] = new InlinePiece(InlinePieceKind::Place, $box),
            BoxKind::Atomic => $this->atomic($box),
            default => $this->inline($box),
        };
    }

    private function inline(Box $box): void
    {
        $style = $box->style;
        $left = [$style->marginLeft?->resolve($this->width) ?? 0.0, $style->borderLeftWidth + $style->paddingLeft->resolve($this->width)];
        $right = [$style->marginRight?->resolve($this->width) ?? 0.0, $style->borderRightWidth + $style->paddingRight->resolve($this->width)];
        // An element starts on the right when it runs from right to left.
        [[$margin, $edge], [$endMargin, $endEdge]] = $style->direction === 'rtl' ? [$right, $left] : [$left, $right];
        $this->pieces[] = new InlinePiece(InlinePieceKind::Open, $box, width: $margin + $edge, before: $margin);
        foreach ($box->children as $child) {
            $this->add($child);
        }
        $this->pieces[] = new InlinePiece(InlinePieceKind::Close, $box, width: $endEdge + $endMargin, after: $endMargin);
    }

    private function forceBreak(Box $box): void
    {
        $this->pieces[] = new InlinePiece(InlinePieceKind::Break, $box);
        $this->collapsed = true;
        $this->column = 0;
        $this->previous = '';
    }

    private function text(Box $box): void
    {
        $mode = $box->style->whiteSpace;
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0E-\x1F\x7F]/', '', mb_scrub($box->text, 'UTF-8'));
        $text = str_replace(["\r\n", "\r", "\u{FFFC}"], ["\n", "\n", "\u{FFFD}"], $text);
        $lines = in_array($mode, ['pre', 'pre-wrap', 'pre-line'], true) ? explode("\n", $text) : [$text];
        foreach ($lines as $i => $line) {
            if ($i > 0) {
                $this->forceBreak($box);
            }
            if ($mode === 'pre' || $mode === 'pre-wrap') {
                $line = $this->expandTabs(str_replace("\f", ' ', $line));
                $this->collapsed = $this->collapsed && $line === '';
            } else {
                // CSS Text 3, 4.1.2: Chinese and Japanese are written without spaces.
                if ($mode !== 'pre-line' && str_contains($line, "\n")) {
                    // Possessive, as a long run of spaces would otherwise reach PCRE's limit.
                    $line = preg_replace('/(?<='.self::WIDE.')[ \t\f]*+\n[ \t\n\f]*+(?='.self::WIDE.')/u', '', $line) ?? $line;
                }
                $line = preg_replace('/[ \t\n\f]++/', ' ', $line) ?? $line;
                if ($this->collapsed && str_starts_with($line, ' ')) {
                    $line = substr($line, 1);
                }
                if ($line !== '') {
                    $this->collapsed = str_ends_with($line, ' ');
                }
            }
            if ($line !== '') {
                $this->pieces[] = new InlinePiece(InlinePieceKind::Text, $box, $this->transform($line, $box->style));
            }
        }
    }

    private function expandTabs(string $line): string
    {
        $parts = explode("\t", $line);
        $result = '';
        foreach ($parts as $i => $part) {
            if ($i > 0) {
                $spaces = self::TAB_SIZE - $this->column % self::TAB_SIZE;
                $result .= str_repeat(' ', $spaces);
                $this->column += $spaces;
            }
            $result .= $part;
            $this->column += mb_strlen($part, 'UTF-8');
        }

        return $result;
    }

    private function transform(string $text, ComputedStyle $style): string
    {
        $result = match ($style->textTransform) {
            'uppercase' => mb_strtoupper($text, 'UTF-8'),
            'lowercase' => mb_strtolower($text, 'UTF-8'),
            'capitalize' => $this->capitalize($text),
            default => $text,
        };
        $this->previous = mb_substr($this->previous.mb_substr($result, -2, null, 'UTF-8'), -2, null, 'UTF-8');

        return $result;
    }

    private function capitalize(string $text): string
    {
        $result = preg_replace_callback(
            '/(?<![\p{L}\p{M}\p{N}])(?<![\p{L}\p{N}][\'’])\p{L}/u',
            static fn (array $match): string => mb_convert_case($match[0], MB_CASE_TITLE, 'UTF-8'),
            $this->previous.$text,
        ) ?? $this->previous.$text;

        return mb_substr($result, mb_strlen($this->previous, 'UTF-8'), null, 'UTF-8');
    }

    private function image(Box $box): void
    {
        $style = $box->style;
        $base = $this->width;
        $edgesX = $style->borderLeftWidth + $style->borderRightWidth
            + $style->paddingLeft->resolve($base) + $style->paddingRight->resolve($base);
        $edgesY = $style->borderTopWidth + $style->borderBottomWidth
            + $style->paddingTop->resolve($base) + $style->paddingBottom->resolve($base);
        [$width, $height] = $this->imageSize($box, $edgesX, $edgesY);
        $left = $style->marginLeft?->resolve($base) ?? 0.0;
        $right = $style->marginRight?->resolve($base) ?? 0.0;
        $piece = new InlinePiece(
            InlinePieceKind::Image,
            $box,
            width: $left + $width + $edgesX + $right,
            before: $left,
            after: $right,
            height: $height + $edgesY,
            marginTop: $style->marginTop?->resolve($base) ?? 0.0,
            marginBottom: $style->marginBottom?->resolve($base) ?? 0.0,
        );
        $piece->flexible = $this->measuring && (($style->width->percent ?? 0.0) !== 0.0 || ($style->maxWidth->percent ?? 0.0) !== 0.0);
        $this->pieces[] = $piece;
        $this->collapsed = false;
        $this->previous = '';
    }

    private function atomic(Box $box): void
    {
        $inner = $box->children[0] ?? null;
        if ($inner === null || $this->atomics === null) {
            return;
        }
        $style = $inner->style;
        $base = $this->width;
        $left = $style->marginLeft?->resolve($base) ?? 0.0;
        $right = $style->marginRight?->resolve($base) ?? 0.0;
        if ($this->measuring) {
            // Percentages count as auto, so the width is not the one it will have.
            [$least, $most] = $this->atomics->widths($inner);
            $piece = new AtomicPiece(InlinePieceKind::Image, $box, width: $most);
            $piece->least = $least;
        } else {
            [$fragment, $baseline] = $this->atomics->layout($inner, $base);
            $piece = new AtomicPiece(
                InlinePieceKind::Image,
                $box,
                width: $left + $fragment->width + $right,
                before: $left,
                after: $right,
                height: $fragment->height,
                marginTop: $style->marginTop?->resolve($base) ?? 0.0,
                marginBottom: $style->marginBottom?->resolve($base) ?? 0.0,
            );
            $piece->fragment = $fragment;
            $piece->drop = $baseline === null ? null : $fragment->height - $baseline;
        }
        $this->pieces[] = $piece;
        $this->collapsed = false;
        $this->previous = '';
    }

    /**
     * Content size. Percentage heights count as auto.
     *
     * @return array{float, float}
     */
    private function imageSize(Box $box, float $edgesX, float $edgesY): array
    {
        $style = $box->style;
        if ($box->barcode !== null) {
            [$naturalWidth, $naturalHeight] = [$box->barcode->naturalWidth, $box->barcode->naturalHeight];
            if ($box->barcodeText) {
                $naturalHeight += BarcodePainter::TEXT_LINE * $style->fontSize;
            }
        } else {
            $naturalWidth = (float) ($box->image->width ?? 0);
            $naturalHeight = (float) ($box->image->height ?? 0);
        }
        $ratio = $naturalWidth > 0 && $naturalHeight > 0 ? $naturalHeight / $naturalWidth : null;

        $content = fn (float $size, float $edges): float => max(0.0, $style->borderBox ? $size - $edges : $size);
        $width = fn (?Length $length): ?float => $length === null || ($this->measuring && $length->percent !== 0.0) ? null : $content($length->resolve($this->width), $edgesX);
        $height = fn (?Length $length): ?float => $length === null || $length->percent !== 0.0 ? null : $content($length->px, $edgesY);

        $setWidth = $width($style->width);
        $setHeight = $height($style->height);
        if ($setWidth === null && $setHeight === null && $ratio !== null) {
            return $this->constrain(
                $naturalWidth,
                $naturalHeight,
                $width($style->minWidth) ?? 0.0,
                $height($style->minHeight) ?? 0.0,
                $width($style->maxWidth) ?? INF,
                $height($style->maxHeight) ?? INF,
            );
        }
        $w = $setWidth ?? ($setHeight !== null && $ratio !== null ? $setHeight / $ratio : $naturalWidth);
        $h = $setHeight ?? ($setWidth !== null && $ratio !== null ? $setWidth * $ratio : $naturalHeight);

        // Maximum first, so that a larger minimum wins.
        foreach ([[$width($style->maxWidth), $height($style->maxHeight), false], [$width($style->minWidth), $height($style->minHeight), true]] as [$limitWidth, $limitHeight, $isMinimum]) {
            if ($limitWidth !== null && ($isMinimum ? $w < $limitWidth : $w > $limitWidth)) {
                $w = $limitWidth;
                $h = $setHeight === null && $ratio !== null ? $w * $ratio : $h;
            }
            if ($limitHeight !== null && ($isMinimum ? $h < $limitHeight : $h > $limitHeight)) {
                $h = $limitHeight;
                $w = $setWidth === null && $ratio !== null ? $h / $ratio : $w;
            }
        }

        return [$w, $h];
    }

    /**
     * The table of CSS 2.2 section 10.4, for an image whose width and height are both auto:
     * the ratio is kept as far as the minimum and maximum sizes allow.
     *
     * @return array{float, float}
     */
    private function constrain(float $w, float $h, float $minW, float $minH, float $maxW, float $maxH): array
    {
        $maxW = max($minW, $maxW);
        $maxH = max($minH, $maxH);
        $wide = $w > $maxW;
        $narrow = $w < $minW;
        $tall = $h > $maxH;
        $short = $h < $minH;

        return match (true) {
            $wide && $tall => $maxW / $w <= $maxH / $h
                ? [$maxW, max($minH, $maxW * $h / $w)]
                : [max($minW, $maxH * $w / $h), $maxH],
            $narrow && $short => $minW / $w <= $minH / $h
                ? [min($maxW, $minH * $w / $h), $minH]
                : [$minW, min($maxH, $minW * $h / $w)],
            $narrow && $tall => [$minW, $maxH],
            $wide && $short => [$maxW, $minH],
            $wide => [$maxW, max($maxW * $h / $w, $minH)],
            $narrow => [$minW, min($minW * $h / $w, $maxH)],
            $tall => [max($maxH * $w / $h, $minW), $maxH],
            $short => [min($minH * $w / $h, $maxW), $minH],
            default => [$w, $h],
        };
    }
}
