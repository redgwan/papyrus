<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Papyrus;
use Papyrus\Tests\EndToEnd\PdfInspector;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Random documents with positioned boxes and inline-blocks, on random page heights: every word of
 * the flow stands on the paper once, every word of a fixed box once on every page, and what is
 * positioned in a repeated table header as often as the header is shown.
 * PAPYRUS_POSITION_DOCUMENTS=2000 makes a long run of it, and PAPYRUS_POSITION_SEED=n starts elsewhere.
 */
final class PositioningFuzzTest extends TestCase
{
    private Randomizer $random;

    private int $words = 0;

    /** @var list<string> */
    private array $fixed = [];

    /** @var array<string, string> Words positioned in a table header, each with a plain word of that header */
    private array $headers = [];

    #[Test]
    public function no_word_is_lost_or_shown_twice(): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
        $from = (int) (getenv('PAPYRUS_POSITION_SEED') ?: 1);
        $count = (int) (getenv('PAPYRUS_POSITION_DOCUMENTS') ?: 120);
        for ($seed = $from; $seed < $from + $count; $seed++) {
            $this->check($seed);
        }
    }

    private function check(int $seed): void
    {
        $this->random = new Randomizer(new Mt19937($seed));
        $this->words = 0;
        $this->fixed = [];
        $this->headers = [];
        $body = $this->blocks(0);
        $height = $this->random->getInt(60, 260);
        // Wide margins keep on the paper what sticks out of the page area, such as an inline-block
        // in an inline element that is higher than a page and runs off it, with a warning.
        $html = '<!DOCTYPE html><style>@page { size: 2000px '.($height + 6300).'px; margin: 300px 700px 6000px }
            body { margin: 0; font-size: 10px; line-height: 14px } p { margin: 3px 0 } td { padding: 1px }</style>'.$body;
        $pages = PdfInspector::pages(Papyrus::html($html)->render()->bytes());

        $seen = [];
        foreach ($pages as $number => ['words' => $words]) {
            // Words that overlap come out joined or cut in two, in the order they are painted.
            preg_match_all('/w\d+\./', implode('', array_column($words, 'text')), $matches);
            foreach ($matches[0] as $name) {
                $seen[$name][] = $number;
            }
        }
        for ($i = 0; $i < $this->words; $i++) {
            $word = "w$i.";
            if (isset($this->headers[$word])) {
                // Not always on the same page: a header in an inline-block may run off the page.
                self::assertCount(count($seen[$this->headers[$word]] ?? []), $seen[$word] ?? [], "seed $seed, $word on pages of $height: $body");

                continue;
            }
            if (in_array($word, $this->headers, true)) {
                self::assertSame(array_values(array_unique($seen[$word] ?? [])), $seen[$word] ?? [], "seed $seed, $word twice on a page of $height: $body");
                self::assertNotSame([], $seen[$word] ?? [], "seed $seed, $word is lost on pages of $height: $body");

                continue;
            }
            $expected = in_array($word, $this->fixed, true) ? count($pages) : 1;
            self::assertCount($expected, $seen[$word] ?? [], "seed $seed, $word on pages of $height: $body");
        }
    }

    private function word(): string
    {
        return 'w'.($this->words++).'.';
    }

    /** @param list<string> $of */
    private function one(array $of): string
    {
        return $of[$this->random->getInt(0, count($of) - 1)];
    }

    private function blocks(int $depth): string
    {
        $html = '';
        for ($i = $this->random->getInt(1, $depth === 0 ? 6 : 3); $i > 0; $i--) {
            $html .= $this->block($depth);
        }

        return $html;
    }

    private function inline(int $depth): string
    {
        $html = '';
        for ($i = $this->random->getInt(1, 6); $i > 0; $i--) {
            $html .= match ($depth > 2 ? 0 : $this->random->getInt(0, 9)) {
                1 => '<span style="display:inline-block;margin:'.$this->random->getInt(-2, 6).'px;vertical-align:'.$this->one(['baseline', 'top', 'middle', 'bottom']).'">'.$this->inline($depth + 1).'</span> ',
                2 => '<span style="position:relative;top:'.$this->random->getInt(-5, 30).'px;left:'.$this->random->getInt(-5, 30).'px">'.$this->inline($depth + 1).'</span> ',
                3 => '<span style="'.$this->absolute(isSmall: true).'">'.$this->word().'</span> ',
                4 => '<span style="display:inline-block;width:'.$this->random->getInt(40, 300).'px">'.$this->block($depth + 1).'</span> ',
                // Often higher than a page
                6 => '<span style="display:inline-block">'.implode('<br>', array_map(fn (): string => $this->word(), range(1, $this->random->getInt(2, 20)))).'</span> ',
                5 => '<br>',
                default => $this->word().' ',
            };
        }

        return $html;
    }

    /** @param bool $isSmall One word, which stays on the paper above a bottom edge */
    private function absolute(bool $isSmall = false): string
    {
        // Nothing above or left of where it could be seen.
        $vertical = ['', '', 'top:'.$this->random->getInt(0, 400).'px', 'top:'.$this->random->getInt(0, 100).'%'];

        return 'position:absolute;'.$this->one($isSmall ? [...$vertical, 'bottom:'.$this->random->getInt(-60, 0).'px'] : $vertical)
            .';'.$this->one(['', '', 'left:'.$this->random->getInt(0, 200).'px', 'right:0', 'left:'.$this->random->getInt(0, 40).'%']);
    }

    private function block(int $depth): string
    {
        return match ($depth > 3 ? 0 : $this->random->getInt(0, 12)) {
            1 => '<div style="position:relative">'.$this->blocks($depth + 1).'</div>',
            2 => '<div style="'.$this->absolute().'">'.$this->blocks($depth + 1).'</div>',
            3 => '<table><tr><td style="position:relative">'.$this->blocks($depth + 1).'</td><td>'.$this->inline($depth + 1).'</td></tr></table>',
            4 => '<div style="float:'.$this->one(['left', 'right']).';width:'.$this->random->getInt(40, 120).'px">'.$this->blocks($depth + 1).'</div>',
            5 => $this->fixed(),
            6 => '<div style="padding:2px;border:1px solid">'.$this->blocks($depth + 1).'</div>',
            7 => '<div style="position:relative">'.$this->fromBelow().$this->blocks($depth + 1).$this->fromBelow().'</div>',
            8 => $this->headed($depth),
            // Bars that fill each page of their block
            9 => '<div style="position:relative"><div style="position:absolute;top:0;bottom:0;left:'.$this->random->getInt(-60, 300).'px">'.$this->word().'</div>'.$this->blocks($depth + 1).'</div>',
            default => '<p>'.$this->inline($depth).'</p>',
        };
    }

    /** A box placed from the bottom of its containing block, or by a percentage of its height */
    private function fromBelow(): string
    {
        $place = $this->one(['bottom:0', 'bottom:'.$this->random->getInt(-40, 40).'px', 'top:'.$this->random->getInt(0, 100).'%']);

        return '<div style="position:absolute;'.$place.';left:'.$this->random->getInt(0, 300).'px">'.$this->word().'</div>';
    }

    private function headed(int $depth): string
    {
        $plain = $this->word();
        $positioned = $this->word();
        $this->headers[$positioned] = $plain;
        $style = $this->one(['position:absolute', 'position:absolute;top:0;left:90px', 'position:absolute;bottom:0;right:0', 'position:relative;left:9px', 'display:inline-block;position:relative;top:2px']);
        $rows = '';
        for ($i = $this->random->getInt(1, 5); $i > 0; $i--) {
            $rows .= '<tr><td>'.$this->blocks($depth + 2).'</td></tr>';
        }

        return '<table><thead><tr><th style="position:relative">'.$plain.' <span style="'.$style.'">'.$positioned.'</span></th></tr></thead><tbody>'.$rows.'</tbody></table>';
    }

    private function fixed(): string
    {
        $word = $this->word();
        $this->fixed[] = $word;

        return '<div style="position:fixed;left:'.$this->random->getInt(-250, -100).'px;top:'.$this->random->getInt(-250, 0).'px">'.$word.'</div>';
    }
}
