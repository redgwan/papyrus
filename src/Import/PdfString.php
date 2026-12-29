<?php

declare(strict_types=1);

namespace Papyrus\Import;

/** @internal */
final readonly class PdfString
{
    public function __construct(public string $bytes)
    {
    }
}
