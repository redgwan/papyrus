<?php

declare(strict_types=1);

namespace Papyrus\Pdf;

use Papyrus\Paint\Page;

/** Turns finished pages into a PDF. Pages arrive in order and can be released once added. */
interface PdfBackend
{
    public function addPage(Page $page): void;

    public function finish(Metadata $metadata): string;
}
