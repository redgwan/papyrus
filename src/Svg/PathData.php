<?php

declare(strict_types=1);

namespace Papyrus\Svg;

use Papyrus\Budget;
use Papyrus\Paint\Matrix;

/**
 * Builds the outline of one shape, following SVG 2 chapter 9 for path data and its appendix B
 * for arcs. Coordinates are written through a map when one is given; the bounding box is that
 * of the coordinates before it.
 *
 * @internal
 */
final class PathData
{
    /** Numbers beyond this say nothing a PDF can hold. */
    public const float LIMIT = 1e7;

    private const string NUMBER = '~\G[ \t\r\n\f,]*+([+-]?(?:\d++(?:\.\d*+)?+|\.\d++)(?:[eE][+-]?\d++)?+)~';

    private const string FLAG = '~\G[ \t\r\n\f,]*+([01])~';

    private const string COMMAND = '~\G[ \t\r\n\f,]*+([MmZzLlHhVvCcSsQqTtAa])~';

    public string $path = '';

    public int $segments = 0;

    /** Twice the area within the points, whose sign says which way round the outline goes */
    public float $area = 0.0;

    private float $minX = INF;

    private float $minY = INF;

    private float $maxX = -INF;

    private float $maxY = -INF;

    private float $x = 0.0;

    private float $y = 0.0;

    private float $startX = 0.0;

    private float $startY = 0.0;

    /** @param int $maximum Segments that may be added */
    public function __construct(private readonly ?Matrix $map = null, private readonly int $maximum = PHP_INT_MAX)
    {
    }

    /** @return array{float, float, float, float}|null x, y, width, height */
    public function box(): ?array
    {
        return $this->minX > $this->maxX ? null : [$this->minX, $this->minY, $this->maxX - $this->minX, $this->maxY - $this->minY];
    }

    public function move(float $x, float $y): void
    {
        $this->count();
        [$x, $y] = [self::clamp($x), self::clamp($y)];
        $this->path .= $this->point($x, $y)." m\n";
        [$this->x, $this->y] = [$this->startX, $this->startY] = [$x, $y];
    }

    public function line(float $x, float $y): void
    {
        $this->count();
        [$x, $y] = [self::clamp($x), self::clamp($y)];
        $this->include($this->x, $this->y);
        $this->include($x, $y);
        $this->path .= $this->point($x, $y)." l\n";
        $this->area += $this->x * $y - $x * $this->y;
        [$this->x, $this->y] = [$x, $y];
    }

    public function curve(float $x1, float $y1, float $x2, float $y2, float $x, float $y): void
    {
        $this->count();
        [$x1, $y1, $x2, $y2, $x, $y] = array_map(self::clamp(...), [$x1, $y1, $x2, $y2, $x, $y]);
        $this->include($this->x, $this->y);
        $this->include($x, $y);
        // Where the curve turns back, it reaches further than its ends.
        foreach (self::turns($this->x, $x1, $x2, $x) as $t) {
            $this->include(self::at($t, $this->x, $x1, $x2, $x), self::at($t, $this->y, $y1, $y2, $y));
        }
        foreach (self::turns($this->y, $y1, $y2, $y) as $t) {
            $this->include(self::at($t, $this->x, $x1, $x2, $x), self::at($t, $this->y, $y1, $y2, $y));
        }
        $this->path .= $this->point($x1, $y1).' '.$this->point($x2, $y2).' '.$this->point($x, $y)." c\n";
        $this->area += $this->x * $y1 - $x1 * $this->y + $x1 * $y2 - $x2 * $y1 + $x2 * $y - $x * $y2;
        [$this->x, $this->y] = [$x, $y];
    }

    public function close(): void
    {
        $this->count();
        $this->path .= "h\n";
        $this->area += $this->x * $this->startY - $this->startX * $this->y;
        [$this->x, $this->y] = [$this->startX, $this->startY];
    }

