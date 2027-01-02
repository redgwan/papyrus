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
        // Dates first, then escaping, so that a format with quotes comes out right.
        $dates = static function (string $text, bool $escape) use (&$left): string {
            return (string) preg_replace_callback('/\{DATE ([^{}]*+)\}/', static function (array $match) use (&$left, $escape): string {
                $date = date($match[1]);
                $left -= strlen($date);
                if ($left < 0) {
                    throw new PapyrusException('Mpdf: the dates of a header or footer are longer than '.self::MAX_DATES.' bytes together.');
                }

                return $escape ? htmlspecialchars($date, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $date;
            }, $text);
        };
        $numbers = ['{PAGENO}' => '{page}', '{nb}' => '{pages}', '{nbpg}' => '{pages}'];
        if ($isHtml) {
            Budget::need(3 * strlen($content));

            return strtr($dates($content, true), $numbers);
        }
        $parts = explode('|', $content);
        $parts = count($parts) === 3 ? $parts : ['', '', $content];
        $cells = '';
        foreach (['left', 'center', 'right'] as $i => $align) {
            // The text is not HTML, but "&copy;" and the like stand for their characters. Read
            // after splitting, so that "&#124;" is a "|" in the text.
            $part = html_entity_decode($parts[$i], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $part = strtr(htmlspecialchars($dates($part, false), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $numbers);
            $cells .= '<papyrus-cell style="'.self::BOX."display:table-cell!important;width:33.33%!important;text-align:$align!important;"
                ."border-$line:1px solid #000!important\">$part</papyrus-cell>";
        }

        return '<papyrus-line style="'.self::BOX.'display:table!important;width:100%!important;table-layout:fixed!important;'
            .'border-collapse:collapse!important;font-size:8pt!important;font-weight:bold!important;font-style:italic!important">'
            ."$cells</papyrus-line>";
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
