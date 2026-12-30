<?php

declare(strict_types=1);

namespace Papyrus\Svg;

use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Text\Bidi\Bidi;
use Papyrus\Text\Bidi\Unicode;
use Papyrus\Text\Font;
use Papyrus\Text\FontProvider;

/**
 * Places the text of a <text> element with its <tspan>s: one line for each absolute position,
 * anchored as a whole and drawn in the order the bidirectional algorithm gives.
 *
 * @internal
 */
final class TextLayout
{
    private const string RIGHT_TO_LEFT = '/[\x{0590}-\x{08FF}\x{200F}\x{202B}\x{202E}\x{2067}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFF}\x{10800}-\x{10FFF}\x{1E800}-\x{1EFFF}]/u';

    /** @var list<array{text: string, style: SvgStyle, x: float|null, y: float|null, dx: float, dy: float}> */
    private array $spans = [];

    private ?float $x = null;

    private ?float $y = null;

    private float $dx = 0.0;

    private float $dy = 0.0;

    private bool $space = true;

    /**
     * @param  array{float, float}  $viewport
     * @param  \Closure(Node, SvgStyle): SvgStyle  $style  Of a <tspan>, from its parent's
     * @param  \Closure(Node): void  $pass  Counts an element that draws nothing
     * @param  \Closure(int): void  $count  Takes characters from what may still be drawn
     */
    public function __construct(
        private readonly array $viewport,
        private readonly \Closure $style,
        private readonly \Closure $pass,
        private readonly \Closure $count,
        private readonly FontProvider $fonts,
        private readonly Warnings $warnings,
    ) {
    }

    /**
     * The pieces of text to draw, each with where its baseline starts.
     *
     * @return list<array{x: float, y: float, width: float, text: string, font: Font, rtl: bool, style: SvgStyle}>
     */
    public function place(Node $text, SvgStyle $style): array
    {
        $this->read($text, $style);
        // The space that a line of text ends in is not shown.
        for ($i = count($this->spans) - 1; $i >= 0 && ! $this->spans[$i]['style']->preserveSpace; $i--) {
            $this->spans[$i]['text'] = rtrim($this->spans[$i]['text'], ' ');
            if ($this->spans[$i]['text'] !== '') {
                break;
            }
        }
        $pieces = [];
        $x = $y = 0.0;
        $line = [];
        foreach ($this->spans as $span) {
            if ($line !== [] && ($span['x'] !== null || $span['y'] !== null)) {
                array_push($pieces, ...$this->line($line, $style, $x, $y));
                $line = [];
            }
            if ($line === []) {
                $x = $span['x'] ?? $x;
                $y = $span['y'] ?? $y;
            }
            $line[] = $span;
        }
        if ($line !== []) {
            array_push($pieces, ...$this->line($line, $style, $x, $y));
        }

        return $pieces;
    }

    private function read(Node $node, SvgStyle $style): void
    {
        foreach (['x', 'y', 'dx', 'dy'] as $name) {
            if (! isset($node->attributes[$name])) {
                continue;
            }
            $parts = preg_split('~[ \t\r\n\f,]++~', trim($node->attributes[$name]), 3, PREG_SPLIT_NO_EMPTY) ?: [];
            if (count($parts) > 1) {
                $this->warnings->add('SVG: text positions of single letters are not supported; the first value is used');
            }
            $value = Values::length($parts[0] ?? '', $this->viewport[$name === 'x' || $name === 'dx' ? 0 : 1], $style->fontSize);
            if ($value === null) {
                $this->warnings->add("SVG: ignored invalid value for \"$name\"");

                continue;
            }
            match ($name) {
                'x' => $this->x = $value,
                'y' => $this->y = $value,
                'dx' => $this->dx += $value,
                'dy' => $this->dy += $value,
            };
        }
        if (isset($node->attributes['rotate']) || isset($node->attributes['textLength'])) {
            $this->warnings->add('SVG: "rotate" and "textLength" on text are not supported');
        }
        $preserve = ($node->attributes['xml:space'] ?? '') === 'preserve' || $style->preserveSpace;
        if ($preserve && ! $style->preserveSpace) {
            $style = clone $style;
            $style->preserveSpace = true;
        }
        foreach ($node->children as $child) {
            Budget::check();
            if (is_string($child)) {
                $this->add($child, $style);
            } elseif ($child->name === 'tspan' || $child->name === 'a') {
                if ($child->name === 'a') {
                    $this->warnings->add('SVG: links inside SVG cannot be clicked');
                }
                $inner = ($this->style)($child, $style);
                if ($inner->displayed) {
                    $this->read($child, $inner);
                }
            } else {
                ($this->pass)($child);
                if (! in_array($child->name, ['title', 'desc', 'textPath', 'script', 'animate', 'set'], true)) {
                    $this->warnings->add('SVG: an element inside <text> is left out');
                }
            }
        }
    }

