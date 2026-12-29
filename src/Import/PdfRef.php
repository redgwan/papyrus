<?php

declare(strict_types=1);

namespace Papyrus\Import;

/** An indirect reference. The generation is not kept: a file has one live object per number. @internal */
final readonly class PdfRef
{
    public function __construct(public int $number)
    {
    }
}
