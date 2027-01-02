<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Style\Color;
use Papyrus\Style\Gradient;

/**
 * Fits gradients to boxes, following CSS Images 3. One instance serves one document, as it
 * counts the stops against Limits.
 */
final class Gradients
{
    /** What a gradient costs besides its stops, counted as that many of them */
    private const int OWN_COST = 4;

    private int $stops = 0;

    /** @var array<string, GradientFill|Color> Equal gradients of equal size are one and the same */
    private array $fills = [];

    /** @var \WeakMap<Gradient, string> What each gradient says, hashed */
    private \WeakMap $hashes;

    public function __construct(
        private readonly Warnings $warnings = new Warnings,
        private readonly Limits $limits = new Limits,
    ) {
        $this->hashes = new \WeakMap;
    }

    /** What fills a tile of this size: a gradient, or one colour when there is nothing to grade. */
    public function fill(Gradient $gradient, float $width, float $height): GradientFill|Color
    {
        Budget::check();
        if ($width <= 0 || $height <= 0 || ! is_finite($width) || ! is_finite($height)) {
            return new Color(0, 0, 0, 0);
        }
        $this->hashes[$gradient] ??= hash('xxh128', serialize($gradient));
        // Sizes that differ by less than a PDF number shows are one size.
        $key = $this->hashes[$gradient].sprintf(' %.3F %.3F', $width, $height);

        return $this->fills[$key] ??= $this->fit($gradient, $width, $height);
    }

    private function fit(Gradient $gradient, float $width, float $height): GradientFill|Color
    {
        [$coords, $length, $reach, $stretch] = $gradient->radial
            ? self::radial($gradient, $width, $height)
            : self::linear($gradient, $width, $height);
        $stops = self::positions($gradient->stops, $length);
        $last = $stops[count($stops) - 1];
        if ($length <= 0 || $stretch <= 0 || ! is_finite($stretch)) {
            return $last[0];
        }
        $segments = self::segments($stops);
        // What is shown in one colour is averaged over the ray as far as the tile reaches.
        $whole = $segments;
        $span = [0.0, $reach];
        if ($gradient->repeating) {
            $span = [$stops[0][1], $last[1]];
            $first = $stops[0][1];
            $period = $last[1] - $first;
            $from = $period > 0 ? floor((0 - $first) / $period) : 0.0;
            $copies = $period > 0 ? max(1.0, ceil(($reach - $first) / $period) - $from) : INF;
            if ($segments === [] || $copies * count($segments) > $this->limits->maxGradientStops) {
                if ($period > 0) {
                    $this->warnings->add('A repeating gradient repeats too often (Limits::$maxGradientStops); its average colour is shown');
                }

                return self::average($segments, $stops, ...$span);
            }
            $one = $segments;
            $segments = [];
            for ($i = 0; $i < $copies; $i++) {
                $shift = ($from + $i) * $period;
                foreach ($one as [$a, $b, $c, $d, $n]) {
                    $segments[] = [$a + $shift, $b + $shift, $c, $d, $n];
                }
            }
        }
        if ($gradient->radial) {
            $segments = self::fromCentre($segments);
        }
        if ($segments === []) {
            // All stops in one place: an edge between the first and the last colour.
            [$first, $at] = $stops[0];
            $size = max(1.0, $length) / 1000;
            $segments = [[$at - $size, $at, $first, $first, 1.0], [$at, $at + $size, $last[0], $last[0], 1.0]];
            if ($gradient->radial && $at - $size < 0) {
                return $last[0];
            }
        } else {
            // Beyond the ends the colours of the outer stops go on, also where those are hard edges.
            $size = max(1e-3, ($segments[count($segments) - 1][1] - $segments[0][0]) / 1000);
            $start = $segments[0][0];
            if (! $gradient->repeating && ! self::looksAlike($segments[0][2], $stops[0][0]) && (! $gradient->radial || $start >= $size)) {
                array_unshift($segments, [$start - $size, $start, $stops[0][0], $stops[0][0], 1.0]);
            }
            $end = $segments[count($segments) - 1][1];
            if (! $gradient->repeating && ! self::looksAlike($segments[count($segments) - 1][3], $last[0])) {
                $segments[] = [$end, $end + $size, $last[0], $last[0], 1.0];
            }
        }
        $segments = $this->premultiplied($segments);
        $cost = self::OWN_COST + count($segments);
        if ($this->stops + $cost > $this->limits->maxTotalGradientStops) {
            $this->warnings->add('The gradients have too many colour stops together (Limits::$maxTotalGradientStops); the rest are filled with one colour');

            return self::average($whole, $stops, ...$span);
        }
        $this->stops += $cost;

        return $this->normalized($coords, $segments, $stretch, $last[0]);
    }

