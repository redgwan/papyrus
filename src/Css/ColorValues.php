<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Style\Color;

/** CSS Color 4 values. Colours outside sRGB are clipped channel by channel. */
final class ColorValues
{
    /** @param list<Token> $tokens one component */
    public static function parse(array $tokens, Color $current): Color
    {
        $first = $tokens[0] ?? throw new InvalidValue();
        if ($first->type === 'function') {
            return self::call($first->value, array_slice($tokens, 1, -1));
        }
        if (count($tokens) !== 1) {
            throw new InvalidValue();
        }
        if ($first->type === 'hash') {
            return self::hex($first->value);
        }
        if ($first->type !== 'ident') {
            throw new InvalidValue();
        }
        $name = strtolower($first->value);
        if ($name === 'transparent') {
            return new Color(0, 0, 0, 0);
        }
        if ($name === 'currentcolor') {
            return $current;
        }
        $rgb = NamedColors::RGB[$name] ?? throw new InvalidValue();

        return new Color(($rgb >> 16) / 255, (($rgb >> 8) & 255) / 255, ($rgb & 255) / 255);
    }

    private static function hex(string $hex): Color
    {
        if (preg_match('/^(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/iD', $hex) !== 1) {
            throw new InvalidValue();
        }
        if (strlen($hex) < 6) {
            $hex = (string) preg_replace('/./', '$0$0', $hex);
        }
        $channel = static fn (int $i): float => (int) hexdec(substr($hex, $i, 2)) / 255;

        return new Color($channel(0), $channel(2), $channel(4), strlen($hex) === 8 ? $channel(6) : 1.0);
    }

    /** @param list<Token> $tokens the arguments */
    private static function call(string $name, array $tokens): Color
    {
        if (! in_array($name, ['rgb', 'rgba', 'hsl', 'hsla', 'hwb', 'lab', 'lch', 'oklab', 'oklch'], true)) {
            throw new InvalidValue("unsupported colour function $name()");
        }
        $parts = Values::components($tokens);
        $types = array_map(static fn (array $p): string => $p[0]->type, $parts);
        $alpha = 1.0;
        if (in_array(',', $types, true)) {
            // Legacy syntax: values and commas alternate.
            if (str_contains($name, 'lab') || str_contains($name, 'lch') || ! in_array(count($parts), [5, 7], true)) {
                throw new InvalidValue();
            }
            foreach ($types as $i => $type) {
                if (($type === ',') !== ($i % 2 === 1) || $type === 'ident') {
                    throw new InvalidValue();
                }
            }
            $parts = array_values(array_filter($parts, static fn (array $p): bool => $p[0]->type !== ','));
            if (count($parts) === 4) {
                $alpha = self::alpha($parts[3]);
            }
        } elseif (count($parts) === 5 && $types[3] === '/') {
            $alpha = self::alpha($parts[4]);
        } elseif (count($parts) !== 3) {
            throw new InvalidValue();
        }
        $a = $parts[0] ?? throw new InvalidValue();
        $b = $parts[1] ?? throw new InvalidValue();
        $c = $parts[2] ?? throw new InvalidValue();
        $rgb = match ($name) {
            'rgb', 'rgba' => [self::channel($a, 255) / 255, self::channel($b, 255) / 255, self::channel($c, 255) / 255],
            'hsl', 'hsla' => self::hsl(self::hue($a), self::unitRange($b), self::unitRange($c)),
            'hwb' => self::hwb(self::hue($a), self::unitRange($b), self::unitRange($c)),
            'lab' => self::lab(self::unitRange($a) * 100, self::channel($b, 125), self::channel($c, 125)),
            'lch' => self::lab(self::unitRange($a) * 100, ...self::polar(max(0, self::channel($b, 150)), self::hue($c))),
            'oklab' => self::oklab(self::lightness($a), self::channel($b, 0.4), self::channel($c, 0.4)),
            default => self::oklab(self::lightness($a), ...self::polar(max(0, self::channel($b, 0.4)), self::hue($c))),
        };

        return new Color(self::clip($rgb[0]), self::clip($rgb[1]), self::clip($rgb[2]), $alpha);
    }

    /**
     * A number, or a percentage of $full. "none" counts as zero.
     *
     * @param  list<Token>  $tokens
     */
    private static function channel(array $tokens, float $full): float
    {
        if (Values::keyword($tokens) === 'none') {
            return 0.0;
        }
        if ($tokens[0]->type === 'function') {
            [$value, $share, $isNumber, $hasPercent] = Calc::evaluate($tokens, new ValueContext());

            return match (true) {
                $isNumber => $value,
                $hasPercent && $value === 0.0 => $share / 100 * $full,
                default => throw new InvalidValue(),
            };
        }

        return match (count($tokens) === 1 ? $tokens[0]->type : '') {
            'number' => Calc::finite($tokens[0]->number),
            'percentage' => Calc::finite($tokens[0]->number) / 100 * $full,
            default => throw new InvalidValue(),
        };
    }

