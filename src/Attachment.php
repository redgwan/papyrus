<?php

declare(strict_types=1);

namespace Papyrus;

/** A file to store inside the PDF. Its size is checked against Limits when the PDF is made. */
final readonly class Attachment
{
    public const int MAX_NAME_BYTES = 255;

    private const int MAX_DESCRIPTION_BYTES = 1000;

    /**
     * @param  string  $name  A file name in UTF-8 without folders, such as "terms.pdf"
     * @param  string  $contents  The bytes of the file
     * @param  \DateTimeImmutable|null  $modified  When the file was last changed; by default the date of the document
     *
     * @throws PapyrusException when the name, type or description cannot be stored
     */
    public function __construct(
        public string $name,
        public string $contents,
        public string $mimeType = 'application/octet-stream',
        public ?string $description = null,
        public AfRelationship $relationship = AfRelationship::Unspecified,
        public ?\DateTimeImmutable $modified = null,
    ) {
        if (strlen($name) > self::MAX_NAME_BYTES) {
            throw new PapyrusException('An attachment name may have at most '.self::MAX_NAME_BYTES.' bytes.');
        }
        // Readers save an attachment under this name, so it must not lead out of a folder or
        // hide what it is with controls or characters that turn the text around.
        if (! mb_check_encoding($name, 'UTF-8') || in_array($name, ['', '.', '..'], true)
            || preg_match('~[/\\\\\p{Cc}\x{AD}\x{61C}\x{180E}\x{200B}\x{200E}\x{200F}\x{2028}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{206F}\x{FEFF}]~u', $name) !== 0) {
            throw new PapyrusException('An attachment name must be a plain file name in UTF-8, without "/", "\\", control or invisible characters.');
        }
        if ($modified !== null) {
            self::checkYear($modified);
        }
        // RFC 6838 names; a PDF name has room for 127 bytes.
        if (strlen($mimeType) > 127 || preg_match('~^[a-z0-9][a-z0-9!#$&^_.+-]*/[a-z0-9][a-z0-9!#$&^_.+-]*$~iD', $mimeType) !== 1) {
            throw new PapyrusException('An attachment type must be a MIME type such as "text/xml".');
        }
        if ($description !== null && (strlen($description) > self::MAX_DESCRIPTION_BYTES || ! mb_check_encoding($description, 'UTF-8'))) {
            throw new PapyrusException('An attachment description must be UTF-8 of at most '.self::MAX_DESCRIPTION_BYTES.' bytes.');
        }
    }

    /** @internal PDF and XMP write a year in four digits. */
    public static function checkYear(\DateTimeImmutable $date): void
    {
        foreach ([$date, $date->setTimezone(new \DateTimeZone('UTC'))] as $moment) {
            $year = (int) $moment->format('Y');
            if ($year < 1 || $year > 9999) {
                throw new PapyrusException('A date needs a year from 1 to 9999.');
            }
        }
    }
}
