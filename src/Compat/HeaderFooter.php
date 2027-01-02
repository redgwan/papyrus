<?php

declare(strict_types=1);

namespace Papyrus\Compat;

use Papyrus\Budget;
use Papyrus\PapyrusException;

/**
 * The HTML of Mpdf's headers and footers, and the boxes that put them at their margins.
 *
 * @internal
 */
final class HeaderFooter
{
    /**
     * For the boxes around headers and footers: no selector of the document's names their elements,
     * and "all" takes away what "*" and the like would give them.
     */
    private const string BOX = 'all:unset!important;';

    /** Bytes that the dates of one header or footer may add up to */
    private const int MAX_DATES = 64 * 1024;

    /** @param array<string, mixed> $margins margin_top, margin_bottom, margin_header, margin_footer */
    public function __construct(private readonly array $margins)
    {
    }

    /**
     * @param  array{bool, string}  $band
     * @param  string  $line  The side of the text form's cells that faces the page content
     */
    public function content(array $band, string $line): string
    {
        [$isHtml, $content] = $band;
        $left = self::MAX_DATES;
        $date = static function (string $format) use (&$left): string {
            $date = date($format);
            $left -= strlen($date);
            if ($left < 0) {
                throw new PapyrusException('Mpdf: the dates of a header or footer are longer than '.self::MAX_DATES.' bytes together.');
            }

            return $date;
        };
        if ($isHtml) {
            Budget::need(3 * strlen($content));
            // Dates first, then escaping, so that a format with quotes comes out right.
            $content = (string) preg_replace_callback(
                '/\{DATE ([^{}]*+)\}/',
                static fn (array $match): string => htmlspecialchars($date($match[1]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                $content,
            );

            return strtr($content, ['{PAGENO}' => '{page}', '{nb}' => '{pages}', '{nbpg}' => '{pages}']);
        }
        $parts = explode('|', $content);
        $parts = count($parts) === 3 ? $parts : ['', '', $content];
        $cells = '';
        foreach (['left', 'center', 'right'] as $i => $align) {
            $part = self::text($parts[$i], $date);
            $cells .= '<papyrus-cell style="'.self::BOX."display:table-cell!important;width:33.33%!important;text-align:$align!important;"
                ."border-$line:1px solid #000!important\">$part</papyrus-cell>";
        }

        return '<papyrus-line style="'.self::BOX.'display:table!important;width:100%!important;table-layout:fixed!important;'
            .'border-collapse:collapse!important;font-size:8pt!important;font-weight:bold!important;font-style:italic!important">'
            ."$cells</papyrus-line>";
    }

    /**
     * One part of a text header, as HTML. Placeholders count only where they are written as such:
     * character references are read in what lies between, and what they make stays text.
     *
     * @param  \Closure(string): string  $date
     */
    private static function text(string $part, \Closure $date): string
    {
        $pieces = preg_split('/(\{DATE [^{}]*+\}|\{PAGENO\}|\{nbpg\}|\{nb\}|\{pages?\})/', $part, -1, PREG_SPLIT_DELIM_CAPTURE)
            ?: throw new PapyrusException('Mpdf: the header or footer could not be read.');
        $html = $text = '';
        // Document replaces "{page}" in the text of one element, so an empty one parts the brace from the rest.
        $flush = static function () use (&$html, &$text): void {
            $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html .= preg_replace('/\{(?=pages?\})/', '{<papyrus-gap style="'.self::BOX.'"></papyrus-gap>', $escaped);
            $text = '';
        };
        foreach ($pieces as $i => $piece) {
            if ($i % 2 === 0) {
                $text .= html_entity_decode($piece, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            } elseif (str_starts_with($piece, '{DATE ')) {
                // The format is taken as written, as it was counted against its limit.
                $text .= $date(substr($piece, 6, -1));
            } else {
                $flush();
                $html .= $piece === '{PAGENO}' || $piece === '{page}' ? '{page}' : '{pages}';
            }
        }
        $flush();

        return $html;
    }

    /** As high as the top margin, so that the header starts margin_header below the edge of the page. */
    public function headerBox(string $content): string
    {
        return sprintf(
            '<papyrus-band style="%sdisplay:block!important;box-sizing:border-box!important;'
            .'padding-top:%.4Fmm!important;min-height:%.4Fmm!important">',
            self::BOX,
            $this->margins['margin_header'],
            $this->margins['margin_top'],
        ).$content.'</papyrus-band>';
    }

    /** As high as the bottom margin, with the footer ending margin_footer above the edge of the page. */
    public function footerBox(string $content): string
    {
        return sprintf(
            '<papyrus-band style="%sdisplay:table!important;width:100%%!important;height:%.4Fmm!important;'
            .'border-collapse:collapse!important"><papyrus-cell style="%sdisplay:table-cell!important;'
            .'vertical-align:bottom!important;padding-bottom:%.4Fmm!important">',
            self::BOX,
            $this->margins['margin_bottom'],
            self::BOX,
            $this->margins['margin_footer'],
        ).$content.'</papyrus-cell></papyrus-band>';
    }
}
