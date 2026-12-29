<?php

declare(strict_types=1);

namespace Papyrus\Pdf;

use Papyrus\Attachment;
use Papyrus\PdfA;

/** What a PDF keeps beside its pages: the PDF/A level it claims and the files in it. */
final readonly class Archive
{
    /**
     * @param  list<Attachment>  $attachments
     * @param  string  $xmp  Further XMP descriptions; used only with a level
     */
    public function __construct(
        public ?PdfA $level = null,
        public array $attachments = [],
        public string $xmp = '',
    ) {
    }
}
