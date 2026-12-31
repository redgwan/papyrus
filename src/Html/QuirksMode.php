<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Dom\HTMLDocument;

/**
 * Whether a document is in quirks mode, as the HTML standard decides it from the doctype (13.2.6.4.1).
 * The only quirk supported is that a table does not take over text-align.
 */
final class QuirksMode
{
    public const string CSS = 'table { text-align: start }';

    /** Public identifiers from the time before HTML 4.01 and XHTML */
    private const string OLD = '~^(?:\+//Silmaril//|-//(?:AS|AdvaSoft Ltd|IETF|Metrius|Microsoft|Netscape Comm\. Corp\.|O\'Reilly and Associates|SQ|SoftQuad|SoftQuad Software|Spyglass|Sun Microsystems Corp\.|WebTechs|W3O)//DTD '
        .'|-//W3C//DTD (?:HTML (?:3 1995-03-24|3\.2|3\.2S? Draft|3\.2 Final|4\.0 Frameset|4\.0 Transitional|Experimental 19960712|Experimental 970421)|W3 HTML)//)~i';

    public static function of(HTMLDocument $document): bool
    {
        $doctype = $document->doctype;
        if ($doctype === null || strcasecmp($doctype->name, 'html') !== 0) {
            return true;
        }
        $public = $doctype->publicId;

        return preg_match(self::OLD, $public) === 1
            || in_array(strtolower($public), ['-/w3c/dtd html 4.0 transitional/en', 'html'], true)
            || strcasecmp($doctype->systemId, 'http://www.ibm.com/data/dtd/v11/ibmxhtml1-transitional.dtd') === 0
            || ($doctype->systemId === '' && preg_match('~^-//W3C//DTD HTML 4\.01 (?:Frameset|Transitional)//~i', $public) === 1);
    }
}