    public function rect(float $x, float $y, float $width, float $height, float $rx, float $ry): void
    {
        if ($rx <= 0 || $ry <= 0) {
            $this->move($x, $y);
            $this->line($x + $width, $y);
            $this->line($x + $width, $y + $height);
            $this->line($x, $y + $height);
            $this->close();

            return;
        }
        // How far the control points of a quarter ellipse stay from the corner, as a share
        $k = 1 - 0.5522847498;
        $right = $x + $width;
        $bottom = $y + $height;
        $this->move($x + $rx, $y);
        $this->line($right - $rx, $y);
        $this->curve($right - $k * $rx, $y, $right, $y + $k * $ry, $right, $y + $ry);
        $this->line($right, $bottom - $ry);
        $this->curve($right, $bottom - $k * $ry, $right - $k * $rx, $bottom, $right - $rx, $bottom);
        $this->line($x + $rx, $bottom);
        $this->curve($x + $k * $rx, $bottom, $x, $bottom - $k * $ry, $x, $bottom - $ry);
        $this->line($x, $y + $ry);
        $this->curve($x, $y + $k * $ry, $x + $k * $rx, $y, $x + $rx, $y);
        $this->close();
    }

    public function ellipse(float $cx, float $cy, float $rx, float $ry): void
    {
        $kx = 0.5522847498 * $rx;
        $ky = 0.5522847498 * $ry;
        $this->move($cx + $rx, $cy);
        $this->curve($cx + $rx, $cy + $ky, $cx + $kx, $cy + $ry, $cx, $cy + $ry);
        $this->curve($cx - $kx, $cy + $ry, $cx - $rx, $cy + $ky, $cx - $rx, $cy);
        $this->curve($cx - $rx, $cy - $ky, $cx - $kx, $cy - $ry, $cx, $cy - $ry);
        $this->curve($cx + $kx, $cy - $ry, $cx + $rx, $cy - $ky, $cx + $rx, $cy);
        $this->close();
    }

    /**
     * Adds the path of a "d" attribute. Like a browser, it stops at the first mistake and
     * keeps what came before.
     *
     * @return bool Whether all of it could be read
     */
    public function read(string $data): bool
    {
        $offset = 0;
        $command = '';
        // The last control point, which "S" and "T" mirror
        $cubic = $quadratic = null;
        $started = false;
        while (true) {
            Budget::check();
            if (preg_match(self::COMMAND, $data, $match, 0, $offset) === 1) {
                $command = $match[1];
                $offset += strlen($match[0]);
            } elseif (preg_match(self::NUMBER, $data, $match, 0, $offset) !== 1 || $command === '' || $command === 'z' || $command === 'Z') {
                return trim(substr($data, $offset, 16), " \t\r\n\f") === '';
            }
            $type = strtoupper($command);
            if (! $started && $type !== 'M') {
                return false;
            }
            $started = true;
            $relative = $command !== $type;
            $baseX = $relative ? $this->x : 0.0;
            $baseY = $relative ? $this->y : 0.0;
            if ($type === 'Z') {
                $this->close();
                $cubic = $quadratic = null;
                // Drawing on without a move starts where the closed outline did.
                if (preg_match('~\G[ \t\r\n\f,]*+[LlHhVvCcSsQqTtAa]~', $data, offset: $offset) === 1) {
                    $this->move($this->x, $this->y);
                }

                continue;
            }
            if ($type === 'A') {
                $values = $this->numbers($data, $offset, 3);
                $large = preg_match(self::FLAG, $data, $first, 0, $offset) === 1 ? $first[1] : null;
                $offset += $large === null ? 0 : strlen($first[0]);
                $sweep = preg_match(self::FLAG, $data, $second, 0, $offset) === 1 ? $second[1] : null;
                $offset += $sweep === null ? 0 : strlen($second[0]);
                $end = $this->numbers($data, $offset, 2);
                if ($values === null || $large === null || $sweep === null || $end === null) {
                    return false;
                }
                $this->arc(abs($values[0]), abs($values[1]), $values[2], $large === '1', $sweep === '1', $baseX + $end[0], $baseY + $end[1]);
                $cubic = $quadratic = null;

                continue;
            }
            $count = match ($type) {
                'H', 'V' => 1,
                'M', 'L', 'T' => 2,
                'S', 'Q' => 4,
                default => 6,
            };
            $v = $this->numbers($data, $offset, $count);
            if ($v === null) {
                return false;
            }
            $lastCubic = $lastQuadratic = null;
            switch ($type) {
                case 'M':
                    $this->move($baseX + $v[0], $baseY + $v[1]);
                    // Further pairs are lines.
                    $command = $relative ? 'l' : 'L';
                    break;
                case 'L':
                    $this->line($baseX + $v[0], $baseY + $v[1]);
                    break;
                case 'H':
                    $this->line($baseX + $v[0], $this->y);
                    break;
                case 'V':
                    $this->line($this->x, $baseY + $v[0]);
                    break;
                case 'C':
                    $lastCubic = [$baseX + $v[2], $baseY + $v[3]];
                    $this->curve($baseX + $v[0], $baseY + $v[1], $lastCubic[0], $lastCubic[1], $baseX + $v[4], $baseY + $v[5]);
                    break;
                case 'S':
                    $x1 = $cubic === null ? $this->x : 2 * $this->x - $cubic[0];
                    $y1 = $cubic === null ? $this->y : 2 * $this->y - $cubic[1];
                    $lastCubic = [$baseX + $v[0], $baseY + $v[1]];
                    $this->curve($x1, $y1, $lastCubic[0], $lastCubic[1], $baseX + $v[2], $baseY + $v[3]);
                    break;
                case 'Q':
                    $lastQuadratic = [$baseX + $v[0], $baseY + $v[1]];
                    $this->quadratic($lastQuadratic[0], $lastQuadratic[1], $baseX + $v[2], $baseY + $v[3]);
                    break;
                case 'T':
                    $lastQuadratic = $quadratic === null ? [$this->x, $this->y] : [2 * $this->x - $quadratic[0], 2 * $this->y - $quadratic[1]];
                    $this->quadratic($lastQuadratic[0], $lastQuadratic[1], $baseX + $v[0], $baseY + $v[1]);
                    break;
            }
            $cubic = $lastCubic;
            $quadratic = $lastQuadratic;
        }
    }

