<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Html;

use Papyrus\Layout\BlockLayout;
use Papyrus\Layout\Constraints;
use Papyrus\Layout\Fragment;
use Papyrus\Layout\LineBuilder;
use Papyrus\Tests\Unit\Layout\FakeFonts;
use PHPUnit\Framework\Attributes\Test;

final class PipelineTest extends HtmlTestCase
{
    #[Test]
    public function html_is_laid_out_into_pages(): void
    {
        $root = $this->build('<style>body{margin:0;font-size:10px;line-height:10px} p,ul{margin:0}</style>'
            .'<h1 style="font-size:10px;margin:0">Title</h1>Loose <b>text</b><p>one two three</p><ul><li>item</li></ul>'
            .self::image('width=40 height=25 style="display:block;margin:0 auto"').str_repeat('<p>more</p>', 8));

        $layout = new BlockLayout(new LineBuilder(new FakeFonts()));
        $pages = [];
        $token = null;
        do {
            $pages[] = $page = $layout->layoutRoot($root, new Constraints(100, 100, true), $token);
            $token = $page->breakToken;
        } while ($token !== null && count($pages) < 10);

        self::assertCount(2, $pages);
        $found = [];
        $images = [];
        foreach ($pages as $page) {
            $this->collect($page, 0, $found, $images);
        }
        self::assertSame(['Title', 'Loose ', 'text', 'one two', 'three', 'item', ...array_fill(0, 8, 'more')], $found);
        // x, width, height and line height: centred between the body's zero margins
        self::assertSame([[30.0, 40.0, 25.0, 25.0]], $images);
    }

    #[Test]
    public function center_centres_child_blocks_and_block_images(): void
    {
        $root = $this->build('<style>body{margin:0}</style><center><div style="width:40px">a</div>'
            .self::image('width=20 height=20 style="display:block"').'</center><div align=center><div style="max-width:60px">b</div></div>');
        $page = (new BlockLayout(new LineBuilder(new FakeFonts())))->layoutRoot($root, new Constraints(100, 500, true));
        [$center, $div] = $page->children[0]->children;

        self::assertSame([30.0, 0.0], [$center->children[0]->x, $center->children[1]->x]);
        self::assertSame(40.0, $center->children[1]->lines[0]->items[0]->x);
        self::assertSame(20.0, $div->children[0]->x);
    }

    /**
     * @param  list<string>  $found
     * @param  list<list<float>>  $images
     */
    private function collect(Fragment $fragment, float $x, array &$found, array &$images): void
    {
        $x += $fragment->x;
        foreach ($fragment->lines as $line) {
            foreach ($line->items as $item) {
                if ($item->box->image !== null) {
                    $images[] = [$x + $item->x, $item->width, $item->height, $line->height];
                } else {
                    $found[] = $item->text;
                }
            }
        }
        foreach ($fragment->children as $child) {
            $this->collect($child, $x, $found, $images);
        }
    }
}
