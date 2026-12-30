<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Style\BoxShadow;

/** The "box-shadow" property. */
final class ShadowValues
{
    public const int MAX_SHADOWS = 16;

    /**
     * @param  list<Token>  $value
     * @return list<BoxShadow>
     */
    public static function parse(array $value, PropertyContext $context): array
    {
        if (Values::keyword($value) === 'none') {
            return [];
        }
        $layers = Selector::split($value);
        if (count($layers) > self::MAX_SHADOWS) {
            $context->warnings->add('Only the first '.self::MAX_SHADOWS.' shadows are drawn');
            $layers = array_slice($layers, 0, self::MAX_SHADOWS);
        }

        return array_map(static fn (array $layer): BoxShadow => self::shadow(Values::components($layer), $context), $layers);
    }

    /** @param list<non-empty-list<Token>> $parts */
    private static function shadow(array $parts, PropertyContext $context): BoxShadow
    {
        $inset = false;
        $color = null;
        $lengths = [];
        // The lengths stand together; the colour and "inset" come before or after them.
        $done = false;
        foreach ($parts as $part) {
            if (Values::keyword($part) === 'inset' && ! $inset) {
                $inset = true;
                $done = $lengths !== [];

                continue;
            }
            try {
                $length = Values::length($part, $context->values, false)->px;
            } catch (InvalidValue) {
                if ($color !== null) {
                    throw new InvalidValue();
                }
                $color = Values::color($part, $context->currentColor);
                $done = $lengths !== [];

                continue;
            }
            if ($done) {
                throw new InvalidValue();
            }
            $lengths[] = $length;
        }
        if (count($lengths) < 2 || count($lengths) > 4 || ($lengths[2] ?? 0.0) < 0) {
            throw new InvalidValue();
        }

        return new BoxShadow($lengths[0], $lengths[1], $lengths[2] ?? 0.0, $lengths[3] ?? 0.0, $color ?? $context->currentColor, $inset);
    }
}
