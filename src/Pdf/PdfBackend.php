<?php

declare(strict_types=1);

namespace Papyrus\Pdf;

use Papyrus\Paint\Page;

/** Turns finished pages into a PDF. Pages arrive in order and can be released once added. */
interface PdfBackend
{
    public function addPage(Page $page): void;

    /**
     * The number the last page shows, when its document numbers pages itself.
     *
     * @param  string  $style  The list style it is shown in
     * @param  bool  $chosen  Whether the caller chose the style, which then matters by itself
     */
    public function numberPage(int $number, string $style, bool $chosen = false): void;

    public function finish(Metadata $metadata): string;
}
