<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Paint;

use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\Fragment;
use Papyrus\Layout\InlineBoxArea;
use Papyrus\Layout\Line;
use Papyrus\Layout\LineItem;
use Papyrus\Paint\Command;
use Papyrus\Paint\DrawText;
use Papyrus\Paint\FillRect;
use Papyrus\Paint\Page;
use Papyrus\Paint\Painter;
use Papyrus\Style\BorderStyle;
use Papyrus\Style\Color;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;
use PHPUnit\Framework\TestCase;

abstract class PaintTestCase extends TestCase
{
    protected static function red(float $alpha = 1.0): Color
    {
        return new Color(1, 0, 0, $alpha);
    }

    protected static function blue(): Color
    {
        return new Color(0, 0, 1);
    }

    /**
     * Numbers become lengths for margins and padding. "border" sets all four sides to
     * [width, style, color].
     *
     * @param  array<string, mixed>  $style
     */
    protected static function style(array $style = []): ComputedStyle
    {
        if (isset($style['border'])) {
            /** @var array{float, BorderStyle, Color} $border */
            $border = $style['border'];
            unset($style['border']);
            foreach (['Top', 'Right', 'Bottom', 'Left'] as $side) {
                $style += ["border{$side}Width" => $border[0], "border{$side}Style" => $border[1], "border{$side}Color" => $border[2]];
            }
        }
        foreach ($style as $name => $value) {
            if (is_int($value) && (str_starts_with($name, 'padding') || str_starts_with($name, 'margin'))) {
                $style[$name] = new Length($value);
            }
        }

        return new ComputedStyle(...$style);
    }

    /** @param array<string, mixed> $style */
    protected static function box(array $style = [], BoxKind $kind = BoxKind::Block, Box ...$children): Box
    {
        $box = new Box($kind, self::style($style));
        $box->children = array_values($children);

        return $box;
    }

    /**
     * @param  list<Fragment>  $children
     * @param  list<Line>  $lines
     */
    protected static function fragment(Box $box, float $x = 0, float $y = 0, float $width = 100, float $height = 50, array $children = [], array $lines = [], bool $isFirst = true, bool $isLast = true): Fragment
    {
        $fragment = new Fragment($box, $x, $y, $width, $height, $isFirst, $isLast);
        $fragment->children = $children;
        $fragment->lines = $lines;

        return $fragment;
    }

    /**
     * @param  list<LineItem>  $items
     * @param  list<InlineBoxArea>  $boxes
     */
    protected static function line(array $items = [], array $boxes = [], float $y = 0, float $height = 20, float $baseline = 15): Line
    {
        $line = new Line($items, $boxes, $height, $baseline);
        $line->y = $y;

        return $line;
    }

    protected static function item(Box $box, string $text, float $x = 0, ?float $width = null, float $shift = 0): LineItem
    {
        return new LineItem($box, $x, $width ?? mb_strlen($text) * $box->style->fontSize / 2, $shift, $text, new FakeFonts);
    }

    /** @return list<Command> */
    protected static function paint(Fragment $root, float $x = 0, float $y = 0, float $container = 100): array
    {
        $page = new Page(200, 300);
        (new Painter(new FakeFonts))->paint($root, $page, $x, $y, $container);

        return $page->commands;
    }

    /**
     * @template T of Command
     *
     * @param  list<Command>  $commands
     * @param  class-string<T>  $class
     * @return list<T>
     */
    protected static function only(array $commands, string $class): array
    {
        return array_values(array_filter($commands, static fn (Command $c): bool => $c instanceof $class));
    }

    /**
     * @param  list<Command>  $commands
     * @return list<array{float, float, float, float}>
     */
    protected static function rects(array $commands): array
    {
        return array_map(
            static fn (FillRect $r): array => [round($r->x, 3), round($r->y, 3), round($r->width, 3), round($r->height, 3)],
            self::only($commands, FillRect::class),
        );
    }

    /**
     * @param  list<Command>  $commands
     * @return list<array{string, float, float}>
     */
    protected static function texts(array $commands): array
    {
        return array_map(
            static fn (DrawText $t): array => [$t->text, round($t->x, 3), round($t->y, 3)],
            self::only($commands, DrawText::class),
        );
    }
}
