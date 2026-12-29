<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Papyrus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Blocks as high as the page, with a header, a box of height 100 % and a footer: one page each. */
final class FullHeightTest extends TestCase
{
    private const string FOOTER = '<div class="ft">F</div>';

    /** @return iterable<string, array{string}> what stands under the header */
    public static function contents(): iterable
    {
        yield 'a box' => ['<div style="height:100%">C</div>'];
        yield 'a box and an empty one' => ['<div style="height:100%">C</div><div class="clear"></div>'];
        yield 'a box and a footer' => ['<div style="height:100%">C</div>'.self::FOOTER];
        yield 'a least height and a footer' => ['<div style="min-height:100%">C</div>'.self::FOOTER];
        yield 'a box and a positioned footer' => ['<div style="height:100%">C</div><div style="position:absolute;bottom:0">F</div>'];
        yield 'a box to be kept whole' => ['<div style="height:100%;break-inside:avoid">C</div>'];
        $image = '<img src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=" style="height:100%;';
        yield 'a block image' => [$image.'display:block">'];
        yield 'an inline image' => [$image.'">'];
        yield 'an image in a box' => ['<div style="height:100%">'.$image.'display:block"></div>'];
        yield 'a barcode' => ['<barcode type="qr" value="x" style="display:block;height:100%"></barcode>'];
        yield 'a table and a footer' => ['<table style="height:100%"><tr><td>C</table>'.self::FOOTER];
        yield 'a box that leaves room' => ['<div style="height:calc(100% - 100px)">C</div>'.self::FOOTER];
    }

    #[DataProvider('contents')]
    public function testABlockAsHighAsThePageTakesOnePage(string $content): void
    {
        $style = '<style>@page{size:800px 1127px;margin:50px}body{margin:0}.pg{height:1027px;page-break-after:always}.hd{height:60px}.ft{height:40px}</style>';
        $page = '<div class="pg"><div class="hd">H</div>'.$content.'</div>';

        self::assertSame(3, Papyrus::html($style.str_repeat($page, 3))->render()->pageCount());
    }
}