    /** @return array{list<float>, float, float, float} coords of the ray from 0 to 1 px, its length, how far it must reach, stretch */
    private static function linear(Gradient $gradient, float $width, float $height): array
    {
        if ($gradient->corner !== null) {
            // The corners beside the one named get the same colour.
            $dx = $gradient->corner[0] * $height;
            $dy = $gradient->corner[1] * $width;
            $norm = hypot($dx, $dy);
            [$dx, $dy] = [$dx / $norm, $dy / $norm];
        } else {
            $angle = deg2rad($gradient->angle);
            [$dx, $dy] = [sin($angle), -cos($angle)];
        }
        $length = abs($width * $dx) + abs($height * $dy);
        $x = $width / 2 - $dx * $length / 2;
        $y = $height / 2 - $dy * $length / 2;

        return [[$x, $y, $dx, $dy], $length, $length, 1.0];
    }

    /** @return array{list<float>, float, float, float} */
    private static function radial(Gradient $gradient, float $width, float $height): array
    {
        $x = $gradient->center[0]->resolve($width);
        $y = $gradient->center[1]->resolve($height);
        $across = [abs($x), abs($width - $x)];
        $down = [abs($y), abs($height - $y)];
        $size = $gradient->size;
        if (is_array($size)) {
            $rx = $size[0]->resolve($width);
            $ry = isset($size[1]) ? $size[1]->resolve($height) : $rx;
        } else {
            $pick = str_starts_with($size, 'closest') ? min(...) : max(...);
            $corner = str_ends_with($size, 'corner');
            if ($gradient->circle) {
                $rx = $ry = match (true) {
                    $corner => hypot($pick($across), $pick($down)),
                    default => $pick([...$across, ...$down]),
                };
            } else {
                // An ellipse through a corner keeps the proportions of the one that touches the sides.
                $factor = $corner ? M_SQRT2 : 1.0;
                $rx = $pick($across) * $factor;
                $ry = $pick($down) * $factor;
            }
        }
        if ($rx <= 0 || $ry <= 0) {
            return [[$x, $y], 0.0, 0.0, 1.0];
        }
        $stretch = $ry / $rx;

        return [[$x, $y], $rx, hypot(max($across), max($down) / $stretch), $stretch];
    }

    /**
     * Every colour stop with its place along the ray in px, and the hint before it.
     *
     * @param  non-empty-list<array{Color|null, \Papyrus\Style\Length|null}>  $stops
     * @return non-empty-list<array{Color, float, float|null}>
     */
    private static function positions(array $stops, float $length): array
    {
        $places = [];
        $furthest = -INF;
        foreach ($stops as $i => [, $position]) {
            $place = $position?->resolve($length) ?? ($i === 0 ? 0.0 : ($i === count($stops) - 1 ? $length : null));
            if ($place !== null) {
                $places[$i] = $furthest = max($furthest, $place);
            } else {
                $places[$i] = null;
            }
        }
        for ($i = 1, $from = 0; $i < count($stops); $i++) {
            if ($places[$i] !== null) {
                for ($j = $from + 1; $j < $i; $j++) {
                    $places[$j] = $places[$from] + ($places[$i] - $places[$from]) * ($j - $from) / ($i - $from);
                }
                $from = $i;
            }
        }
        $result = [];
        $hint = null;
        foreach ($stops as $i => [$color]) {
            if ($color === null) {
                $hint = (float) $places[$i];
            } else {
                $result[] = [$color, (float) $places[$i], $hint];
                $hint = null;
            }
        }

        return $result === [] ? [[new Color(0, 0, 0, 0), 0.0, null]] : $result;
    }

