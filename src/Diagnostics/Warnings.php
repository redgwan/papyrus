<?php

declare(strict_types=1);

namespace Papyrus\Diagnostics;

/** Collects each distinct problem once, so ignored input is never silent. */
final class Warnings
{
    private const MAX_LENGTH = 150;

    /** @var array<string, true> */
    private array $messages = [];

    public function add(string $message): void
    {
        // Messages quote document text, which must not forge log lines or flood them.
        $short = mb_substr(mb_scrub($message, 'UTF-8'), 0, self::MAX_LENGTH + 1, 'UTF-8');
        $short = preg_replace('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]+/u', ' ', $short) ?? '';
        if (mb_strlen($message, 'UTF-8') > self::MAX_LENGTH) {
            $short = mb_substr($short, 0, self::MAX_LENGTH, 'UTF-8').'…';
        }
        $this->messages[$short] = true;
    }

    /** @return list<string> */
    public function all(): array
    {
        return array_map(strval(...), array_keys($this->messages));
    }
}