    private function add(string $text, SvgStyle $style): void
    {
        $text = strtr($text, "\t\r\n", '   ');
        if (! $style->preserveSpace) {
            $text = (string) preg_replace('/ {2,}/', ' ', $text);
            if ($this->space) {
                $text = ltrim($text, ' ');
            }
        }
        if ($text === '') {
            return;
        }
        ($this->count)(strlen($text));
        $this->space = str_ends_with($text, ' ');
        $this->spans[] = ['text' => $text, 'style' => $style, 'x' => $this->x, 'y' => $this->y, 'dx' => $this->dx, 'dy' => $this->dy];
        $this->x = $this->y = null;
        $this->dx = $this->dy = 0.0;
    }

    /**
     * Sets one anchored line, and leaves $x and $y where the next one goes on.
     *
     * @param  non-empty-list<array{text: string, style: SvgStyle, x: float|null, y: float|null, dx: float, dy: float}>  $spans
     * @return list<array{x: float, y: float, width: float, text: string, font: Font, rtl: bool, style: SvgStyle}>
     */
    private function line(array $spans, SvgStyle $block, float &$x, float &$y): array
    {
        $anchor = $spans[0]['style']->anchor;
        $rtl = $block->rtl;
        $pieces = [];
        $levels = [];
        $down = $y;
        $total = 0.0;
        foreach ($this->levels($spans, $rtl) as [$i, $text, $level]) {
            Budget::check();
            $span = $spans[$i];
            $style = $span['style'];
            if ($text === '' || $style->fontSize <= 0) {
                continue;
            }
            foreach ($this->fonts->runs($text, $style->fontFamily, $style->fontWeight, $style->italic) as $n => $run) {
                $width = $run['font']->width($run['text'], $style->fontSize);
                $width = is_finite($width) ? min($width, PathData::LIMIT) : 0.0;
                // Offsets belong to the first piece of their span.
                $first = ! isset($levels["span$i"]) && $n === 0;
                $dx = $first ? $span['dx'] : 0.0;
                $down += $first ? $span['dy'] : 0.0;
                $pieces[] = [
                    'x' => $dx, 'y' => PathData::clamp($down), 'width' => $width, 'text' => $run['text'],
                    'font' => $run['font'], 'rtl' => ($level & 1) === 1, 'style' => $style,
                ];
                $levels[] = $level;
                $total += $dx + $width;
            }
            $levels["span$i"] = true;
        }
        $levels = array_values(array_filter($levels, is_int(...)));
        $start = match ($anchor) {
            'middle' => $x - $total / 2,
            'end' => $rtl ? $x : $x - $total,
            default => $rtl ? $x - $total : $x,
        };
        $at = $start;
        $result = [];
        foreach (Bidi::order($levels) as $i) {
            $piece = $pieces[$i];
            $at += $piece['x'];
            $piece['x'] = PathData::clamp($at);
            $at += $piece['width'];
            $result[] = $piece;
        }
        $x = PathData::clamp($rtl ? $start : $start + $total);
        $y = PathData::clamp($down);

        return $result;
    }

    /**
     * The text of the line cut where the span or the direction changes, in logical order.
     *
     * @param  list<array{text: string, style: SvgStyle, x: float|null, y: float|null, dx: float, dy: float}>  $spans
     * @return list<array{int, string, int}> span, text, level
     */
    private function levels(array $spans, bool $rtl): array
    {
        $all = implode('', array_column($spans, 'text'));
        if (! $rtl && preg_match(self::RIGHT_TO_LEFT, $all) !== 1) {
            return array_map(static fn (int $i): array => [$i, $spans[$i]['text'], 0], array_keys($spans));
        }
        $characters = mb_str_split($all, 1, 'UTF-8');
        Budget::need(200 * count($characters));
        $codes = [];
        $classes = '';
        foreach ($characters as $character) {
            $codes[] = $code = (int) mb_ord($character, 'UTF-8');
            $classes .= Unicode::bidiClass($code);
        }
        $base = $rtl ? 1 : 0;
        $levels = Bidi::levels($codes, $classes, $base);
        $result = [];
        $at = 0;
        $previous = $base;
        foreach ($spans as $i => $span) {
            $text = '';
            $level = null;
            foreach (mb_str_split($span['text'], 1, 'UTF-8') as $character) {
                $next = $levels[$at++] ?? $base;
                $next = $next === Bidi::REMOVED ? $previous : $next;
                if ($level !== null && $next !== $level) {
                    $result[] = [$i, $text, $level];
                    $text = '';
                }
                $text .= $character;
                $level = $previous = $next;
            }
            if ($level !== null) {
                $result[] = [$i, $text, $level];
            }
        }

        return $result;
    }
}
