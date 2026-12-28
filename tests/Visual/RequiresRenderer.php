<?php

declare(strict_types=1);

namespace Papyrus\Tests\Visual;

use Papyrus\Tests\EndToEnd\PdfInspector;

/** Skips without pdftoppm or gd, except in CI, where a missing tool must not pass unseen. */
trait RequiresRenderer
{
    protected function setUp(): void
    {
        $missing = array_keys(array_filter([
            'pdftoppm (poppler-utils)' => ! PdfInspector::has('pdftoppm'),
            'the gd extension' => ! extension_loaded('gd'),
        ]));
        if ($missing === []) {
            return;
        }
        $message = 'Visual tests need '.implode(' and ', $missing);
        if ((string) getenv('CI') !== '') {
            self::fail($message);
        }
        self::markTestSkipped($message);
    }
}
