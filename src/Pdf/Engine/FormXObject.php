<?php

declare(strict_types=1);

namespace Papyrus\Pdf\Engine;

/**
 * A drawing that pages refer to, stored once however many do. Added by Papyrus; not part of
 * php-pdf.
 *
 * @internal
 */
interface FormXObject
{
    /** A page whose fonts and images the form draws with; null if it brings its own resources. */
    public function canvas(): ?Page;

    /**
     * Writes the form and what it needs.
     *
     * @param  string  $resources  The resource dictionary of canvas()
     * @return int The object id of the form
     */
    public function register(Writer $writer, string $resources): int;
}
