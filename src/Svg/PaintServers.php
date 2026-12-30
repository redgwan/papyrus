<?php

declare(strict_types=1);

namespace Papyrus\Svg;

use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Paint\GradientFill;
use Papyrus\Paint\Matrix;
use Papyrus\Paint\PathGradient;
use Papyrus\Style\Color;

/**
 * The gradients of one drawing, after SVG 2 chapter 14. A gradient is read once; only its place
 * on a shape, and for repeating ones how often it is written out, differ between shapes.
 *
 * @internal
 */
final class PaintServers
{
    private const int MAX_STOPS = 256;

    private const int MAX_CHAIN = 16;

    /** @var array<string, array{radial: bool, attributes: array<string, string>, stops: list<array{float, Color}>}|false> */
    private array $gradients = [];

    /** @var array<string, GradientFill> */
    private array $fills = [];

    /** @var array<int, list<array{float, Color}>> Stops of each gradient element, by object id */
    private array $stopsOf = [];

    /**
     * @param  \Closure(string): ?Node  $find
     * @param  \Closure(Node, Node): SvgStyle  $style  Of a <stop> in a gradient
     * @param  \Closure(int): bool  $spend  Takes colour stops from what the document may still write
     */
    public function __construct(
        private readonly \Closure $find,
        private readonly \Closure $style,
        private readonly \Closure $spend,
        private readonly Warnings $warnings,
        private readonly Limits $limits,
    ) {
    }

