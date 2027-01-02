<?php

declare(strict_types=1);

namespace Papyrus\Compat;

/** What the second argument of Mpdf::WriteHTML() means. */
final class HTMLParserMode
{
    public const int DEFAULT_MODE = 0;
    public const int HEADER_CSS = 1;
    public const int HTML_BODY = 2;
}
