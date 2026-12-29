<?php

declare(strict_types=1);

namespace Papyrus\Compat;

/** Where Mpdf::Output() sends the file, under the names mPDF's documentation gives them. */
final class Destination
{
    public const string INLINE = 'I';
    public const string DOWNLOAD = 'D';
    public const string FILE = 'F';
    public const string STRING_RETURN = 'S';
}
