<?php

declare(strict_types=1);

namespace Papyrus;

/**
 * An existing PDF to take pages from. The file is read by render(), which treats its contents
 * as untrusted; the path is the caller's choice and is not restricted to the base directory.
 */
final readonly class PdfSource
{
    private function __construct(private ?string $path, private ?string $bytes, public string $name)
    {
    }

    public static function file(string $path): self
    {
        $name = self::printable(basename($path));
        // No "phar://", "http://" and the like, and no UNC path, which would reach another machine.
        if (preg_match('~^(?:[a-z][a-z0-9+.-]+:|[\\\\/]{2})~i', $path) === 1 || str_contains($path, "\0") || ! is_file($path) || ! is_readable($path)) {
            throw new PapyrusException("The PDF file \"$name\" cannot be read.");
        }

        return new self($path, null, $name);
    }

    /** @param string $name What messages call it */
    public static function bytes(string $bytes, string $name = 'PDF'): self
    {
        return new self(null, $bytes, self::printable($name));
    }

    /** @internal */
    public function read(int $limit): string
    {
        $bytes = $this->bytes;
        if ($this->path !== null) {
            Budget::need(min($limit, (int) @filesize($this->path)));
            // One byte more than allowed, so that a larger file is noticed.
            $bytes = @file_get_contents($this->path, length: max(1, $limit + 1));
            if ($bytes === false) {
                throw new PapyrusException("The PDF file \"{$this->name}\" cannot be read.");
            }
        }
        if (strlen((string) $bytes) > $limit) {
            throw new PapyrusException("{$this->name}: the PDF is larger than Limits::\$maxImportBytes.");
        }

        return (string) $bytes;
    }

    private static function printable(string $name): string
    {
        return mb_strcut((string) preg_replace('/[\p{C}]/u', '', mb_scrub($name, 'UTF-8')), 0, 100, 'UTF-8');
    }
}
