<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Css\Compiler;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\LineBuilder;
use Papyrus\Layout\TableModels;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** The narrowest and widest that floats can be. Letters are 10 by 10 pixels. */
final class FloatWidthTest extends TableTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Compiler::$floats = true;
    }

    protected function tearDown(): void
    {
        Compiler::$floats = false;
    }

    /** @return iterable<string, array{string, float, float}> */
    public static function floats(): iterable
    {
        $inner = '<i style="float:left">ccc dd</i>';
        yield 'text' => ['aaa bb', 30, 60];
        yield 'margins, border and padding' => ['<p style="margin:0 5px; border:1px solid; padding: 0 2px">aaa bb</p>', 46, 76];
        yield 'text with a float in it' => ["aaa bb$inner", 30, 120];
        yield 'two floats in it' => ["$inner$inner", 30, 120];
        yield 'floats on both sides' => ["$inner<i style='float:right'>eeeee</i>", 50, 110];
        yield 'one that clears the other' => ["$inner<i style='float:left;clear:left'>eeeee</i>", 50, 60];
        yield 'a block below a float does not add to it' => ["$inner<p>aaaaaaaa bb</p>", 80, 110];
        yield 'a float in a float in a float' => ["a<i style='float:left'>b<i style='float:left'>c<i style='float:left'>d</i></i></i>", 10, 40];
        yield 'a table with a float in a cell' => ["<table><tr><td>a$inner<td>b</table>", 40, 80];
        yield 'a set width' => ["$inner<i style='float:left;width:70px;margin-right:-20px'>e</i>", 50, 110];
    }

    #[Test]
    #[DataProvider('floats')]
    public function floats_add_up_beside_the_text_of_their_paragraph(string $content, float $min, float $max): void
    {
        $body = $this->build(self::STYLE."<div style='float:left'>$content</div>");
        $float = array_find(self::all($body), static fn (Box $box): bool => $box->kind === BoxKind::Float);
        self::assertNotNull($float);
        $models = new TableModels(new LineBuilder(new FakeFonts));

        self::assertEquals([$min, $max], $models->floatWidths($float->children[0], false));
    }

    #[Test]
    public function deep_nesting_does_not_multiply_the_work(): void
    {
        $counting = new CountingLines;
        $body = $this->build(self::STYLE.str_repeat('<div style="float:left">a', 60));
        $models = new TableModels($counting);
        foreach (self::all($body) as $box) {
            if ($box->kind === BoxKind::Float) {
                $models->floatWidths($box->children[0], false);
            }
        }

        self::assertSame(60, $counting->measured);
    }
}
