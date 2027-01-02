<?php

declare(strict_types=1);

namespace Papyrus;

/** Entry points. Each returns a Document to configure and render. */
final class Papyrus
{
    /** @param string|null $baseDir Where relative URLs in the HTML are read from; null reads no files */
    public static function html(string $html, ?string $baseDir = null): Document
    {
        return new Document($html, $baseDir);
    }

    /** Reads an HTML file. Relative URLs are read from its directory only. */
    public static function file(string $path): Document
    {
        $real = is_file($path) && is_readable($path) ? realpath($path) : false;
        $html = $real === false ? false : file_get_contents($real);
        if ($real === false || $html === false) {
            throw new PapyrusException("Cannot read the HTML file \"$path\".");
        }

        return new Document($html, dirname($real));
    }
}