    /**
     * What paints a shape that refers to the element with this id.
     *
     * @param  array{float, float, float, float}|null  $box  Of the shape
     * @param  array{float, float}  $viewport
     * @return PathGradient|Color|null|false False when there is no gradient to use
     */
    public function paint(string $id, ?array $box, array $viewport, float $opacity): PathGradient|Color|null|false
    {
        $gradient = $this->gradients[$id] ??= $this->read($id);
        if ($gradient === false) {
            return false;
        }
        ['radial' => $radial, 'attributes' => $a, 'stops' => $stops] = $gradient;
        if ($stops === []) {
            return null;
        }
        $last = $stops[count($stops) - 1][1];
        $solid = new Color($last->red, $last->green, $last->blue, $last->alpha * $opacity);
        if (count($stops) === 1) {
            return $solid;
        }
        $onBox = ($a['gradientUnits'] ?? '') !== 'userSpaceOnUse';
        if ($onBox && ($box === null || $box[2] <= 0 || $box[3] <= 0)) {
            return null;
        }
        $map = $onBox ? new Matrix($box[2], 0.0, 0.0, $box[3], $box[0], $box[1]) : new Matrix;
        if (isset($a['gradientTransform'])) {
            $transform = Values::transform($a['gradientTransform']);
            if ($transform === null) {
                $this->warnings->add('SVG: ignored invalid value for "gradientTransform"');
            } else {
                $map = $map->times($transform);
            }
        }
        $det = $map->a * $map->d - $map->b * $map->c;
        foreach ([$map->a, $map->b, $map->c, $map->d, $map->e, $map->f] as $entry) {
            if (! is_finite($entry) || abs($entry) > PathData::LIMIT) {
                return $solid;
            }
        }
        if (abs($det) < 1e-12) {
            return $solid;
        }
        $diagonal = hypot($viewport[0], $viewport[1]) / M_SQRT2;
        $coordinate = function (string $name, string $default, float $base) use ($a, $onBox): float {
            $text = $a[$name] ?? $default;
            // On the box, numbers and percentages alike are shares of it.
            $value = $onBox ? Values::fraction($text) : Values::length($text, $base);
            if ($value === null) {
                $this->warnings->add("SVG: ignored invalid value for \"$name\"");
            }

            return $value ?? Values::length($default, $onBox ? 1.0 : $base) ?? 0.0;
        };
        if ($radial) {
            $cx = $coordinate('cx', '50%', $viewport[0]);
            $cy = $coordinate('cy', '50%', $viewport[1]);
            $r = $coordinate('r', '50%', $diagonal);
            $fx = isset($a['fx']) ? $coordinate('fx', '50%', $viewport[0]) : $cx;
            $fy = isset($a['fy']) ? $coordinate('fy', '50%', $viewport[1]) : $cy;
            $fr = max(0.0, $coordinate('fr', '0%', $diagonal));
            if ($r <= 0) {
                return $solid;
            }
            // A focus outside the circle is moved just inside it, as SVG 1.1 says.
            $distance = hypot($fx - $cx, $fy - $cy);
            if ($distance > 0.99 * $r) {
                $fx = $cx + ($fx - $cx) * 0.99 * $r / $distance;
                $fy = $cy + ($fy - $cy) * 0.99 * $r / $distance;
                $distance = 0.99 * $r;
            }
            $fr = min($fr, 0.99 * ($r - $distance));
        } else {
            $x1 = $coordinate('x1', '0%', $viewport[0]);
            $y1 = $coordinate('y1', '0%', $viewport[1]);
            $x2 = $coordinate('x2', '100%', $viewport[0]);
            $y2 = $coordinate('y2', '0%', $viewport[1]);
            $length = ($x2 - $x1) ** 2 + ($y2 - $y1) ** 2;
            if ($length < 1e-12) {
                return $solid;
            }
        }

        // For repeat and reflect, the lengths of the gradient that it takes to cover the shape.
        $from = 0;
        $to = 1;
        $spread = $a['spreadMethod'] ?? 'pad';
        if (($spread === 'repeat' || $spread === 'reflect') && $box !== null) {
            $low = INF;
            $high = -INF;
            foreach ([[0, 0], [1, 0], [0, 1], [1, 1]] as [$right, $down]) {
                $px = $box[0] + $right * $box[2] - $map->e;
                $py = $box[1] + $down * $box[3] - $map->f;
                $u = ($map->d * $px - $map->c * $py) / $det;
                $v = ($map->a * $py - $map->b * $px) / $det;
                $t = $radial
                    ? (hypot($u - $fx, $v - $fy) + $distance) / max(1e-9, $r - $distance)
                    : (($u - $x1) * ($x2 - $x1) + ($v - $y1) * ($y2 - $y1)) / $length;
                $low = min($low, $t);
                $high = max($high, $t);
            }
            $from = $radial ? 0 : (int) floor(max(-1e6, min(0.0, $low)));
            $to = (int) ceil(min(1e6, max(1.0, $high)));
            if (($to - $from) * (count($stops) + 1) > $this->limits->maxGradientStops) {
                $this->warnings->add('SVG: a repeating gradient repeats too often (Limits::$maxGradientStops); it is padded');
                [$from, $to] = [0, 1];
            }
        }

        $key = sprintf('%s %d %d %.4F', $id, $from, $to, $opacity);
        $coords = $radial
            ? [
                $fx + ($cx - $fx) * $from, $fy + ($cy - $fy) * $from, $fr + ($r - $fr) * $from,
                $fx + ($cx - $fx) * $to, $fy + ($cy - $fy) * $to, $fr + ($r - $fr) * $to,
            ]
            : [$x1 + ($x2 - $x1) * $from, $y1 + ($y2 - $y1) * $from, $x1 + ($x2 - $x1) * $to, $y1 + ($y2 - $y1) * $to];
        $key .= ' '.implode(' ', $coords);
        if (! isset($this->fills[$key])) {
            $segments = self::segments($stops, $from, $to, $spread === 'reflect', $opacity);
            if ($spread !== 'repeat' && $spread !== 'reflect') {
                // A radial gradient's start is a point unless it has a radius, and would show as a dot.
                $segments = self::ends($segments, $stops, $opacity, ! $radial || $fr > 0);
            }
            if (! ($this->spend)(count($segments) + 4)) {
                $this->warnings->add('SVG: the gradients have too many colour stops together (Limits::$maxTotalGradientStops); the rest are filled with one colour');

                return $solid;
            }
            $this->fills[$key] = new GradientFill($coords, $segments);
        }

        return new PathGradient($this->fills[$key], $map);
    }

    /**
     * @param  non-empty-list<array{float, Color}>  $stops
     * @return non-empty-list<array{float, float, Color, Color, float}>
     */
    private static function segments(array $stops, int $from, int $to, bool $reflect, float $opacity): array
    {
        $one = [];
        $previous = [0.0, $stops[0][1]];
        foreach ([...$stops, [1.0, $stops[count($stops) - 1][1]]] as [$at, $color]) {
            if ($at > $previous[0]) {
                $one[] = [$previous[0], $at, $previous[1], $color];
            }
            $previous = [$at, $color];
        }
        $faded = static fn (Color $c): Color => $opacity >= 1 ? $c : new Color($c->red, $c->green, $c->blue, $c->alpha * $opacity);
        $span = max(1, $to - $from);
        $segments = [];
        $end = 0.0;
        for ($i = $from; $i < $to; $i++) {
            Budget::check();
            $backwards = $reflect && ($i & 1) === 1;
            foreach ($backwards ? array_reverse($one) : $one as [$a, $b, $first, $second]) {
                if ($backwards) {
                    [$a, $b, $first, $second] = [1 - $b, 1 - $a, $second, $first];
                }
                // Rounded as they are written, so that no stretch ends up shorter than nothing.
                $next = round(($i - $from + $b) / $span, 4);
                if ($next > $end) {
                    $segments[] = [$end, $next, $faded($first), $faded($second), 1.0];
                    $end = $next;
                }
            }
        }

        return $segments === [] ? [[0.0, 1.0, $faded($stops[0][1]), $faded($stops[0][1]), 1.0]] : $segments;
    }

