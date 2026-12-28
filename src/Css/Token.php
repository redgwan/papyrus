<?php

declare(strict_types=1);

namespace Papyrus\Css;

final readonly class Token
{
    /**
     * @param  string  $type  ws, ident, function, at, hash, string, url, number, percentage,
     *                        dimension, bad-string, bad-url, cdo, cdc, or the punctuation
     *                        character itself
     * @param  string  $raw  Source text, used to rebuild selectors
     */
    public function __construct(
        public string $type,
        public string $raw,
        public string $value = '',
        public float $number = 0.0,
        /** For a URL: the folder of the stylesheet it was written in */
        public string $directory = '',
    ) {
    }

    public function isIdent(string $name): bool
    {
        return $this->type === 'ident' && strtolower($this->value) === $name;
    }
}
