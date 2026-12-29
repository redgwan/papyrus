<?php

declare(strict_types=1);

namespace Papyrus\Pdf;

use Papyrus\Pdf\Engine\FormXObject;
use Papyrus\Pdf\Engine\Page;
use Papyrus\Pdf\Engine\Writer;

/** A drawing of our own as a form XObject, painted as one group so that opacity applies to the whole. @internal */
final class CanvasForm implements FormXObject
{
    public function __construct(private readonly Page $canvas, public readonly float $width, public readonly float $height)
    {
    }

    public function canvas(): Page
    {
        return $this->canvas;
    }

    public function register(Writer $writer, string $resources): int
    {
        $content = (string) gzcompress($this->canvas->buildContentStream(), 6);

        return $writer->addObject(sprintf(
            "<< /Type /XObject /Subtype /Form /BBox [0 0 %.4F %.4F] /Resources %s /Group << /S /Transparency >> /Filter /FlateDecode /Length %d >>\nstream\n%s\nendstream",
            $this->width,
            $this->height,
            $resources,
            strlen($content),
            $content,
        ));
    }
}
