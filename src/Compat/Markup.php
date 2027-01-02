<?php

declare(strict_types=1);

namespace Papyrus\Compat;

use Papyrus\Budget;
use Papyrus\PapyrusException;

/**
 * How the adapter reads the HTML it is given: by patterns, before the parser sees it.
 *
 * @internal
 */
final class Markup
{
    /**
     * What follows a tag name, up to the ">". Like every pattern below it ends at the end of the
     * input too: a match that failed there would be tried again from each "<", in quadratic time.
     */
    private const string ATTRIBUTES = '(?:[^>=]++|=\s*+(?:"[^"]*+(?:"|\z)|\'[^\']*+(?:\'|\z))?+)*+(?:>|\z)';

    private const string COMMENT = '<!--(?:-?>|(?:[^-]++|-(?!-!?>))*+(?:--!?>|\z))';

    /** A tag that really ends: its quotes are closed and a ">" follows them */
    private const string CLOSED_TAG = '~\A<(?:[^>=]++|=\s*+(?:"[^"]*+"|\'[^\']*+\'|(?![\s"\'])))*+>~';

    /**
     * "<!--mpdf ... mpdf-->", which may hold whole comments but no other "-->". Nothing in it reaches
     * past the next "<!--mpdf", so that many which are never closed are read in linear time.
     */
    private const string MPDF_COMMENT = '(?-i:<!--mpdf(?=[\s<])(?<mpdf>(?:[^<\-m]++'
        .'|<!--(?!mpdf)(?:[^<\-]++|<(?!!--mpdf)|-(?!->))*+-->'
        .'|<(?!!--)|-(?!->)|m(?!pdf-->))*+)(?<=[\s>])mpdf-->)';

    /**
     * Comments, doctypes, elements whose content is text, and tags. Attributes are consumed with
     * their tag, so that nothing written inside one is taken for markup.
     */
    private const string MARKUP = '~'.self::COMMENT
        .'|<[!?][^>]*+(?:>|\z)'
        // As a whole: inside, "<style/>" and "<title/>" close themselves, unlike in HTML.
        .'|<(?<foreign>svg|math)(?=[\s/>])'.self::ATTRIBUTES.'(?<!/>)'
        .'(?:[^<]++|<(?!/\k<foreign>[\s/>]))*+(?<last></\k<foreign>'.self::ATTRIBUTES.')?+'
        .'|<(?<raw>style|script|textarea|title|template|xmp|iframe|noembed|noframes)(?=[\s/>])'.self::ATTRIBUTES
        .'(?:[^<]++|<(?!/\k<raw>[\s/>]))*+(?<end></\k<raw>'.self::ATTRIBUTES.')?+'
        .'|<(?<slash>/?+)(?<name>[a-z][^\s/>]*+)(?<attributes>'.self::ATTRIBUTES.')~i';

    /**
     * Calls $visit for each comment, raw text element and tag, and puts what it returns in place.
     *
     * @param  \Closure(array<int|string, string>): string  $visit
     */
    public static function scan(string $html, \Closure $visit): string
    {
        $result = preg_replace_callback(self::MARKUP, static function (array $match) use ($visit): string {
            Budget::check();

            return $visit($match);
        }, $html);

        return $result ?? throw new PapyrusException('Mpdf: the HTML could not be read.');
    }

    public static function isClosed(string $tag): bool
    {
        return preg_match(self::CLOSED_TAG, $tag) === 1;
    }

    /**
     * mPDF reads what stands in "<!--mpdf ... mpdf-->", which hides its tags from browsers: both
     * markers are taken away, with white space or a tag between them and the word, and what lies
     * between is read, comments of its own included. Any other comment stays one.
     */
    public static function uncomment(string $html): string
    {
        if (! str_contains($html, '<!--mpdf')) {
            return $html;
        }

        $read = preg_replace_callback('~'.self::MPDF_COMMENT.'|'.substr(self::MARKUP, 1), static function (array $match): string {
            Budget::check();

            return ($match['mpdf'] ?? '') !== '' ? trim($match['mpdf']) : $match[0];
        }, $html);

        return $read ?? throw new PapyrusException('Mpdf: the HTML could not be read.');
    }

    /**
     * How many bytes closeBarcode() adds at most. To be counted before anything is copied: a text
     * of nothing but barcodes doubles. Read in pieces, so that no copy of the whole is made.
     */
    public static function barcodeBytes(string $html): int
    {
        $count = 0;
        for ($at = 0, $length = strlen($html); $at < $length; $at += 65536) {
            // Seven bytes more, so that a name across two pieces is counted, and only once.
            $count += substr_count(strtolower(substr($html, $at, 65536 + 7)), '<barcode');
        }

        return $count * strlen('</barcode>');
    }

    /**
     * mPDF's <barcode /> has no content, but the HTML parser ignores the "/" and would put what
     * follows inside it. A "</barcode>" that the document has itself is then ignored.
     *
     * @param  array<int|string, string>  $match
     */
    public static function closeBarcode(array $match): string
    {
        $opens = strtolower($match['name'] ?? '') === 'barcode' && $match['slash'] === '' && self::isClosed($match[0]);

        return $opens ? $match[0].'</barcode>' : $match[0];
    }

    /** The style and link elements, each closed, so that they can be repeated elsewhere. */
    public static function stylesIn(string $html): string
    {
        $styles = '';
        self::scan($html, static function (array $match) use (&$styles): string {
            // A tag that never ends is dropped by the parser, and here it would swallow what follows.
            if (strtolower($match['raw'] ?? '') === 'style' && self::isClosed($match[0])) {
                $end = $match['end'] ?? '';
                $styles .= self::isClosed($end) ? $match[0] : substr($match[0], 0, strlen($match[0]) - strlen($end)).'</style>';
            } elseif (strtolower($match['name'] ?? '') === 'link' && $match['slash'] === '' && self::isClosed($match[0])) {
                $styles .= $match[0];
            }

            return $match[0];
        });

        return $styles;
    }
}
