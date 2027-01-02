<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Paint;

use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\InlineBoxArea;
use Papyrus\Layout\LineItem;
use Papyrus\Paint\Bookmark;
use Papyrus\Paint\Destination;
use Papyrus\Paint\DrawImage;
use Papyrus\Paint\DrawText;
use Papyrus\Paint\FillRect;
use Papyrus\Paint\Image;
use Papyrus\Paint\Link;
use Papyrus\Style\BorderStyle;
use Papyrus\Style\Decoration;
use PHPUnit\Framework\Attributes\Test;

final class LinePaintingTest extends PaintTestCase
{
    /** @param array<string, mixed> $style */
    private static function image(array $style = []): Box
    {
        $box = self::box($style, BoxKind::Image);
        $box->image = new Image('bytes', 4, 4);

        return $box;
    }

    #[Test]
    public function textSitsOnTheShiftedBaseline(): void
    {
        $box = self::box(['letterSpacing' => 2.0, 'color' => self::red()], BoxKind::Text);
        $commands = self::paint(self::fragment(self::box(), lines: [self::line([self::item($box, 'ab', 7, shift: 4)], y: 20)]), 1, 2);
        $text = self::only($commands, DrawText::class)[0];

        self::assertEquals([8.0, 33.0, 16.0, 2.0], [$text->x, $text->y, $text->size, $text->letterSpacing]);
        self::assertEquals(self::red(), $text->color);
    }

    #[Test]
    public function inlineBoxesArePaintedOuterFirstBeforeText(): void
    {
        $outer = self::box(['backgroundColor' => self::red(), 'border' => [1.0, BorderStyle::Solid, self::blue()]], BoxKind::Inline);
        $inner = self::box(['backgroundColor' => self::blue()], BoxKind::Inline);
        $text = self::box(kind: BoxKind::Text);
        $line = self::line([self::item($text, 'a')], [
            new InlineBoxArea($outer, 0, 1, 40, 18, true, false),
            new InlineBoxArea($inner, 5, 2, 10, 16, true, true),
        ]);
        $commands = self::paint(self::fragment(self::box(), lines: [$line]));

        // Background; top, bottom and left borders of the open-ended outer box; inner background; text.
        self::assertSame(
            [[0.0, 1.0, 40.0, 18.0], [0.0, 1.0, 40.0, 1.0], [0.0, 18.0, 40.0, 1.0], [0.0, 2.0, 1.0, 16.0], [5.0, 2.0, 10.0, 16.0]],
            self::rects($commands),
        );
        self::assertInstanceOf(DrawText::class, $commands[5]);
    }

    #[Test]
    public function eachDecorationIsOneLineAcrossItsItems(): void
    {
        $under = new Decoration('underline', self::red(), 16);
        $over = new Decoration('overline', self::blue(), 16);
        $through = new Decoration('line-through', self::red(), 16);
        $a = self::box(['textDecoration' => [$under, $over, $through]], BoxKind::Text);
        $b = self::box(['textDecoration' => [$under], 'fontSize' => 32.0], BoxKind::Text);
        $line = self::line([
            self::item($a, 'ab', 0),
            self::item($b, 'c', 26, shift: 5),
            self::item(self::box(kind: BoxKind::Text), 'd', 50),
            self::item($a, 'e', 70),
        ]);
        $commands = self::paint(self::fragment(self::box(), lines: [$line]));

        self::assertSame([
            [0.0, 16.1, 42.0, 1.0],  // underline: straight past the gap, shift and size
            [0.0, 2.2, 16.0, 1.0],   // overline: ascent above the baseline
            [70.0, 16.1, 8.0, 1.0],
            [70.0, 2.2, 8.0, 1.0],
            [0.0, 10.66, 16.0, 1.0],
            [70.0, 10.66, 8.0, 1.0],
        ], self::rects($commands));
        self::assertEquals(
            [self::red(), self::blue(), self::red(), self::blue(), self::red(), self::red()],
            array_column(self::only($commands, FillRect::class), 'color'),
        );
        self::assertInstanceOf(DrawText::class, $commands[4]);
        self::assertInstanceOf(FillRect::class, $commands[count($commands) - 1]);
    }

