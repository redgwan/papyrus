<?php

declare(strict_types=1);

namespace Papyrus;

/** A rendered PDF, its page count and the problems that were ignored on the way. */
final readonly class PdfResult
{
    /** @param list<string> $warnings */
    public function __construct(private string $bytes, private int $pages, private array $warnings)
    {
    }

    public function bytes(): string
    {
        return $this->bytes;
    }

    public function pageCount(): int
    {
        return $this->pages;
    }

    /** @return list<string> */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /** Writes through a temporary file beside the target, so that a reader never sees half a PDF. */
    public function save(string $path): void
    {
        $reason = 'the file could not be written';
        $temporary = false;
        set_error_handler(static function (int $number, string $message) use (&$reason): bool {
            $reason = $message;

            return true;
        });
        try {
            $temporary = tempnam(dirname($path), '.papyrus-');
            if ($temporary === false) {
                throw new PapyrusException("Cannot save the PDF to \"$path\": $reason.");
            }
            if (file_put_contents($temporary, $this->bytes) !== strlen($this->bytes)
                || ! chmod($temporary, 0644)
                || ! rename($temporary, $path)) {
                throw new PapyrusException("Cannot save the PDF to \"$path\": $reason.");
            }
        } finally {
            if (is_string($temporary) && is_file($temporary)) {
                unlink($temporary);
            }
            restore_error_handler();
        }
    }
}
