<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Paint;

use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\Fragment;
use Papyrus\Paint\Bookmark;
use Papyrus\Paint\Destination;
use Papyrus\Paint\DrawText;
use Papyrus\Style\Length;
use PHPUnit\Framework\Attributes\Test;

/** What boxes composited on their own, which are painted late, must not put out of order. */
final class LayerOrderTest extends PaintTestCase
{
    private const array LAYER = ['opacity' => 0.9];

    /** @param array<string, mixed> $style */
    private static function heading(string $title, float $y, array $style = [], ?string $id = null): Fragment
    {
        $box = self::box($style);
        $box->bookmarkLevel = 1;
        $box->bookmarkTitle = $title;
        $box->id = $id;

        return self::fragment($box, y: $y, height: 10);
    }

    #[Test]
    public function bookmarksAndDestinationsComeInTreeOrder(): void
    {
        $moved = ['transform' => [['translate', [new Length(5), new Length(7)]]]];
        $commands = self::paint(self::fragment(self::box(), children: [
            self::fragment(self::box(self::LAYER), children: [self::heading('A', 0, id: 'twice')], height: 10),
            self::heading('B', 10, id: 'twice'),
            self::fragment(self::box($moved), y: 20, height: 10, children: [self::heading('C', 0)]),
            self::heading('D', 30),
        ]));

        self::assertSame(['A', 'B', 'C', 'D'], array_column(self::only($commands, Bookmark::class), 'title'));
        // The first of two equal ids wins, so it has to be the first in the document.
        self::assertSame([0.0, 10.0], array_column(self::only($commands, Destination::class), 'y'));
        // A transform moves them.
        $third = self::only($commands, Bookmark::class)[2];
        self::assertSame([5.0, 27.0], [$third->x, $third->y]);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function layers(): iterable
    {
        yield 'opacity' => [self::LAYER];
        yield 'transform' => [['transform' => [['translate', [new Length(0), new Length(0)]]]]];
    }

    /** @param array<string, mixed> $layer */
    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('layers')]
    public function aListMarkerSharesTheLineOfALayeredFirstChild(array $layer): void
    {
        $li = self::box(['fontSize' => 10.0, 'lineHeight' => 20.0]);
        $li->marker = '1.';
        $line = self::line([self::item(self::box(kind: BoxKind::Text), 'text')]);
        $child = self::fragment(self::box([...$layer, 'paddingTop' => 14]), height: 34, lines: [$line]);
        $commands = self::paint(self::fragment($li, height: 34, children: [$child]), 50);

        $texts = self::only($commands, DrawText::class);
        self::assertSame(['1.', 'text'], array_column($texts, 'text'));
        self::assertSame($texts[1]->y, $texts[0]->y);
    }
}