    #[Test]
    public function hiddenOrTransparentTextIsSkipped(): void
    {
        $hidden = self::box(['visible' => false, 'textDecoration' => [new Decoration('underline', self::red(), 16)]], BoxKind::Text);
        $clear = self::box(['color' => self::red(0)], BoxKind::Text);
        $line = self::line([self::item($hidden, 'a'), self::item($clear, 'b', 10)]);

        self::assertSame([], self::paint(self::fragment(self::box(), lines: [$line])));
    }

    #[Test]
    public function aLinkCoversTheAreasOfItsDescendants(): void
    {
        $big = self::box([], BoxKind::Inline);
        $a = self::box([], BoxKind::Inline, $big);
        $a->link = '#x';
        $line = self::line(boxes: [
            new InlineBoxArea($a, 0, 8, 40, 18, true, true),
            new InlineBoxArea($big, 10, 1, 45, 36, true, true),
        ]);

        self::assertEquals([new Link(0, 1, 55, 36, '#x')], self::paint(self::fragment(self::box(), lines: [$line])));
    }

    #[Test]
    public function imagesFillTheContentBoxAboveTheBaseline(): void
    {
        $box = self::image([
            'backgroundColor' => self::red(), 'border' => [1.0, BorderStyle::Solid, self::blue()],
            'paddingLeft' => 2, 'paddingTop' => new \Papyrus\Style\Length(0, 3),
        ]);
        $line = self::line([new LineItem($box, 10, 23, 2, height: 14)], baseline: 30);
        $commands = self::paint(self::fragment(self::box(), lines: [$line]));

        self::assertSame([10.0, 14.0, 23.0, 14.0], self::rects($commands)[0]);
        self::assertCount(5, self::rects($commands));
        // Border box top is 30 - 2 - 14; padding-top is 3% of the block's 100px.
        self::assertEquals([new DrawImage(13, 18, 19, 9, new Image('bytes', 4, 4))], self::only($commands, DrawImage::class));
    }

    #[Test]
    public function everyAreaOfALinkGetsItsOwnLink(): void
    {
        $a = self::box(kind: BoxKind::Inline);
        $a->link = '#x';
        $lines = [
            self::line(boxes: [new InlineBoxArea($a, 2, 1, 30, 18, true, false)]),
            self::line(boxes: [new InlineBoxArea($a, 0, 1, 10, 18, false, true)], y: 20),
        ];

        self::assertEquals(
            [new Link(2, 1, 30, 18, '#x'), new Link(0, 21, 10, 18, '#x')],
            self::paint(self::fragment(self::box(), lines: $lines)),
        );
    }

    #[Test]
    public function aLinkGrowsToCoverATallerImageInsideIt(): void
    {
        $image = self::image();
        $outside = self::image();
        $a = self::box([], BoxKind::Inline, self::box([], BoxKind::Inline, $image));
        $a->link = 'https://example.com';
        $line = self::line(
            [new LineItem($image, 5, 20, height: 40), new LineItem($outside, 50, 20, height: 60)],
            [new InlineBoxArea($a, 5, 30, 20, 20, true, true)],
            baseline: 45,
        );

        self::assertEquals(
            [new Link(5, 5, 20, 45, 'https://example.com')],
            self::only(self::paint(self::fragment(self::box(), lines: [$line])), Link::class),
        );
    }

    #[Test]
    public function inlineDestinationsAreOnTheFirstAreaOnly(): void
    {
        $span = self::box(kind: BoxKind::Inline);
        $span->id = 'here';
        $span->bookmarkLevel = 1;
        $span->bookmarkTitle = 'Here';
        $lines = [
            self::line(boxes: [new InlineBoxArea($span, 3, 2, 30, 18, true, false)]),
            self::line(boxes: [new InlineBoxArea($span, 0, 2, 10, 18, false, true)], y: 20),
        ];

        self::assertEquals(
            [new Destination('here', 3, 2), new Bookmark(1, 'Here', 3, 2)],
            self::paint(self::fragment(self::box(), lines: $lines)),
        );
    }
}