    /** A number as a PDF writes it: never with an exponent. */
    public static function number(float $value, int $places = 5): string
    {
        if (! is_finite($value)) {
            return '0';
        }
        $text = rtrim(rtrim(sprintf('%.'.$places.'F', $value), '0'), '.');

        return $text === '-0' || $text === '' ? '0' : $text;
    }

    /** What a number stands for here: none below a billionth, whose inverse would overflow. */
    public static function clamp(float $value): float
    {
        return is_nan($value) || abs($value) < 1e-9 ? 0.0 : max(-self::LIMIT, min(self::LIMIT, $value));
    }

    /** @return list<float>|null */
    private function numbers(string $data, int &$offset, int $count): ?array
    {
        $values = [];
        for ($i = 0; $i < $count; $i++) {
            if (preg_match(self::NUMBER, $data, $match, 0, $offset) !== 1) {
                return null;
            }
            $offset += strlen($match[0]);
            $values[] = self::clamp((float) $match[1]);
        }

        return $values;
    }

    private function quadratic(float $x1, float $y1, float $x, float $y): void
    {
        $this->curve(
            $this->x + 2 / 3 * ($x1 - $this->x),
            $this->y + 2 / 3 * ($y1 - $this->y),
            $x + 2 / 3 * ($x1 - $x),
            $y + 2 / 3 * ($y1 - $y),
            $x,
            $y,
        );
    }

