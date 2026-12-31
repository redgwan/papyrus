<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

/**
 * Random documents with floats. Every word is different, so a lost or doubled one is found.
 * Letters are meant to be 10 by 10 pixels, with a line height of the same.
 */
final class FloatDocuments
{
    public const string STYLE = 'body, ul, table { margin: 0; padding: 0 } body { font-size: 10px; line-height: 10px; orphans: 1; widows: 1 }
        table { border-spacing: 0; font-size: 10px } td, th { padding: 0; vertical-align: top; text-align: left; font-weight: normal }
        ul { padding-left: 20px } h2 { font-size: 10px; font-weight: normal; margin: 0; break-after: avoid; break-inside: auto; orphans: 1; widows: 1 }
        thead { display: table-header-group; break-inside: avoid } * { box-sizing: border-box }';

    /** What a document may hold beside text and floats */
    public const array ALL = ['blocks', 'margins', 'negative', 'clear', 'avoid', 'nested', 'middle', 'heights', 'tables', 'contexts', 'orphans', 'breaks', 'long', 'tall', 'edges', 'lists', 'cells'];

    private \Random\Randomizer $random;

    private int $words = 0;

    /** @param list<string> $features Some of ALL */
    public function __construct(int $seed, private readonly array $features = self::ALL, private readonly int $size = 6)
    {
        $this->random = new \Random\Randomizer(new \Random\Engine\Mt19937($seed));
    }

    /** @return array{string, int} The body, and the number of words in it */
    public function make(): array
    {
        $html = $this->blocks(0, $this->int(2, $this->size));

        return [$html, $this->words];
    }

    private function int(int $from, int $to): int
    {
        return $this->random->getInt($from, $to);
    }

    /** @param int $times How rarely */
    private function chance(int $times, ?string $feature = null): bool
    {
        return $this->int(1, $times) === 1 && ($feature === null || in_array($feature, $this->features, true));
    }

    /**
     * @template T
     *
     * @param  non-empty-list<T>  $values
     * @return T
     */
    private function one(array $values): mixed
    {
        return $values[$this->int(0, count($values) - 1)];
    }

    private function word(): string
    {
        $number = $this->words++;

        return chr(65 + intdiv($number, 100) % 26).sprintf('%02d', $number % 100).str_repeat('x', $this->chance(25, 'long') ? $this->int(8, 25) : $this->int(0, 4));
    }

    private function text(int $words): string
    {
        return implode(' ', array_map($this->word(...), range(1, $words)));
    }

    private function blocks(int $depth, int $count): string
    {
        $html = '';
        for ($i = 0; $i < $count; $i++) {
            $html .= match (true) {
                $this->chance(4) => $this->float($depth),
                $depth < 3 && $this->chance(4, 'blocks') => sprintf('<div style="%s">%s</div>', $this->style($depth), $this->blocks($depth + 1, $this->int(1, 3))),
                $this->chance(7, 'tables') => $this->table($depth),
                $this->chance(7, 'contexts') => sprintf('<div style="overflow:hidden;%s%s">%s</div>', $this->chance(2) ? 'width:'.$this->int(3, 18).'0px;' : '', $this->style($depth), $this->blocks($depth + 1, $this->int(1, 2))),
                $this->chance(8, 'clear') => sprintf('<div style="clear:%s%s"></div>', $this->one(['left', 'right', 'both']), $this->chance(3, 'margins') ? ';margin:5px 0' : ''),
                $this->chance(8, 'avoid') => '<h2>'.$this->text($this->int(1, 6)).'</h2>',
                $this->chance(8, 'lists') => '<ul>'.implode('', array_map(fn (int $i): string => '<li>'.$this->inline($depth, $this->int(1, 8)), range(1, $this->int(1, 3)))).'</ul>',
                default => sprintf('<div style="%s">%s</div>', $this->style($depth), $this->inline($depth, $this->int(1, 20))),
            };
        }

        return $html;
    }

