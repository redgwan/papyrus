<?php

declare(strict_types=1);

namespace Papyrus\Diagnostics;

/** Collects each distinct problem once, so ignored input is never silent. */
final class Warnings
{
    private const MAX_LENGTH = 300;

    /** Far more than anyone reads; hostile input could give one for every element. */
    private const MAX_COUNT = 1000;

    /** @var array<string, true> */
    private array $messages = [];

    public function add(string $message): void
    {
        if (count($this->messages) > self::MAX_COUNT) {
            return;
        }
        // Enough for the length below, without copying a text of many megabytes.
        $message = mb_strcut($message, 0, 4 * self::MAX_LENGTH + 4, 'UTF-8');
        // Messages quote document text, which must not forge log lines or flood them.
        $short = mb_substr(mb_scrub($message, 'UTF-8'), 0, self::MAX_LENGTH + 1, 'UTF-8');
        $short = preg_replace('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]+/u', ' ', $short) ?? '';
        if (mb_strlen($message, 'UTF-8') > self::MAX_LENGTH) {
            $short = mb_substr($short, 0, self::MAX_LENGTH, 'UTF-8').'…';
        }
        if (count($this->messages) === self::MAX_COUNT && ! isset($this->messages[$short])) {
            $short = 'There are more warnings, which are not listed.';
        }
        $this->messages[$short] = true;
    }

    /** @return list<string> */
    public function all(): array
    {
        return array_map(strval(...), array_keys($this->messages));
    }
}
