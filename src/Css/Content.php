<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Diagnostics\Warnings;

/**
 * The "content" property of ::before and ::after.
 *
 * @phpstan-type Parts list<array{'string'|'attr', string}>
 */
final class Content
{
    /**
     * @param  list<Token>  $value
     * @return Parts|null null generates no box
     */
    public static function parse(array $value, Warnings $warnings): ?array
    {
        if (in_array(Values::keyword($value), ['none', 'normal'], true)) {
            return null;
        }
        $parts = [];
        $components = Values::components($value);
        if ($components === []) {
            throw new InvalidValue();
        }
        foreach ($components as $component) {
            $first = $component[0];
            if ($first->type === 'string') {
                $parts[] = ['string', $first->value];
            } elseif ($first->type === 'function' && $first->value === 'attr') {
                $name = Parser::trim(array_slice($component, 1, -1));
                if (count($name) !== 1 || $name[0]->type !== 'ident') {
                    throw new InvalidValue();
                }
                $parts[] = ['attr', $name[0]->value];
            } elseif ($first->type === 'function' && in_array($first->value, ['counter', 'counters'], true)) {
                $warnings->add("Ignored unsupported function {$first->value}() in \"content\"");
            } else {
                $parts[] = ['string', match (Values::keyword($component)) {
                    'open-quote' => "\u{201C}",
                    'close-quote' => "\u{201D}",
                    'no-open-quote', 'no-close-quote' => '',
                    default => throw new InvalidValue(),
                }];
            }
        }

        return $parts;
    }
}
