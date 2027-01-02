<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Style\Color;
use Papyrus\Style\Gradient;
use Papyrus\Style\Length;

/** The gradient functions of CSS Images 3. */
final class GradientValues
{
    public const array FUNCTIONS = [
        'linear-gradient', 'radial-gradient', 'repeating-linear-gradient', 'repeating-radial-gradient',
    ];

    /** Colour stops and hints of one gradient; a longer list is cut */
    public const int MAX_STOPS = 100;

    private const array SIZES = ['closest-side', 'farthest-side', 'closest-corner', 'farthest-corner'];

    private const array SIDES = ['left' => [-1, 0], 'right' => [1, 0], 'top' => [0, -1], 'bottom' => [0, 1]];

    /**
     * @param  list<Token>  $tokens  A whole function of FUNCTIONS
     */
    public static function parse(array $tokens, PropertyContext $context): Gradient
    {
        $name = $tokens[0]->value;
        $end = $tokens[count($tokens) - 1]->type === ')' ? -1 : null;
        $arguments = Selector::split(array_slice($tokens, 1, $end));
        $radial = str_contains($name, 'radial');
        $head = self::head(Values::components($arguments[0]), $radial, $context->values);
        if ($head !== null) {
            array_shift($arguments);
        }
        $count = count($arguments);
        if ($count > self::MAX_STOPS) {
            $context->warnings->add('A gradient has more than '.self::MAX_STOPS.' colour stops; the middle ones are left out');
            $arguments = [...array_slice($arguments, 0, self::MAX_STOPS - 1), $arguments[$count - 1]];
        }
        $stops = [];
        $hinted = true;
        foreach ($arguments as $argument) {
            $parts = Values::components($argument);
            $color = null;
            foreach ([0, count($parts) - 1] as $at) {
                if ($color === null && isset($parts[$at])) {
                    try {
                        $color = Values::color($parts[$at], $context->currentColor);
                        array_splice($parts, $at, 1);
                    } catch (InvalidValue) {
                    }
                }
            }
            if (count($parts) > 2 || ($color === null && (count($parts) !== 1 || $hinted))) {
                throw new InvalidValue();
            }
            $hinted = $color === null;
            $positions = array_map(static fn (array $part): Length => Values::length($part, $context->values), $parts);
            foreach ($positions === [] ? [null] : $positions as $position) {
                $stops[] = [$color, $position];
            }
        }
        if ($hinted || count($stops) < 2) {
            throw new InvalidValue();
        }

        return new Gradient($stops, $radial, str_starts_with($name, 'repeating-'), ...$head ?? []);
    }

    /**
     * The direction of a linear gradient or the shape of a radial one, as constructor
     * arguments; null when the first argument is a colour stop.
     *
     * @param  list<non-empty-list<Token>>  $parts
     * @return array<string, mixed>|null
     */
    private static function head(array $parts, bool $radial, ValueContext $values): ?array
    {
        if ($parts === []) {
            throw new InvalidValue();
        }
        $words = array_map(Values::keyword(...), $parts);
        if (! $radial) {
            if ($words[0] === 'to') {
                return self::direction(array_slice($words, 1));
            }
            $angle = count($parts) === 1 ? self::angle($parts[0]) : null;

            return $angle === null ? null : ['angle' => $angle];
        }

        $result = [];
        $circle = null;
        $radii = [];
        $size = null;
        $at = array_search('at', $words, true);
        if ($at !== false) {
            $result['center'] = BackgroundValues::position(array_slice($parts, $at + 1) ?: throw new InvalidValue(), $values);
            $parts = array_slice($parts, 0, $at);
        }
        foreach ($parts as $part) {
            $word = Values::keyword($part);
            if (($word === 'circle' || $word === 'ellipse') && $circle === null) {
                $circle = $word === 'circle';
            } elseif (in_array($word, self::SIZES, true) && $size === null) {
                $size = $word;
            } elseif ($word === null && ($part[0]->type !== 'hash')) {
                try {
                    $radii[] = Values::length($part, $values, true, false);
                } catch (InvalidValue $e) {
                    // A colour function starts the stops.
                    if ($at === false && $circle === null && $size === null && $radii === []) {
                        return null;
                    }
                    throw $e;
                }
            } elseif ($at === false && $circle === null && $size === null && $radii === []) {
                return null;
            } else {
                throw new InvalidValue();
            }
        }
        if ($radii !== []) {
            if ($size !== null || count($radii) > 2 || (count($radii) === 2 && $circle === true)
                || (count($radii) === 1 && ($circle === false || $radii[0]->percent !== 0.0))) {
                throw new InvalidValue();
            }
            $circle ??= count($radii) === 1;
            $size = $radii;
        }

        return $result + ['circle' => $circle ?? false, 'size' => $size ?? 'farthest-corner'];
    }

    /**
     * @param  list<string|null>  $words  What follows "to"
     * @return array<string, mixed>
     */
    private static function direction(array $words): array
    {
        $across = $down = 0;
        foreach ($words as $word) {
            [$x, $y] = self::SIDES[$word ?? ''] ?? throw new InvalidValue();
            if (($x !== 0 && $across !== 0) || ($y !== 0 && $down !== 0)) {
                throw new InvalidValue();
            }
            $across += $x;
            $down += $y;
        }
        if ($words === [] || count($words) > 2) {
            throw new InvalidValue();
        }
        if ($across !== 0 && $down !== 0) {
            return ['corner' => [$across, $down]];
        }

        return ['angle' => $across !== 0 ? ($across > 0 ? 90.0 : 270.0) : ($down > 0 ? 180.0 : 0.0)];
    }

    /**
     * Degrees, or null when the value is no angle.
     *
     * @param  non-empty-list<Token>  $part
     */
    public static function angle(array $part): ?float
    {
        $token = $part[0];
        if (count($part) !== 1) {
            return null;
        }
        if ($token->type === 'number' && $token->number === 0.0) {
            return 0.0;
        }
        $factor = $token->type !== 'dimension' ? null : match (strtolower($token->value)) {
            'deg' => 1.0, 'grad' => 0.9, 'turn' => 360.0, 'rad' => 180 / M_PI, default => null,
        };

        return $factor === null ? null : fmod(Calc::finite($token->number) * $factor, 360);
    }
}
