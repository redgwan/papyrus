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

    /**
     * Writes through a temporary file beside the target, so that a reader never sees half a PDF.
     * An existing file keeps its permissions; a new one gets the mode a normal file would.
     */
    public function save(string $path): void
    {
        $directory = dirname($path);
        if (! is_dir($directory)) {
            throw new PapyrusException("Cannot save the PDF to \"$path\": the directory does not exist.");
        }
        if (! is_writable($directory)) {
            throw new PapyrusException("Cannot save the PDF to \"$path\": the directory is not writable.");
        }
        $mode = is_file($path) ? fileperms($path) & 0777 : 0666 & ~umask();

        $reason = 'the file could not be written';
        $temporary = false;
        set_error_handler(static function (int $number, string $message) use (&$reason): bool {
            $reason = $message;

            return true;
        });
        try {
            // tempnam() may fall back to the system temporary directory, so it is only called for a checked directory.
            $temporary = tempnam($directory, '.papyrus-');
            if ($temporary === false) {
                throw new PapyrusException("Cannot save the PDF to \"$path\": $reason.");
            }
            if (file_put_contents($temporary, $this->bytes) !== strlen($this->bytes)
                || ! chmod($temporary, $mode)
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