    /** From the two ends to the centre and angles, then one curve for each quarter turn. */
    private function arc(float $rx, float $ry, float $rotation, bool $large, bool $sweep, float $x, float $y): void
    {
        $x0 = $this->x;
        $y0 = $this->y;
        [$x, $y] = [self::clamp($x), self::clamp($y)];
        if ($x === $x0 && $y === $y0) {
            return;
        }
        if ($rx < 1e-6 || $ry < 1e-6) {
            $this->line($x, $y);

            return;
        }
        $phi = deg2rad(fmod($rotation, 360.0));
        $cos = cos($phi);
        $sin = sin($phi);
        $dx = ($x0 - $x) / 2;
        $dy = ($y0 - $y) / 2;
        $px = $cos * $dx + $sin * $dy;
        $py = -$sin * $dx + $cos * $dy;
        // Radii too short to reach the end are grown until they do.
        $lambda = ($px / $rx) ** 2 + ($py / $ry) ** 2;
        if ($lambda > 1) {
            $rx *= sqrt($lambda);
            $ry *= sqrt($lambda);
        }
        $below = ($rx * $py) ** 2 + ($ry * $px) ** 2;
        $factor = $below > 0 ? sqrt(max(0.0, (($rx * $ry) ** 2 - $below) / $below)) : 0.0;
        $factor = $large === $sweep ? -$factor : $factor;
        $cpx = $factor * $rx * $py / $ry;
        $cpy = -$factor * $ry * $px / $rx;
        $cx = $cos * $cpx - $sin * $cpy + ($x0 + $x) / 2;
        $cy = $sin * $cpx + $cos * $cpy + ($y0 + $y) / 2;
        $from = atan2(($py - $cpy) / $ry, ($px - $cpx) / $rx);
        $turn = atan2((-$py - $cpy) / $ry, (-$px - $cpx) / $rx) - $from;
        if ($sweep && $turn < 0) {
            $turn += 2 * M_PI;
        } elseif (! $sweep && $turn > 0) {
            $turn -= 2 * M_PI;
        }
        if (! is_finite($cx) || ! is_finite($cy) || ! is_finite($turn)) {
            $this->line($x, $y);

            return;
        }
        $pieces = max(1, min(4, (int) ceil(abs($turn) / (M_PI / 2) - 1e-6)));
        $step = $turn / $pieces;
        $handle = 4 / 3 * tan($step / 4);
        $point = static fn (float $u, float $v): array => [$cx + $cos * $rx * $u - $sin * $ry * $v, $cy + $sin * $rx * $u + $cos * $ry * $v];
        for ($i = 0; $i < $pieces; $i++) {
            $a = $from + $i * $step;
            $b = $a + $step;
            $first = $point(cos($a) - $handle * sin($a), sin($a) + $handle * cos($a));
            $second = $point(cos($b) + $handle * sin($b), sin($b) - $handle * cos($b));
            $end = $i === $pieces - 1 ? [$x, $y] : $point(cos($b), sin($b));
            $this->curve(...$first, ...$second, ...$end);
        }
    }

    private function count(): void
    {
        if (++$this->segments > $this->maximum) {
            throw new SvgRefused('its paths have too many segments (Limits::$maxSvgSegments or $maxTotalSvgSegments)');
        }
    }

    private function include(float $x, float $y): void
    {
        $this->minX = min($this->minX, $x);
        $this->minY = min($this->minY, $y);
        $this->maxX = max($this->maxX, $x);
        $this->maxY = max($this->maxY, $y);
    }

    private function point(float $x, float $y): string
    {
        if ($this->map !== null) {
            [$x, $y] = $this->map->apply($x, $y);
            [$x, $y] = [self::clamp($x), self::clamp($y)];
        }

        return self::number($x).' '.self::number($y);
    }

    /** @return list<float> Where between 0 and 1 the derivative of one coordinate is zero */
    private static function turns(float $p0, float $p1, float $p2, float $p3): array
    {
        $a = -$p0 + 3 * $p1 - 3 * $p2 + $p3;
        $b = 2 * ($p0 - 2 * $p1 + $p2);
        $c = $p1 - $p0;
        if (abs($a) < 1e-9) {
            $roots = abs($b) < 1e-9 ? [] : [-$c / $b];
        } else {
            $d = $b * $b - 4 * $a * $c;
            $roots = $d < 0 ? [] : [(-$b + sqrt($d)) / (2 * $a), (-$b - sqrt($d)) / (2 * $a)];
        }

        return array_values(array_filter($roots, static fn (float $t): bool => $t > 0 && $t < 1));
    }

    private static function at(float $t, float $p0, float $p1, float $p2, float $p3): float
    {
        $u = 1 - $t;

        return $u * $u * $u * $p0 + 3 * $u * $u * $t * $p1 + 3 * $u * $t * $t * $p2 + $t * $t * $t * $p3;
    }
}
