<?php

declare(strict_types=1);

namespace Papyrus\Pdf;

use Papyrus\Budget;
use Papyrus\Pdf\Engine\FormXObject;
use Papyrus\Pdf\Engine\Page;
use Papyrus\Pdf\Engine\Writer;

/**
 * A vector picture as a form XObject, in the units of the drawing with y downwards. What shows
 * it places, sizes and clips it, so it is not clipped here.
 *
 * @internal
 */
final class DrawingForm implements FormXObject
{
    public function __construct(private readonly Page $canvas)
    {
    }

    public function canvas(): Page
    {
        return $this->canvas;
    }

    public function register(Writer $writer, string $resources): int
    {
        $content = $this->canvas->buildContentStream();
        // A drawing can be many megabytes, which compressing and writing it hold several times.
        Budget::need(2 * strlen($content));
        $content = (string) gzcompress($content, 6);

        return $writer->addObject(sprintf(
            "<< /Type /XObject /Subtype /Form /BBox [-100000 -100000 100000 100000] /Resources %s /Filter /FlateDecode /Length %d >>\nstream\n%s\nendstream",
            $resources,
            strlen($content),
            $content,
        ));
    }
}
