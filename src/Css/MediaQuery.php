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
            if (preg_match('/^(?:(not|only) )?(?!(?:not|only|and|or|layer)$)(-?[a-z_][a-z0-9_-]*)$/D', preg_replace('/ +/', ' ', $text) ?? '', $m) !== 1) {
                $warnings->add("Ignored malformed media query \"$text\"");

                continue;
            }
            if (in_array($m[2], ['print', 'all'], true) !== ($m[1] === 'not')) {
                return true;
            }
        }

        return false;
    }
}
