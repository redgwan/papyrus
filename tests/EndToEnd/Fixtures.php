<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Document;
use Papyrus\Papyrus;

/** The documents of this suite and how each one is rendered. */
final class Fixtures
{
    public const string DIRECTORY = __DIR__.'/fixtures';

    /** name => [pages, top margin in mm, bottom margin in mm] */
    public const array ALL = [
        'invoice' => [1, 20, 20],
        'letter' => [2, 15, 28],
        'report' => [5, 18, 18],
        'multilingual' => [2, 20, 20],
        'features' => [2, 16, 16],
        'barcodes' => [1, 20, 20],
    ];

    public static function document(string $name): Document
    {
        $document = Papyrus::file(self::DIRECTORY."/$name.html")->created(new \DateTimeImmutable('2025-01-01T00:00:00Z'));
        if ($name === 'letter') {
            $document->footer('<p style="text-align: center">Rowan Allotment Society · Page {page} of {pages}</p>');
        }

        return $document;
    }
}
