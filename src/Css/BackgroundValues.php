<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Style\BackgroundImage;
use Papyrus\Style\Gradient;
use Papyrus\Style\Length;

/** The background longhands other than the colour. Each is a comma-separated list, one entry per layer. */
final class BackgroundValues
{
    public const array BOXES = ['border-box', 'padding-box', 'content-box'];

    public const int MAX_LAYERS = 8;

    /** Bytes of a gradient that is remembered */
    private const int MAX_KEY = 4096;

    private const string UNSUPPORTED_IMAGE = '/gradient$|^(?:-[a-z]+-)?(?:image|image-set|cross-fade|element)$/';

    private const array X = ['left' => 0.0, 'center' => 50.0, 'right' => 100.0];

    private const array Y = ['top' => 0.0, 'center' => 50.0, 'bottom' => 100.0];

    /** @var array<string, array{Gradient, list<string>}> Computed before, as many elements take one rule's value */
    private static array $gradients = [];

    /**
     * @param  list<Token>  $value
     * @return mixed the ComputedStyle field value
     */
    public static function compute(string $name, array $value, PropertyContext $context): mixed
    {
        $layers = Selector::split($value);
        if (count($layers) > self::MAX_LAYERS) {
            if ($name === 'background-image') {
                $context->warnings->add('Only the first '.self::MAX_LAYERS.' background layers are drawn');
            }
            $layers = array_slice($layers, 0, self::MAX_LAYERS);
        }
        $result = [];
        foreach ($layers as $layer) {
            $parts = Values::components($layer);
            if ($parts === []) {
                throw new InvalidValue();
            }
            $result[] = match ($name) {
                'background-image' => self::image($parts, $context),
                'background-position' => self::position($parts, $context->values),
                'background-size' => self::size($parts, $context->values),
                'background-repeat' => self::repeat($parts, $context),
                'background-attachment' => self::attachment($parts, $context),
                'background-origin', 'background-clip' => self::box($parts),
                default => throw new InvalidValue(),
            };
        }

        // Only one attachment is drawn, so there is nothing to keep per layer.
        return $name === 'background-attachment' ? 'scroll' : $result;
    }

    /** @param non-empty-list<Token> $part */
    public static function isImage(array $part): bool
    {
        $first = $part[0];

        return $first->type === 'url' || Values::keyword($part) === 'none'
            || ($first->type === 'function' && ($first->value === 'url' || preg_match(self::UNSUPPORTED_IMAGE, $first->value) === 1));
    }

    /** @param non-empty-list<Token> $part */
    public static function isRepeat(array $part): bool
    {
        return in_array(Values::keyword($part), ['repeat', 'no-repeat', 'space', 'round'], true);
    }

    /** @param non-empty-list<Token> $part */
    public static function isPosition(array $part): bool
    {
        $keyword = Values::keyword($part);

        return $keyword !== null ? isset(self::X[$keyword]) || isset(self::Y[$keyword]) : self::isLength($part);
    }

    /** @param non-empty-list<Token> $part */
    public static function isSize(array $part): bool
    {
        return in_array(Values::keyword($part), ['auto', 'cover', 'contain'], true) || self::isLength($part);
    }

    /** @param non-empty-list<Token> $part */
    private static function isLength(array $part): bool
    {
        try {
            Values::length($part, new ValueContext());

            return true;
        } catch (InvalidValue) {
            return false;
        }
    }

    /** @param non-empty-list<non-empty-list<Token>> $parts */
    private static function image(array $parts, PropertyContext $context): BackgroundImage|Gradient|null
    {
        if (count($parts) !== 1 || ! self::isImage($parts[0])) {
            throw new InvalidValue();
        }
        $part = $parts[0];
        $first = $part[0];
        if ($first->type === 'url') {
            return $first->value === '' ? null : new BackgroundImage($first->value, $first->directory);
        }
        if ($first->type !== 'function') {
            return null;
        }
        if (in_array($first->value, GradientValues::FUNCTIONS, true)) {
            return self::gradient($part, $context);
        }
        if ($first->value !== 'url') {
            $context->warnings->add('Conic and prefixed gradients and image-set() in backgrounds are not supported');

            return null;
        }
        $inside = Parser::trim(array_slice($part, 1, -1));
        if (count($inside) !== 1 || $inside[0]->type !== 'string') {
            throw new InvalidValue();
        }

        return $inside[0]->value === '' ? null : new BackgroundImage($inside[0]->value, $inside[0]->directory);
    }

    /** @param non-empty-list<Token> $part */
    private static function gradient(array $part, PropertyContext $context): Gradient
    {
        $values = $context->values;
        $color = $context->currentColor;
        $key = "$values->fontSize $values->rootFontSize $values->viewportWidth $values->viewportHeight "
            ."$color->red $color->green $color->blue $color->alpha ";
        foreach ($part as $token) {
            $key .= $token->raw;
        }
        if (strlen($key) > self::MAX_KEY) {
            return GradientValues::parse($part, $context);
        }
        if (! isset(self::$gradients[$key])) {
            // Its warnings are kept with it, as every render has to report them.
            $found = new Warnings;
            $own = clone $context;
            $own->warnings = $found;
            self::remember($key, GradientValues::parse($part, $own), $found->all());
        }
        [$gradient, $warnings] = self::$gradients[$key];
        foreach ($warnings as $warning) {
            $context->warnings->add($warning);
        }

        return $gradient;
    }

