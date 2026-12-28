<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Dom\HTMLDocument;
use Papyrus\Css\StyleSheet;

/** A parsed document with its author stylesheet and metadata. */
final readonly class LoadedDocument
{
    public function __construct(
        public HTMLDocument $document,
        public StyleSheet $styles,
        public string $title = '',
        public string $language = '',
        public string $author = '',
        public string $description = '',
        public string $keywords = '',
    ) {
    }
}
