<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Diagnostics\Warnings;

/** Evaluates media types for print. Media features are reported and treated as not matching. */
final class MediaQuery
{
    /** @param list<Token> $prelude */
    public static function matches(array $prelude, Warnings $warnings): bool
    {
        if ($prelude === []) {
            return true;
        }
        foreach (Selector::split($prelude) as $query) {
            $text = strtolower(Tokenizer::serialize($query));
            if (str_contains($text, '(')) {
                $warnings->add("Ignored media query \"$text\": media features are not supported yet");

                continue;
            }
            $negated = str_starts_with($text, 'not ');
            $type = (string) preg_replace('/^(?:not|only)\s+/', '', $text);
            if (in_array($type, ['print', 'all'], true) !== $negated) {
                return true;
            }
        }

        return false;
    }
}
