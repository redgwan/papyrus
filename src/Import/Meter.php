<?php

declare(strict_types=1);

namespace Papyrus\Import;

use Papyrus\Budget;
use Papyrus\Limits;
use Papyrus\PapyrusException;

/**
 * What reading imported files has cost so far, over all files of one document. Offsets in a
 * file can be chosen so that the same bytes are read again and again, so the work is counted
 * and not only the size.
 *
 * @internal
 */
final class Meter
{
    private int $fileBytes = 0;

    private int $values = 0;

    private int $lexed = 0;

    private int $decoded = 0;

    public function __construct(public readonly Limits $limits)
    {
    }

    public function file(int $bytes): void
    {
        $this->fileBytes += $bytes;
        if ($this->fileBytes > $this->limits->maxImportBytes) {
            throw new PapyrusException('The imported PDF files are too large (Limits::$maxImportBytes).');
        }
    }

    /** Every parsed value takes memory, whether or not it is kept. */
    public function value(): void
    {
        if (++$this->values > $this->limits->maxImportValues) {
            throw new PapyrusException('The imported PDF files hold too many values (Limits::$maxImportValues).');
        }
        if (($this->values & 511) === 0) {
            Budget::check();
        }
    }

    public function lexed(int $bytes): void
    {
        $this->lexed += $bytes;
        if ($this->lexed > 8 * $this->limits->maxImportBytes) {
            throw new PapyrusException('The imported PDF makes the same data be read too often.');
        }
    }

    public function decoded(int $bytes): void
    {
        $this->decoded += $bytes;
        if ($this->decoded > $this->limits->maxImportDecodedBytes) {
            throw new PapyrusException('The streams of the imported PDF files are too large when unpacked (Limits::$maxImportDecodedBytes).');
        }
    }
}
