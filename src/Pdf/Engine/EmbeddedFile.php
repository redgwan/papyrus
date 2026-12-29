<?php

declare(strict_types=1);

namespace Papyrus\Pdf\Engine;

use Papyrus\Budget;

/**
 * A file stored in a PDF: its file specification and stream (ISO 32000-1 §7.11.4), with the
 * relationship and date that PDF/A-3 asks for (ISO 19005-3 §6.8).
 *
 * @internal
 */
final readonly class EmbeddedFile
{
    public function __construct(
        public string $name,
        public string $bytes,
        public ?string $mimeType,
        public ?string $description,
        public string $relationship,
        /** A PDF date */
        public ?string $modified,
    ) {
    }

    /**
     * @param  string  $unicodeName  The name as a PDF text string
     * @param  \Closure(string): string  $textString
     * @return int The object number of the file specification
     */
    public function write(Writer $writer, string $unicodeName, \Closure $textString): int
    {
        $size = strlen($this->bytes);
        // The compressed copy, the object and the finished file.
        Budget::need(3 * $size);
        $compressed = (string) gzcompress($this->bytes, 6);
        $subtype = $this->mimeType === null ? '' : ' /Subtype /'.preg_replace_callback(
            '/[^A-Za-z0-9]/',
            static fn (array $m): string => sprintf('#%02X', ord($m[0])),
            $this->mimeType,
        );
        $streamId = $writer->addObject(sprintf(
            "<< /Type /EmbeddedFile%s /Filter /FlateDecode /Length %d /Params << /Size %d%s >> >>\nstream\n%s\nendstream",
            $subtype,
            strlen($compressed),
            $size,
            $this->modified === null ? '' : ' /ModDate '.$textString($this->modified),
            $compressed,
        ));
        // /F is read by old software; a name outside ASCII is carried by /UF.
        $ascii = (string) preg_replace('/[^\x20-\x7E]/u', '_', $this->name);

        return $writer->addObject(sprintf(
            '<< /Type /Filespec /F %s /UF %s /AFRelationship /%s%s /EF << /F %d 0 R /UF %d 0 R >> >>',
            $textString($ascii),
            $unicodeName,
            $this->relationship,
            $this->description === null ? '' : ' /Desc '.$textString($this->description),
            $streamId,
            $streamId,
        ));
    }
}