    private function inline(int $depth, int $words): string
    {
        $html = '';
        while ($words > 0) {
            $run = min($words, $this->int(1, 8));
            $words -= $run;
            if ($this->chance(3) && ($html === '' || in_array('middle', $this->features, true))) {
                $html .= $this->float($depth);
            }
            $html .= ($html === '' ? '' : ' ').($this->chance(5) ? '<b style="font-weight:normal">'.$this->text($run).'</b>' : $this->text($run));
            if ($this->chance(8, 'middle')) {
                $html .= $this->one([$this->float($depth), '<br>', $this->chance(1, 'clear') ? '<br style="clear:both">' : '<br>']);
            }
        }

        return $html;
    }

    private function float(int $depth): string
    {
        $style = 'float:'.$this->one(['left', 'left', 'right']);
        if ($this->chance(2)) {
            $style .= ';width:'.$this->int(2, 12).'0px';
        }
        if ($this->chance(4, 'heights')) {
            $style .= ';height:'.$this->int(0, 12).'0px';
        }
        if ($this->chance(3, 'margins')) {
            $style .= ';margin:'.$this->int(0, 1).'0px '.$this->int(0, 1).'0px '.$this->int(0, 2).'0px '.$this->int(0, 1).'0px';
        }
        if ($this->chance(8, 'negative')) {
            $style .= ';margin-'.$this->one(['top', 'left', 'right', 'bottom']).':-'.$this->int(1, 3).'0px';
        }
        if ($this->chance(8, 'clear')) {
            $style .= ';clear:'.$this->one(['left', 'right', 'both']);
        }
        if ($this->chance(4, 'avoid')) {
            $style .= ';break-inside:avoid';
        }
        if ($this->chance(4, 'edges')) {
            $style .= ';border:1px solid;padding:4px';
        }
        if ($this->chance(8, 'tables')) {
            // Height is shared out among the rows, which is not for these documents to test.
            return $this->table($depth, (string) preg_replace('/;height:\w+/', '', $style));
        }
        $words = $this->chance(10, 'tall') ? $this->int(30, 80) : $this->int(1, 8);
        $content = $depth < 3 && $this->chance(5, 'nested') ? $this->blocks($depth + 1, $this->int(1, 3)) : $this->text($words);

        return "<div style=\"$style\">$content</div>";
    }

    private function table(int $depth, string $style = ''): string
    {
        $html = "<table style=\"$style".($this->chance(3) ? ';width:'.$this->int(5, 18).'0px' : '').'">';
        if ($this->chance(4)) {
            $html .= '<thead><tr><th colspan=3>Header</th></tr></thead>';
        }
        for ($row = $this->int(1, 4); $row > 0; $row--) {
            $html .= '<tr>';
            for ($cell = $this->int(1, 2); $cell > 0; $cell--) {
                $html .= '<td>'.($depth < 2 && $this->chance(3, 'cells') ? $this->blocks($depth + 2, $this->int(1, 2)) : $this->text($this->int(1, 5))).'</td>';
            }
            $html .= '</tr>';
        }

        return $html.'</table>';
    }

    private function style(int $depth): string
    {
        $style = '';
        if ($this->chance(3, 'margins')) {
            $style .= 'margin:'.$this->int(0, 3).'0px 0 '.$this->int(0, 3).'0px '.$this->int(0, 1).'0px;';
        }
        if ($this->chance(10, 'negative')) {
            $style .= 'margin-top:-'.$this->int(1, 2).'0px;';
        }
        if ($this->chance(8, 'clear')) {
            $style .= 'clear:'.$this->one(['left', 'right', 'both']).';';
        }
        if ($this->chance(7, 'avoid')) {
            $style .= 'break-inside:avoid;';
        }
        if ($this->chance(6, 'edges')) {
            $style .= 'border:1px solid;padding:4px;';
        }
        if ($this->chance(8, 'orphans')) {
            $style .= 'orphans:'.$this->int(1, 4).';widows:'.$this->int(1, 4).';';
        }
        if ($this->chance(12, 'breaks')) {
            $style .= 'break-before:page;';
        }
        if ($this->chance(10, 'heights')) {
            $style .= 'height:'.$this->int(1, 9).'0px;';
        }

        return $style;
    }
}
