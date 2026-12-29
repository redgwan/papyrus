<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Layout\BlockLayout;
use Papyrus\Layout\Box;
use Papyrus\Layout\Constraints;
use Papyrus\Layout\Fragment;
use Papyrus\Layout\LineBuilder;
use Papyrus\Layout\TableModels;
use Papyrus\Paged\LineCache;
use Papyrus\Tests\Unit\Html\HtmlTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Lays out many generated tables and checks that every word is on exactly one page. */
final class TableFuzzTest extends HtmlTestCase
{
    private const string STYLE = '<style>body { margin: 0; font-size: 10px; line-height: 10px; orphans: 1; widows: 1 } p { margin: 3px 0 }</style>';

    private Randomizer $random;

    private int $words = 0;

    /** @return iterable<string, array{int}> */
    public static function seeds(): iterable
    {
        for ($seed = 1; $seed <= 12; $seed++) {
            yield "seed $seed" => [$seed];
        }
    }

    #[Test]
    #[DataProvider('seeds')]
    public function every_word_is_placed_once(int $seed): void
    {
        $this->random = new Randomizer(new Mt19937($seed));
        for ($i = 0; $i < 25; $i++) {
            $this->words = 0;
            $html = ($this->chance(3) ? '<p>'.$this->text(3).'</p>' : '').$this->table(0).($this->chance(3) ? '<p>'.$this->text(2).'</p>' : '');
            $root = $this->build(self::STYLE.$html);
            $height = (float) $this->pick([1, 5, 15, 30, 60, 100, 200, 400]);
            $width = (float) $this->pick([20, 150, 400]);
            $found = $this->words($root, $width, $height, $html);

            $expected = [];
            for ($word = 1; $word <= $this->words; $word++) {
                $expected["w$word"] = 1;
            }
            ksort($found);
            ksort($expected);
            self::assertSame($expected, $found, "Seed $seed, document $i, page height $height:\n$html");
        }
    }

    /** @return array<string, int> how often each word appears, repeated headers and footers aside */
    private function words(Box $root, float $width, float $height, string $html): array
    {
        $lines = new LineCache(new LineBuilder(new FakeFonts));
        $models = new TableModels($lines);
        $token = null;
        $text = '';
        $pages = 0;
        do {
            self::assertLessThan(3000, ++$pages, "Page height $height, no end:\n$html");
            $lines->nextPage();
            $page = (new BlockLayout($lines, models: $models))->layoutRoot($root, new Constraints($width, $height, true), $token);
            self::assertFalse($page->moveToNextPage);
            if ($height >= 100) {
                self::assertLessThanOrEqual($height + 0.01, self::lowest($page, 0.0), "Page height $height, width $width, text runs off page $pages:\n$html");
            }
            self::read($page, $text);
            $token = $page->breakToken;
        } while ($token !== null);

        return array_count_values(preg_split('/\s+/', $text, flags: PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /** Where the lowest line ends. */
    private static function lowest(Fragment $fragment, float $y): float
    {
        $y += $fragment->y;
        $lowest = 0.0;
        $top = $fragment->isFirst ? $fragment->box->style->borderTopWidth + $fragment->box->style->paddingTop->px : 0.0;
        foreach ($fragment->lines as $line) {
            $lowest = max($lowest, $y + $top + $line->y + $line->height);
        }
        foreach ($fragment->children as $child) {
            $lowest = max($lowest, self::lowest($child, $y));
        }

        return $lowest;
    }

    private static function read(Fragment $fragment, string &$text): void
    {
        if ($fragment->repeated) {
            return;
        }
        foreach ($fragment->lines as $line) {
            foreach ($line->items as $item) {
                $text .= $item->text.' ';
            }
            $text .= ' ';
        }
        foreach ($fragment->children as $child) {
            self::read($child, $text);
        }
    }

    private function table(int $depth): string
    {
        $style = ['border-spacing:'.$this->pick([0, 2, 5]).'px'];
        foreach (['border-collapse:collapse' => 2, 'table-layout:fixed;width:100%' => 5, 'break-inside:avoid' => 6, 'width:90px' => 5,
            'height:'.$this->pick([20, 150]).'px' => 5, 'border:2px solid' => 3, 'padding:4px' => 4, 'margin:12px 0' => 4] as $css => $odds) {
            if ($this->chance($odds)) {
                $style[] = $css;
            }
        }
        $html = '<table style="'.implode(';', $style).'">';
        if ($this->chance(5)) {
            $html .= '<caption>'.$this->text(2).'</caption>';
        }
        if ($this->chance(2)) {
            $html .= '<thead>'.$this->rows(1, $depth, true).'</thead>';
        }
        for ($i = $this->random->getInt(1, 3); $i > 0; $i--) {
            $html .= '<tbody style="'.$this->breaks().'">'.$this->rows($this->random->getInt(1, $depth === 0 ? 8 : 3), $depth, false).'</tbody>';
        }
        if ($this->chance(3)) {
            $html .= '<tfoot>'.$this->rows(1, $depth, true).'</tfoot>';
        }

        return $html.'</table>';
    }

    private function rows(int $count, int $depth, bool $isSmall): string
    {
        $html = '';
        for (; $count > 0; $count--) {
            $html .= '<tr style="'.$this->breaks().($this->chance(8) ? ';height:'.$this->pick([15, 70, 300]).'px' : '').'">';
            for ($i = $this->random->getInt(0, $isSmall ? 2 : 4); $i > 0; $i--) {
                $html .= '<td'.($this->chance(4) ? ' rowspan='.$this->random->getInt(0, 5) : '').($this->chance(5) ? ' colspan='.$this->random->getInt(2, 4) : '')
                    .' style="padding:'.$this->pick([0, 0, 3]).'px;vertical-align:'.$this->pick(['top', 'middle', 'bottom', 'baseline'])
                    .($this->chance(3) ? ';border:'.$this->pick([1, 3]).'px solid' : '').($this->chance(10) ? ';height:80px' : '').'">'
                    .$this->content($depth, $isSmall).'</td>';
            }
            $html .= '</tr>';
        }

        return $html;
    }

    private function breaks(): string
    {
        return ['break-before:page', 'break-after:page', 'break-inside:avoid', 'break-before:avoid', 'break-after:avoid'][$this->random->getInt(0, 40)] ?? '';
    }

    private function content(int $depth, bool $isSmall): string
    {
        return match (true) {
            $isSmall => $this->text(2),
            $depth < 3 && $this->chance(8) => $this->text(1).$this->table($depth + 1).$this->text(1),
            $this->chance(12) => $this->text(40),
            $this->chance(6) => '<p>'.$this->text(3).'</p><p style="'.($this->chance(8) ? 'break-before:page' : '').'">'.$this->text(3).'</p>',
            $this->chance(8) => '',
            default => $this->text(3),
        };
    }

    private function text(int $most): string
    {
        $text = '';
        for ($i = $this->random->getInt(1, $most); $i > 0; $i--) {
            $text .= 'w'.++$this->words.' ';
        }

        return $text;
    }

    private function chance(int $odds): bool
    {
        return $this->random->getInt(1, $odds) === 1;
    }

    /**
     * @template T
     *
     * @param  non-empty-list<T>  $from
     * @return T
     */
    private function pick(array $from): mixed
    {
        return $from[$this->random->getInt(0, count($from) - 1)];
    }
}
