<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Paged;

use Papyrus\Asset\AssetLoader;
use Papyrus\Css\Cascade;
use Papyrus\Css\Parser;
use Papyrus\Css\StyleSheet;
use Papyrus\Html\BoxBuilder;
use Papyrus\Html\FootnoteMode;
use Papyrus\Html\HtmlLoader;
use Papyrus\Layout\Box;
use Papyrus\Limits;
use Papyrus\Paged\PageRenderer;
use Papyrus\Paged\PageSetup;
use Papyrus\Paint\DrawText;
use Papyrus\Style\ComputedStyle;
use Papyrus\Tests\Unit\Html\HtmlTestCase;
use Papyrus\Tests\Unit\Layout\FakeFonts;

/**
 * Pages of HTML with footnotes. Letters are 10 by 10 pixels, also those of calls and markers, and
 * the area of the notes takes 10 pixels above them.
 */
abstract class FootnoteTestCase extends HtmlTestCase
{
    protected const string STYLE = 'body, table, ul { margin: 0; padding: 0; font-size: 10px } body { line-height: 10px; orphans: 1; widows: 1 }
        p { margin: 0 } table { border-spacing: 0 } td, th { padding: 0; vertical-align: top; text-align: left; font-weight: normal }
        h1 { font-size: 10px; font-weight: normal; margin: 0 }
        .f { float: footnote } ::footnote-call { vertical-align: baseline; font-size: 10px }
        @page { margin: 0; @footnote { margin: 5px 0 0; border: 0; padding: 5px 0 0 } }';

    protected RecordingBackend $backend;

    /**
     * The lines of every page as "top text", in the order they are painted in.
     *
     * @return list<list<string>>
     */
    protected function pages(string $html, int $height, int $width = 200): array
    {
        [$root, $setup] = $this->document($html, $height, $width);
        $this->backend = new RecordingBackend;
        (new PageRenderer(new FakeFonts, $this->warnings))->render($root, $setup, $this->backend);

        return array_map($this->lines(...), array_keys($this->backend->pages));
    }

    /** @return array{Box, PageSetup} */
    protected function document(string $html, int $height, int $width = 200): array
    {
        $limits = new Limits;
        $assets = new AssetLoader(null, $limits, $this->warnings);
        $loaded = (new HtmlLoader($assets, $this->warnings, $limits))->load('<!DOCTYPE html><style>'.self::STYLE.'</style>'.$html);
        $ua = new StyleSheet;
        (new Parser($this->warnings))->parse((string) file_get_contents(dirname(__DIR__, 3).'/resources/ua.css'), $ua);
        $cascade = new Cascade($loaded->document, $ua, $loaded->styles, $this->warnings, $width, $height, $limits);
        $setup = new PageSetup($width, $height, pageRules: $loaded->styles->pages, rootStyle: new ComputedStyle(fontSize: 10.0, lineHeight: 10.0), limits: $limits);
        $byPage = str_contains($html, 'counter-reset: footnote }');
        $root = (new BoxBuilder($assets, $this->warnings, $limits))
            ->build($loaded->document, $cascade, footnotes: $byPage ? FootnoteMode::ByPage : FootnoteMode::Counted);

        return [$root, $setup];
    }

    /** @return list<string> */
    private function lines(int $page): array
    {
        $lines = [];
        $end = $y = null;
        $last = '';
        foreach ($this->backend->pages[$page]->commands as $command) {
            if (! $command instanceof DrawText || trim($command->text) === '') {
                continue;
            }
            $top = round($command->y - 0.8 * $command->size, 2);
            if ($top === $y && $command->x >= $end - 0.01) {
                $last .= ($command->x > $end + 0.01 ? ' ' : '').rtrim($command->text);
            } else {
                $lines[] = $last;
                $last = $top.' '.trim($command->text);
            }
            $y = $top;
            $end = $command->x + mb_strlen(rtrim($command->text)) * $command->size;
        }

        return array_slice([...$lines, $last], 1);
    }
}
