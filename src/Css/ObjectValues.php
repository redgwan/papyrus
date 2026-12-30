<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Style\Length;

/**
 * "object-fit" and "object-position". The position takes the forms of background-position with one,
 * two or four values; browsers reject three values for object-position, though background-position takes them.
 */
final class ObjectValues
{
    private const array FITS = ['fill', 'contain', 'cover', 'none', 'scale-down'];

    /** @param list<Token> $value */
    public static function fit(array $value): string
    {
        $word = Values::keyword($value);

        return $word !== null && in_array($word, self::FITS, true) ? $word : throw new InvalidValue();
    }

    /**
     * @param  list<Token>  $value
     * @return array{Length, Length}
     */
    public static function position(array $value, ValueContext $values): array
    {
        $parts = Values::components($value);
        if ($parts === [] || count($parts) === 3) {
            throw new InvalidValue();
        }

        return BackgroundValues::position($parts, $values);
    }
}
