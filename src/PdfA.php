<?php

declare(strict_types=1);

namespace Papyrus;

/**
 * The PDF/A conformance that a document claims: ISO 19005-2 or -3, level B (looks the same
 * in the long run) or U (B, and every character has a Unicode value). Only part 3 may carry
 * attachments that are not PDF/A files themselves.
 */
enum PdfA: string
{
    case A2b = '2B';
    case A2u = '2U';
    case A3b = '3B';
    case A3u = '3U';

    public function part(): int
    {
        return (int) $this->value[0];
    }

    public function conformance(): string
    {
        return $this->value[1];
    }
}