    /**
     * The stretches between neighbouring stops that have a length.
     *
     * @param  non-empty-list<array{Color, float, float|null}>  $stops
     * @return list<array{float, float, Color, Color, float}>
     */
    private static function segments(array $stops): array
    {
        $segments = [];
        for ($i = 1; $i < count($stops); $i++) {
            [$before, $from] = $stops[$i - 1];
            [$after, $to, $hint] = $stops[$i];
            if ($to - $from <= 1e-6) {
                continue;
            }
            $middle = $hint === null ? 0.5 : ($hint - $from) / ($to - $from);
            if ($middle <= 1e-6) {
                $before = $after;
            } elseif ($middle >= 1 - 1e-6) {
                $after = $before;
            }
            $exponent = $middle > 1e-6 && $middle < 1 - 1e-6 ? min(100.0, max(0.01, log(0.5) / log($middle))) : 1.0;
            // A colour that fades from or to transparent keeps its hue, as premultiplied colours would.
            if ($before->alpha <= 0) {
                $before = new Color($after->red, $after->green, $after->blue, 0);
            } elseif ($after->alpha <= 0) {
                $after = new Color($before->red, $before->green, $before->blue, 0);
            }
            $segments[] = [$from, $to, $before, $after, $exponent];
        }

        return $segments;
    }

    /**
     * CSS grades colours premultiplied by their alpha, a PDF does not. Where that shows, a
     * stretch is cut into pieces short enough for the difference to be invisible.
     *
     * @param  non-empty-list<array{float, float, Color, Color, float}>  $segments
     * @return non-empty-list<array{float, float, Color, Color, float}>
     */
    private function premultiplied(array $segments): array
    {
        // How often one stretch may be halved without passing the limit on stops.
        $halvings = 0;
        while ($halvings < 6 && count($segments) * 2 ** ($halvings + 1) <= $this->limits->maxGradientStops) {
            $halvings++;
        }
        $result = [];
        foreach ($segments as $segment) {
            [$from, $to, $before, $after, $exponent] = $segment;
            if ($before->alpha === $after->alpha || $before->alpha <= 0 || $after->alpha <= 0
                || ($before->red === $after->red && $before->green === $after->green && $before->blue === $after->blue)) {
                $result[] = $segment;

                continue;
            }
            Budget::check();
            if ($halvings === 0) {
                $this->warnings->add('A gradient has too many colour stops to be graded by alpha as CSS does (Limits::$maxGradientStops)');
                $result[] = $segment;

                continue;
            }
            /** The colour CSS has a fraction $s of the way */
            $at = static function (float $s) use ($before, $after, $exponent): Color {
                if ($s <= 0 || $s >= 1) {
                    return $s <= 0 ? $before : $after;
                }
                $f = $s ** $exponent;
                $alpha = $before->alpha + ($after->alpha - $before->alpha) * $f;
                $mix = static fn (float $a, float $b): float => min(1.0, ($a * $before->alpha * (1 - $f) + $b * $after->alpha * $f) / $alpha);

                return new Color($mix($before->red, $after->red), $mix($before->green, $after->green), $mix($before->blue, $after->blue), $alpha);
            };
            $pieces = [[0.0, 1.0, $halvings]];
            while (($piece = array_pop($pieces)) !== null) {
                [$low, $high, $left] = $piece;
                $middle = ($low + $high) / 2;
                [$a, $b, $true] = [$at($low), $at($high), $at($middle)];
                if ($left > 0 && self::differs($a, $b, $true)) {
                    $pieces[] = [$middle, $high, $left - 1];
                    $pieces[] = [$low, $middle, $left - 1];

                    continue;
                }
                $result[] = [$from + ($to - $from) * $low, $from + ($to - $from) * $high, $a, $b, 1.0];
            }
        }

        return $result === [] ? $segments : $result;
    }

    /** Whether an even transition from $a to $b would be seen to miss $middle, over black or white. */
    private static function differs(Color $a, Color $b, Color $middle): bool
    {
        $alpha = ($a->alpha + $b->alpha) / 2;
        foreach ([[$a->red, $b->red, $middle->red], [$a->green, $b->green, $middle->green], [$a->blue, $b->blue, $middle->blue]] as [$from, $to, $true]) {
            $black = $alpha * ($from + $to) / 2 - $middle->alpha * $true;
            // Over white, what is not covered shows through as well.
            $white = $black - $alpha + $middle->alpha;
            if (max(abs($black), abs($white)) > 1.5 / 255) {
                return true;
            }
        }

        return false;
    }

    private static function looksAlike(Color $a, Color $b): bool
    {
        return $a == $b || ($a->alpha <= 0 && $b->alpha <= 0);
    }

