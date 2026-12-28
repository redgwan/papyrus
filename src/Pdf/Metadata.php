<?php

declare(strict_types=1);

namespace Papyrus\Pdf;

final readonly class Metadata
{
    public function __construct(
        public ?string $title = null,
        public ?string $author = null,
        public ?string $subject = null,
        public ?string $keywords = null,
        public ?string $language = null,
        public ?\DateTimeImmutable $created = null,
    ) {
    }
}
