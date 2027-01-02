<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Style\Length;

/** "transform" with the two-dimensional functions, and "transform-origin". */
final class TransformValues
{
    public const int MAX_FUNCTIONS = 32;

    /** Function => the kind it is stored as, the fewest and most arguments, and the axis */
    private const array FUNCTIONS = [
        'translate' => ['translate', 1, 2, null], 'translatex' => ['translate', 1, 1, 0], 'translatey' => ['translate', 1, 1, 1],
        'scale' => ['scale', 1, 2, null], 'scalex' => ['scale', 1, 1, 0], 'scaley' => ['scale', 1, 1, 1],
        'rotate' => ['rotate', 1, 1, null],
        'skew' => ['skew', 1, 2, null], 'skewx' => ['skew', 1, 1, 0], 'skewy' => ['skew', 1, 1, 1],
        'matrix' => ['matrix', 6, 6, null],
    ];

    /**
     * @param  list<Token>  $value
     * @return list<array{string, list<Length|float>}>
     */
    public static function parse(array $value, PropertyContext $context): array
    {
        if (Values::keyword($value) === 'none') {
            return [];
        }
        $result = [];
        $count = count($value);
        for ($i = 0; $i < $count; $i++) {
            if ($value[$i]->type === 'ws') {
                continue;
            }
            if ($value[$i]->type !== 'function') {
                throw new InvalidValue();
            }
            $name = strtolower($value[$i]->value);
            $start = $i + 1;
            for ($depth = 1; $depth > 0 && ++$i < $count;) {
                $depth += match ($value[$i]->type) {
                    'function', '(' => 1, ')' => -1, default => 0,
                };
            }
            if (str_ends_with($name, '3d') || str_ends_with($name, 'z') || $name === 'perspective') {
                $context->warnings->add('Three-dimensional transforms are not supported');
                throw new InvalidValue();
            }
            [$kind, $least, $most, $axis] = self::FUNCTIONS[$name] ?? throw new InvalidValue();
            $arguments = Selector::split(array_slice($value, $start, $i - $start));
            if (count($arguments) < $least || count($arguments) > $most) {
                throw new InvalidValue();
            }
            $parsed = array_map(
                static function (array $tokens) use ($kind, $context): Length|float {
                    $parts = Values::components($tokens);
                    if (count($parts) !== 1) {
                        throw new InvalidValue();
                    }

                    return match ($kind) {
                        'translate' => Values::length($parts[0], $context->values),
                        'rotate', 'skew' => GradientValues::angle($parts[0]) ?? throw new InvalidValue(),
                        'scale' => $parts[0][0]->type === 'percentage' && count($parts[0]) === 1
                            ? Calc::finite($parts[0][0]->number) / 100
                            : Values::number($parts[0], $context->values),
                        default => Values::number($parts[0], $context->values),
                    };
                },
                $arguments,
            );
            // The one value of scale() is for both directions.
            if ($kind === 'scale' && $axis === null && count($parsed) === 1) {
                $parsed[] = $parsed[0];
            }
            if ($axis === 1) {
                $parsed = [$kind === 'translate' ? new Length(0) : ($kind === 'scale' ? 1.0 : 0.0), $parsed[0]];
            }
            if (count($result) === self::MAX_FUNCTIONS) {
                $context->warnings->add('"transform" has more than '.self::MAX_FUNCTIONS.' functions');
                throw new InvalidValue();
            }
            $result[] = [$kind, $parsed];
        }

        return $result === [] ? throw new InvalidValue() : $result;
    }

    /**
     * @param  list<Token>  $value
     * @return array{Length, Length}
     */
    public static function origin(array $value, ValueContext $values): array
    {
        $parts = Values::components($value);
        // A third value moves the origin in depth, which changes nothing in two dimensions.
        if (count($parts) === 3) {
            Values::length($parts[2], $values, false);
            array_pop($parts);
        }
        if ($parts === [] || count($parts) > 2) {
            throw new InvalidValue();
        }

        return BackgroundValues::position($parts, $values);
    }
}
