<?php

declare(strict_types=1);

namespace Papyrus\Import;

/** A stream's dictionary and where its bytes are, so that they are not copied until needed. @internal */
final readonly class PdfStream
{
    public function __construct(public PdfDict $dict, private string $data, private int $start, public int $length)
    {
    }

    public function raw(): string
    {
        return substr($this->data, $this->start, $this->length);
    }
}