    /**
     * Beyond its ends a padded gradient shows its first and last stop. Where two stops meet at an
     * end, the outer one has no stretch of its own, so it gets a very short one.
     *
     * @param  non-empty-list<array{float, float, Color, Color, float}>  $segments  From 0 to 1
     * @param  non-empty-list<array{float, Color}>  $stops
     * @return non-empty-list<array{float, float, Color, Color, float}>
     */
    private static function ends(array $segments, array $stops, float $opacity, bool $start): array
    {
        $faded = static fn (Color $c): Color => $opacity >= 1 ? $c : new Color($c->red, $c->green, $c->blue, $c->alpha * $opacity);
        $short = 0.0001;
        $first = $faded($stops[0][1]);
        if ($start && $segments[0][2] != $first && $segments[0][1] > $short) {
            $segments[0][0] = $short;
            array_unshift($segments, [0.0, $short, $first, $first, 1.0]);
        }
        $last = $faded($stops[count($stops) - 1][1]);
        $end = count($segments) - 1;
        if ($segments[$end][3] != $last && $segments[$end][0] < 1 - $short) {
            $segments[$end][1] = 1 - $short;
            $segments[] = [1 - $short, 1.0, $last, $last, 1.0];
        }

        return $segments;
    }

    /** @return array{radial: bool, attributes: array<string, string>, stops: list<array{float, Color}>}|false */
    private function read(string $id): array|false
    {
        $node = ($this->find)($id);
        if ($node === null || ($node->name !== 'linearGradient' && $node->name !== 'radialGradient')) {
            return false;
        }
        $radial = $node->name === 'radialGradient';
        $attributes = [];
        $stops = [];
        $seen = [];
        // What a gradient does not say itself, it takes from the one it refers to.
        while ($node !== null && ($node->name === 'linearGradient' || $node->name === 'radialGradient')) {
            Budget::check();
            $seen[spl_object_id($node)] = true;
            $attributes += $node->attributes;
            if ($stops === []) {
                $stops = $this->stops($node);
            }
            $href = $node->attributes['href'] ?? '';
            $node = str_starts_with($href, '#') ? ($this->find)(substr($href, 1)) : null;
            if ($href !== '' && ! str_starts_with($href, '#')) {
                $this->warnings->add('SVG: external references are not loaded');
            }
            if ($node !== null && (isset($seen[spl_object_id($node)]) || count($seen) >= self::MAX_CHAIN)) {
                $this->warnings->add('SVG: gradients refer to each other in a circle or too long a chain');
                break;
            }
        }

        return ['radial' => $radial, 'attributes' => $attributes, 'stops' => $stops];
    }

    /** @return list<array{float, Color}> */
    private function stops(Node $gradient): array
    {
        // Many gradients may take their stops from one.
        return $this->stopsOf[spl_object_id($gradient)] ??= $this->readStops($gradient);
    }

    /** @return list<array{float, Color}> */
    private function readStops(Node $gradient): array
    {
        $stops = [];
        $offset = 0.0;
        foreach ($gradient->children as $child) {
            if (! $child instanceof Node || $child->name !== 'stop') {
                continue;
            }
            Budget::check();
            if (count($stops) >= self::MAX_STOPS) {
                $this->warnings->add('SVG: a gradient has too many colour stops; the rest are left out');
                break;
            }
            $style = ($this->style)($child, $gradient);
            $color = $style->stopColor;
            $offset = max($offset, min(1.0, max(0.0, Values::fraction($child->attributes['offset'] ?? '0') ?? 0.0)));
            $stops[] = [$offset, new Color($color->red, $color->green, $color->blue, $color->alpha * $style->stopOpacity)];
        }

        return $stops;
    }
}
