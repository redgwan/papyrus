<?php

declare(strict_types=1);

namespace Papyrus\Svg;

use Papyrus\Budget;
use Papyrus\Css\ColorValues;
use Papyrus\Css\InvalidValue;
use Papyrus\Css\Parser;
use Papyrus\Css\Tokenizer;
use Papyrus\Paint\Matrix;
use Papyrus\Style\Color;

/** The values of SVG attributes and properties. Every number that comes out is finite. @internal */
final class Values
{
    private const string NUMBER = '[+-]?(?:\d++(?:\.\d*+)?+|\.\d++)(?:[eE][+-]?\d++)?+';

    /** Longer values than any colour */
    private const int MAX_COLOR = 200;

    public static function number(string $text): ?float
    {
        $text = trim($text);

        return preg_match('~^'.self::NUMBER.'$~D', $text) === 1 ? PathData::clamp((float) $text) : null;
    }

    /** A number, or a percentage as its share of one. */
    public static function fraction(string $text): ?float
    {
        $text = trim($text);
        if (str_ends_with($text, '%')) {
            $value = self::number(substr($text, 0, -1));

            return $value === null ? null : $value / 100;
        }

        return self::number($text);
    }

    /** @param float $base What 100% is */
    public static function length(string $text, float $base, float $em = 16.0): ?float
    {
        if (preg_match('~^('.self::NUMBER.')(px|pt|pc|mm|cm|in|q|em|rem|ex|%)?$~iD', trim($text), $match) !== 1) {
            return null;
        }
        $factor = match (strtolower($match[2] ?? '')) {
            '', 'px' => 1.0,
            'pt' => 4 / 3,
            'pc' => 16.0,
            'in' => 96.0,
            'cm' => 96 / 2.54,
            'mm' => 96 / 25.4,
            'q' => 96 / 101.6,
            'em' => $em,
            'rem' => 16.0,
            'ex' => $em / 2,
            '%' => $base / 100,
            default => 1.0,
        };

        return PathData::clamp((float) $match[1] * $factor);
    }

    /**
     * The numbers of a list, up to the first thing that is none.
     *
     * @return list<float>
     */
    public static function numbers(string $text, int $maximum): array
    {
        $numbers = [];
        $offset = 0;
        while (count($numbers) < $maximum && preg_match('~\G[ \t\r\n\f,]*+('.self::NUMBER.')~', $text, $match, 0, $offset) === 1) {
            Budget::check();
            $offset += strlen($match[0]);
            $numbers[] = PathData::clamp((float) $match[1]);
        }

        return $numbers;
    }

    /** Null when it is no colour. */
    public static function color(string $text, Color $current): ?Color
    {
        if (strlen($text) > self::MAX_COLOR) {
            return null;
        }
        $tokens = Parser::trim(Tokenizer::tokenize($text));
        if ($tokens === []) {
            return null;
        }
        try {
            return ColorValues::parse($tokens, $current);
        } catch (InvalidValue) {
            return null;
        }
    }

    /**
     * A transform list, as the attribute or the CSS property writes it.
     *
     * @return Matrix|null Null when it is not understood
     */
    public static function transform(string $text): ?Matrix
    {
        $text = trim($text);
        $matrix = new Matrix;
        if ($text === 'none') {
            return $matrix;
        }
        $offset = 0;
        $length = strlen($text);
        for ($count = 0; $offset < $length; $count++) {
            Budget::check();
            if ($count >= 64 || preg_match('~\G[ \t\r\n\f,]*+([a-zA-Z]{1,16})[ \t\r\n\f]*+\(([^()]{0,200}+)\)[ \t\r\n\f,]*+~', $text, $match, 0, $offset) !== 1) {
                return null;
            }
            $offset += strlen($match[0]);
            $v = [];
            foreach (preg_split('~[ \t\r\n\f,]++~', trim($match[2]), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                if (preg_match('~^('.self::NUMBER.')(px|deg|rad|grad|turn)?$~D', $part, $unit) !== 1) {
                    return null;
                }
                $value = PathData::clamp((float) $unit[1]);
                $v[] = match ($unit[2] ?? '') {
                    'rad' => rad2deg($value),
                    'grad' => $value * 0.9,
                    'turn' => $value * 360,
                    default => $value,
                };
            }
            $n = count($v);
            $name = strtolower($match[1]);
            $next = match (true) {
                $name === 'matrix' && $n === 6 => new Matrix(...$v),
                $name === 'translate' && ($n === 1 || $n === 2) => new Matrix(e: $v[0], f: $v[1] ?? 0.0),
                $name === 'translatex' && $n === 1 => new Matrix(e: $v[0]),
                $name === 'translatey' && $n === 1 => new Matrix(f: $v[0]),
                $name === 'scale' && ($n === 1 || $n === 2) => new Matrix(a: $v[0], d: $v[1] ?? $v[0]),
                $name === 'scalex' && $n === 1 => new Matrix(a: $v[0]),
                $name === 'scaley' && $n === 1 => new Matrix(d: $v[0]),
                $name === 'rotate' && $n === 1 => self::rotate($v[0]),
                $name === 'rotate' && $n === 3 => (new Matrix(e: $v[1], f: $v[2]))->times(self::rotate($v[0]))->times(new Matrix(e: -$v[1], f: -$v[2])),
                $name === 'skewx' && $n === 1 => new Matrix(c: PathData::clamp(tan(deg2rad($v[0])))),
                $name === 'skewy' && $n === 1 => new Matrix(b: PathData::clamp(tan(deg2rad($v[0])))),
                default => null,
            };
            if ($next === null) {
                return null;
            }
            $matrix = $matrix->times($next);
        }

        return $matrix;
    }

    private static function rotate(float $degrees): Matrix
    {
        $angle = deg2rad(fmod($degrees, 360.0));

        return new Matrix(cos($angle), sin($angle), -sin($angle), cos($angle));
    }
}
