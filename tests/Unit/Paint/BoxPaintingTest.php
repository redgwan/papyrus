<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Paint;

use Papyrus\Layout\BlockLayout;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\Constraints;
use Papyrus\Layout\InlineBoxArea;
use Papyrus\Layout\LineBuilder;
use Papyrus\Paint\Bookmark;
use Papyrus\Paint\Destination;
use Papyrus\Paint\DrawText;
use Papyrus\Paint\FillRect;
use Papyrus\Paint\Link;
use Papyrus\Paint\Page;
use Papyrus\Paint\Painter;
use Papyrus\Style\BorderStyle;
use Papyrus\Style\Color;
use Papyrus\Tests\Unit\Layout\FixedLines;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class BoxPaintingTest extends PaintTestCase
{
    #[Test]
    public function coordinatesAreRelativeToTheParent(): void
    {
        $bg = ['backgroundColor' => self::red()];
        $leaf = self::fragment(self::box($bg), 3, 4, 10, 10);
        $middle = self::fragment(self::box($bg), 5, 6, 30, 30, [$leaf]);
        $root = self::fragment(self::box(), 99, 99, 100, 50, [$middle]);

        self::assertSame([[15.0, 26.0, 30.0, 30.0], [18.0, 30.0, 10.0, 10.0]], self::rects(self::paint($root, 10, 20)));
    }

    #[Test]
    public function backgroundThenBordersThenContent(): void
    {
        $text = self::box(kind: BoxKind::Text);
        $box = self::box(['backgroundColor' => self::red(), 'border' => [1.0, BorderStyle::Solid, self::blue()]]);
        $commands = self::paint(self::fragment($box, lines: [self::line([self::item($text, 'a')])]));

        self::assertCount(6, $commands);
        self::assertEquals(self::red(), self::only($commands, FillRect::class)[0]->color);
        self::assertEquals(self::blue(), self::only($commands, FillRect::class)[1]->color);
        self::assertInstanceOf(DrawText::class, $commands[5]);
    }

    #[Test]
    public function transparentAndEmptyShapesAreSkipped(): void
    {
        $invisible = self::box(['backgroundColor' => self::red(0), 'border' => [2.0, BorderStyle::Solid, self::red(0)]]);
        $empty = self::box(['backgroundColor' => self::red()]);
        $hidden = self::box(['backgroundColor' => self::red(), 'visible' => false]);
        $none = self::box(['border' => [2.0, BorderStyle::None, self::red()]]);
        $root = self::fragment(self::box(), children: [
            self::fragment($invisible),
            self::fragment($empty, width: 0),
            self::fragment($empty, height: 0),
            self::fragment($hidden),
            self::fragment($none),
        ]);

        self::assertSame([], self::paint($root));
    }

    #[Test]
    public function rootBackgroundCoversTheCanvas(): void
    {
        $body = self::box(['backgroundColor' => self::blue()]);
        $root = self::box(['backgroundColor' => self::red()], BoxKind::Block, $body);
        $commands = self::paint(self::fragment($root, width: 100, height: 50, children: [self::fragment($body, 0, 0, 80, 40)]), 10, 10);

        self::assertSame([[0.0, 0.0, 200.0, 300.0], [10.0, 10.0, 80.0, 40.0]], self::rects($commands));
    }

    #[Test]
    public function bodyBackgroundPropagatesWhenTheRootHasNone(): void
    {
        $body = self::box(['backgroundColor' => self::blue()]);
        $body->isBody = true;
        $root = self::box([], BoxKind::Block, $body);

        self::assertSame([[0.0, 0.0, 200.0, 300.0]], self::rects(self::paint(self::fragment($root, children: [self::fragment($body)]), 10, 10)));
        // Also on a page that holds no part of the body.
        self::assertSame([[0.0, 0.0, 200.0, 300.0]], self::rects(self::paint(self::fragment($root))));
    }

    #[Test]
    public function otherChildrenDoNotPropagate(): void
    {
        $first = self::box(['backgroundColor' => self::blue()]);
        $root = self::box([], BoxKind::Block, $first);

        self::assertSame([[0.0, 0.0, 100.0, 50.0]], self::rects(self::paint(self::fragment($root, children: [self::fragment($first)]))));
    }

    #[Test]
    public function paddingPercentagesReferToTheContainingBlock(): void
    {
        $text = self::box(kind: BoxKind::Text);
        $inner = self::box(['paddingLeft' => new \Papyrus\Style\Length(0, 10), 'paddingTop' => new \Papyrus\Style\Length(0, 10)]);
        $outer = self::box(['paddingLeft' => 20, 'paddingRight' => 30, 'borderLeftWidth' => 1.0, 'borderTopWidth' => 2.0]);
        $root = self::fragment($outer, width: 251, children: [
            self::fragment($inner, 21, 2, 200, 50, lines: [self::line([self::item($text, 'a')], y: 5)]),
        ]);

        // The containing width of the inner box is 251 - 1 - 20 - 30 = 200.
        self::assertSame([['a', 41.0, 42.0]], self::texts(self::paint($root, container: 251)));
    }

    #[Test]
    public function aSplitFragmentHasNoTopPaddingOnLaterPages(): void
    {
        $text = self::box(kind: BoxKind::Text);
        $box = self::box(['paddingTop' => 10, 'borderTopWidth' => 2.0]);
        $lines = [self::line([self::item($text, 'a')])];

        self::assertSame([['a', 0.0, 27.0]], self::texts(self::paint(self::fragment($box, lines: $lines))));
        self::assertSame([['a', 0.0, 15.0]], self::texts(self::paint(self::fragment($box, lines: $lines, isFirst: false))));
    }

    #[Test]
    public function blockLinksCoverEveryFragment(): void
    {
        $box = self::box();
        $box->link = 'https://example.com';

        self::assertEquals(
            [new Link(1, 2, 100, 50, 'https://example.com')],
            self::only(self::paint(self::fragment($box, isFirst: false), 1, 2), Link::class),
        );
    }

    #[Test]
    public function destinationsAndBookmarksAreOnTheFirstFragmentOnly(): void
    {
        $box = self::box(['visible' => false]);
        $box->id = 'intro';
        $box->bookmarkLevel = 2;
        $box->bookmarkTitle = 'Intro';

        self::assertEquals([new Destination('intro', 1, 2), new Bookmark(2, 'Intro', 1, 2)], self::paint(self::fragment($box), 1, 2));
        self::assertSame([], self::paint(self::fragment($box, isFirst: false), 1, 2));
    }

    #[Test]
    public function paintsWhatBlockLayoutProducesAcrossPages(): void
    {
        $text = new Box(BoxKind::Text, self::style());
        $text->text = 'a b c d e';
        $block = self::box(['display' => 'block', 'orphans' => 1, 'widows' => 1, 'backgroundColor' => self::red()], BoxKind::Block, $text);
        $block->id = 'p';
        $layout = new BlockLayout(new FixedLines);
        $painter = new Painter(new FakeFonts);

        $token = null;
        $pages = [];
        do {
            $fragment = $layout->layoutRoot($block, new Constraints(100, 30, true), $token);
            $pages[] = $page = new Page(100, 30);
            $painter->paint($fragment, $page, 0, 0, 100);
            $token = $fragment->breakToken;
        } while ($token !== null);

        self::assertCount(2, $pages);
        // Destinations once; FixedLines items have no font, so no text is drawn.
        self::assertCount(1, self::only($pages[0]->commands, Destination::class));
        self::assertCount(0, self::only($pages[1]->commands, Destination::class));
        self::assertSame([[0.0, 0.0, 100.0, 30.0]], self::rects($pages[0]->commands));
    }

    #[Test]
    public function allBlockBackgroundsComeBeforeAnyText(): void
    {
        $text = self::box(kind: BoxKind::Text);
        $first = self::fragment(self::box(), height: 5, lines: [self::line([self::item($text, 'a')])]);
        $second = self::fragment(self::box(['backgroundColor' => self::red()]), 0, 5);
        $commands = self::paint(self::fragment(self::box(), children: [$first, $second]));

        self::assertInstanceOf(FillRect::class, $commands[0]);
        self::assertInstanceOf(DrawText::class, $commands[1]);
    }

    /** @return iterable<string, array{string}> */
    public static function inlineContent(): iterable
    {
        yield 'no lines' => [''];
        yield 'white space' => [' '];
        yield 'after the last break' => ["x\n"];
    }

    #[Test]
    #[DataProvider('inlineContent')]
    public function anchorsWithoutAnAreaGoToTheTopOfTheBlock(string $before): void
    {
        $text = self::box(['whiteSpace' => 'pre-line'], BoxKind::Text);
        $text->text = $before;
        $anchor = self::box([], BoxKind::Inline);
        $anchor->id = 'a';
        $block = self::box([], BoxKind::Block, $text, $anchor);
        if (str_contains($before, "\n")) {
            $block->children = [$text, self::box(kind: BoxKind::LineBreak), $anchor];
        }
        $fragment = (new BlockLayout(new LineBuilder(new FakeFonts)))->layoutRoot($block, new Constraints(100, 300, true));

        self::assertEquals([new Destination('a', 1, 2)], self::only(self::paint($fragment, 1, 2), Destination::class));
    }

    #[Test]
    public function anchorsWithAnAreaAreNotRepeated(): void
    {
        $anchor = self::box([], BoxKind::Inline);
        $anchor->id = 'a';
        $block = self::box([], BoxKind::Block, $anchor);
        $line = self::line(boxes: [new InlineBoxArea($anchor, 7, 0, 0, 10, true, true)]);

        self::assertEquals([new Destination('a', 7, 0)], self::paint(self::fragment($block, lines: [$line])));
        // Split: the area may be on a later page.
        self::assertSame([], self::paint(self::fragment($block, lines: [self::line()], isLast: false)));
    }

    #[Test]
    public function deepNesting(): void
    {
        $level = static function (): Box {
            $box = self::box(['backgroundColor' => new Color(0, 1, 0)]);
            $box->marker = '-';

            return $box;
        };
        $fragment = self::fragment($level(), 1, 1);
        for ($i = 0; $i < 200; $i++) {
            $fragment = self::fragment($level(), 1, 1, children: [$fragment]);
        }
        $commands = self::paint($fragment);

        self::assertCount(201, self::only($commands, FillRect::class));
        self::assertCount(201, self::only($commands, DrawText::class));
    }
}