    /**
     * A radius cannot be negative, so what lies before the centre is cut off.
     *
     * @param  list<array{float, float, Color, Color, float}>  $segments
     * @return list<array{float, float, Color, Color, float}>
     */
    private static function fromCentre(array $segments): array
    {
        $result = [];
        foreach ($segments as [$from, $to, $before, $after, $exponent]) {
            if ($to <= 0) {
                continue;
            }
            if ($from < 0) {
                $at = (-$from / ($to - $from)) ** $exponent;
                $mix = static fn (float $a, float $b): float => $a + ($b - $a) * $at;
                $before = new Color(
                    $mix($before->red, $after->red),
                    $mix($before->green, $after->green),
                    $mix($before->blue, $after->blue),
                    $mix($before->alpha, $after->alpha),
                );
                // The rest of a curved transition is taken as even.
                [$from, $exponent] = [0.0, 1.0];
            }
            $result[] = [$from, $to, $before, $after, $exponent];
        }

        return $result;
    }

    /**
     * The one colour that stands for a gradient between two places on its ray: each colour
     * counts for the length it covers, premultiplied, the outer ones also beyond their stops.
     *
     * @param  list<array{float, float, Color, Color, float}>  $segments
     * @param  non-empty-list<array{Color, float, float|null}>  $stops
     */
    private static function average(array $segments, array $stops, float $from, float $to): Color
    {
        [$first, $start] = $stops[0];
        [$last, $end] = $stops[count($stops) - 1];
        $parts = [[$from, $start, $first, $first, 1.0], ...$segments, [$end, $to, $last, $last, 1.0]];
        $sum = [0.0, 0.0, 0.0, 0.0];
        $total = 0.0;
        foreach ($parts as [$left, $right, $before, $after, $exponent]) {
            $a = max($left, $from);
            $b = min($right, $to);
            if ($b <= $a) {
                continue;
            }
            // How far towards the second colour it is on average: all of a curve, or nearly.
            $mean = $a === $left && $b === $right
                ? 1 / ($exponent + 1)
                : ((($a - $left) / ($right - $left)) ** $exponent + (($b - $left) / ($right - $left)) ** $exponent) / 2;
            $weights = [($b - $a) * $before->alpha * (1 - $mean), ($b - $a) * $after->alpha * $mean];
            foreach ([$before, $after] as $i => $color) {
                $sum = [
                    $sum[0] + $color->red * $weights[$i],
                    $sum[1] + $color->green * $weights[$i],
                    $sum[2] + $color->blue * $weights[$i],
                    $sum[3] + $weights[$i],
                ];
            }
            $total += $b - $a;
        }
        if (! is_finite($total) || $total <= 0 || ! is_finite($sum[3]) || $sum[3] <= 0) {
            return $last;
        }

        return new Color(min(1.0, $sum[0] / $sum[3]), min(1.0, $sum[1] / $sum[3]), min(1.0, $sum[2] / $sum[3]), min(1.0, $sum[3] / $total));
    }

    /**
     * Turns positions in px into fractions of the axis from the first stop to the last.
     *
     * @param  list<float>  $ray  Linear: start x, y and direction; radial: centre x, y
     * @param  non-empty-list<array{float, float, Color, Color, float}>  $segments
     */
    private function normalized(array $ray, array $segments, float $stretch, Color $solid): GradientFill|Color
    {
        $from = $segments[0][0];
        $to = $segments[count($segments) - 1][1];
        $span = $to - $from;
        if (! is_finite($span) || $span <= 0 || abs($from) > 1e7 || abs($to) > 1e7) {
            return $solid;
        }
        // Rounded as they are written, so that no stretch ends up shorter than nothing.
        $result = [];
        $at = 0.0;
        foreach ($segments as [, $end, $before, $after, $exponent]) {
            $next = round(($end - $from) / $span, 4);
            if ($next > $at) {
                $result[] = [$at, $next, $before, $after, $exponent];
                $at = $next;
            }
        }
        if ($result === []) {
            return $solid;
        }
        if (count($ray) === 2) {
            [$x, $y] = $ray;

            return new GradientFill([$x, $y, max(0.0, $from), $x, $y, $to], $result, $stretch);
        }
        [$x, $y, $dx, $dy] = $ray;

        return new GradientFill([$x + $dx * $from, $y + $dy * $from, $x + $dx * $to, $y + $dy * $to], $result);
    }
}