    /** @param list<Token> $tokens */
    private static function alpha(array $tokens): float
    {
        return self::clip(self::channel($tokens, 1));
    }

    /**
     * Saturation, lightness and the like: 0% to 100%, or 0 to 100.
     *
     * @param  list<Token>  $tokens
     */
    private static function unitRange(array $tokens): float
    {
        return self::clip(self::channel($tokens, 100) / 100);
    }

    /** @param list<Token> $tokens */
    private static function lightness(array $tokens): float
    {
        return self::clip(self::channel($tokens, 1));
    }

    /**
     * Degrees in 0..360.
     *
     * @param  list<Token>  $tokens
     */
    private static function hue(array $tokens): float
    {
        if (count($tokens) === 1 && $tokens[0]->type === 'dimension') {
            $degrees = Calc::finite($tokens[0]->number) * match ($tokens[0]->value) {
                'deg' => 1.0, 'grad' => 0.9, 'turn' => 360.0, 'rad' => 180 / M_PI,
                default => throw new InvalidValue(),
            };
        } else {
            $degrees = $tokens[0]->type === 'percentage' ? throw new InvalidValue() : self::channel($tokens, 0);
        }
        $degrees = fmod($degrees, 360);

        return $degrees < 0 ? $degrees + 360 : $degrees;
    }

    /** @return array{float, float, float} */
    private static function hsl(float $h, float $s, float $l): array
    {
        $f = static function (int $n) use ($h, $s, $l): float {
            $k = fmod($n + $h / 30, 12);

            return $l - $s * min($l, 1 - $l) * max(-1, min($k - 3, 9 - $k, 1));
        };

        return [$f(0), $f(8), $f(4)];
    }

    /** @return array{float, float, float} */
    private static function hwb(float $h, float $white, float $black): array
    {
        if ($white + $black >= 1) {
            $gray = $white / ($white + $black);

            return [$gray, $gray, $gray];
        }
        [$r, $g, $b] = self::hsl($h, 1, 0.5);
        $mix = static fn (float $c): float => $c * (1 - $white - $black) + $white;

        return [$mix($r), $mix($g), $mix($b)];
    }

    /** @return array{float, float} */
    private static function polar(float $chroma, float $hue): array
    {
        return [$chroma * cos(deg2rad($hue)), $chroma * sin(deg2rad($hue))];
    }

    /**
     * CIE Lab (D50) through XYZ and Bradford adaptation to D65, with the CSS Color 4 matrices.
     *
     * @return array{float, float, float}
     */
    private static function lab(float $l, float $a, float $b): array
    {
        $epsilon = 216 / 24389;
        $kappa = 24389 / 27;
        $fy = ($l + 16) / 116;
        $fx = $a / 500 + $fy;
        $fz = $fy - $b / 200;
        $inverse = static fn (float $f): float => $f ** 3 > $epsilon ? $f ** 3 : (116 * $f - 16) / $kappa;
        $x = $inverse($fx) * 0.3457 / 0.3585;
        $y = $l > $kappa * $epsilon ? $fy ** 3 : $l / $kappa;
        $z = $inverse($fz) * (1 - 0.3457 - 0.3585) / 0.3585;

        [$x, $y, $z] = [
            0.955473421488075 * $x - 0.02309845494876471 * $y + 0.06325924320057072 * $z,
            -0.0283697093338637 * $x + 1.0099953980813041 * $y + 0.021041441191917323 * $z,
            0.012314014864481998 * $x - 0.020507649298898964 * $y + 1.330365926242124 * $z,
        ];

        return self::gamma(
            12831 / 3959 * $x - 329 / 214 * $y - 1974 / 3959 * $z,
            -851781 / 878810 * $x + 1648619 / 878810 * $y + 36519 / 878810 * $z,
            705 / 12673 * $x - 2585 / 12673 * $y + 705 / 667 * $z,
        );
    }

    /**
     * Björn Ottosson's Oklab matrices.
     *
     * @return array{float, float, float}
     */
    private static function oklab(float $lightness, float $a, float $b): array
    {
        $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

        return self::gamma(
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        );
    }

    /** @return array{float, float, float} */
    private static function gamma(float $r, float $g, float $b): array
    {
        $encode = static fn (float $c): float => $c <= 0.0031308 ? 12.92 * $c : 1.055 * $c ** (1 / 2.4) - 0.055;

        return [$encode($r), $encode($g), $encode($b)];
    }

    private static function clip(float $value): float
    {
        return is_nan($value) ? 0.0 : max(0.0, min(1.0, $value));
    }
}