    /** @param list<string> $warnings */
    private static function remember(string $key, Gradient $gradient, array $warnings): void
    {
        // Forgotten as a whole now and then, which bounds what a long-running process keeps.
        if (count(self::$gradients) >= 256) {
            self::$gradients = [];
        }

        self::$gradients[$key] = [$gradient, $warnings];
    }

    /**
     * One to four values. An offset from the right or bottom edge is kept as one from the left or top.
     *
     * @param  non-empty-list<non-empty-list<Token>>  $parts
     * @return array{Length, Length}
     */
    public static function position(array $parts, ValueContext $values): array
    {
        $count = count($parts);
        $words = array_map(Values::keyword(...), $parts);
        if ($count > 4) {
            throw new InvalidValue();
        }
        if ($count === 1) {
            $word = $words[0];
            if ($word === 'top' || $word === 'bottom') {
                return [new Length(0, 50), new Length(0, self::Y[$word])];
            }

            return [self::along($parts[0], self::X, $values), new Length(0, 50)];
        }
        if ($count === 2) {
            // Two keywords may come in either order.
            if ($words[0] === 'top' || $words[0] === 'bottom' || $words[1] === 'left' || $words[1] === 'right') {
                if ($words[0] === null || $words[1] === null) {
                    throw new InvalidValue();
                }
                $parts = [$parts[1], $parts[0]];
            }

            return [self::along($parts[0], self::X, $values), self::along($parts[1], self::Y, $values)];
        }
        // Keywords, each of which but "center" may be followed by an offset from its edge.
        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $word = $words[$i] ?? throw new InvalidValue();
            $offset = $i + 1 < $count && $words[$i + 1] === null ? $parts[++$i] : null;
            if ($offset !== null && $word === 'center') {
                throw new InvalidValue();
            }
            $items[] = [$word, $offset === null ? null : Values::length($offset, $values)];
        }
        if (count($items) !== 2) {
            throw new InvalidValue();
        }
        [$x, $y] = $items;
        if ($x[0] === 'top' || $x[0] === 'bottom' || $y[0] === 'left' || $y[0] === 'right') {
            [$x, $y] = [$y, $x];
        }

        return [self::edge($x, self::X), self::edge($y, self::Y)];
    }

    /**
     * @param  non-empty-list<Token>  $part
     * @param  array<string, float>  $keywords
     */
    private static function along(array $part, array $keywords, ValueContext $values): Length
    {
        $word = Values::keyword($part);
        if ($word === null) {
            return Values::length($part, $values);
        }

        return new Length(0, $keywords[$word] ?? throw new InvalidValue());
    }

    /**
     * @param  array{string, Length|null}  $item
     * @param  array<string, float>  $keywords
     */
    private static function edge(array $item, array $keywords): Length
    {
        [$word, $offset] = $item;
        $percent = $keywords[$word] ?? throw new InvalidValue();
        if ($offset === null) {
            return new Length(0, $percent);
        }

        return $percent === 100.0 ? new Length(-$offset->px, 100 - $offset->percent) : $offset;
    }

    /**
     * @param  non-empty-list<non-empty-list<Token>>  $parts
     * @return 'cover'|'contain'|array{Length|null, Length|null}
     */
    private static function size(array $parts, ValueContext $values): string|array
    {
        $word = Values::keyword($parts[0]);
        if (count($parts) === 1 && ($word === 'cover' || $word === 'contain')) {
            return $word;
        }
        if (count($parts) > 2) {
            throw new InvalidValue();
        }
        $sizes = array_map(
            static fn (array $part): ?Length => Values::keyword($part) === 'auto' ? null : Values::length($part, $values, true, false),
            $parts,
        );

        return [$sizes[0], $sizes[1] ?? null];
    }

    /**
     * @param  non-empty-list<non-empty-list<Token>>  $parts
     * @return array{bool, bool}
     */
    private static function repeat(array $parts, PropertyContext $context): array
    {
        $word = Values::keyword($parts[0]);
        if (count($parts) === 1 && ($word === 'repeat-x' || $word === 'repeat-y')) {
            return [$word === 'repeat-x', $word === 'repeat-y'];
        }
        if (count($parts) > 2 || ! array_all($parts, self::isRepeat(...))) {
            throw new InvalidValue();
        }
        $words = array_map(Values::keyword(...), $parts);
        if (array_intersect($words, ['space', 'round']) !== []) {
            $context->warnings->add('"space" and "round" in "background-repeat" are not supported; treated as repeat');
        }

        return [$words[0] !== 'no-repeat', ($words[1] ?? $words[0]) !== 'no-repeat'];
    }

    /** @param non-empty-list<non-empty-list<Token>> $parts */
    private static function attachment(array $parts, PropertyContext $context): string
    {
        $word = count($parts) === 1 ? Values::keyword($parts[0]) : null;
        if (! in_array($word, ['scroll', 'fixed', 'local'], true)) {
            throw new InvalidValue();
        }
        if ($word !== 'scroll') {
            $context->warnings->add("\"background-attachment: $word\" is not supported; treated as scroll");
        }

        return 'scroll';
    }

    /** @param non-empty-list<non-empty-list<Token>> $parts */
    private static function box(array $parts): string
    {
        $word = count($parts) === 1 ? Values::keyword($parts[0]) : null;

        return $word !== null && in_array($word, self::BOXES, true) ? $word : throw new InvalidValue();
    }
}
