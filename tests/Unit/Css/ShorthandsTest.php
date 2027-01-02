<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Css;

use Papyrus\Css\InvalidValue;
use Papyrus\Css\Shorthands;
use Papyrus\Css\Tokenizer;
use Papyrus\Diagnostics\Warnings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Shorthands::class)]
final class ShorthandsTest extends TestCase
{
    /** @return array<string, string> */
    private static function expand(string $name, string $value, Warnings $warnings = new Warnings()): array
    {
        return array_map(Tokenizer::serialize(...), Shorthands::expand($name, Tokenizer::tokenize($value), $warnings));
    }

    #[Test]
    public function boxValuesFillTheFourSides(): void
    {
        self::assertSame(['margin-top' => '1px', 'margin-right' => '2px', 'margin-bottom' => '1px', 'margin-left' => '2px'], self::expand('margin', '1px 2px'));
        self::assertSame(['padding-top' => '1px', 'padding-right' => '2px', 'padding-bottom' => '3px', 'padding-left' => '2px'], self::expand('padding', '1px 2px 3px'));
        self::assertSame(['border-top-color' => 'red', 'border-right-color' => 'rgb(0 0 0)', 'border-bottom-color' => 'red', 'border-left-color' => 'rgb(0 0 0)'], self::expand('border-color', 'red rgb(0 0 0)'));
    }

    #[Test]
    public function borderPartsComeInAnyOrder(): void
    {
        self::assertSame(['border-left-width' => 'thick', 'border-left-style' => 'solid', 'border-left-color' => 'red'], self::expand('border-left', 'red thick solid'));
        self::assertCount(12, self::expand('border', '1px'));
        self::assertSame('initial', self::expand('border', '1px')['border-top-style']);
    }

    #[Test]
    public function fontSetsSizeFamilyAndTheRest(): void
    {
        self::assertSame([
            'font-style' => 'italic', 'font-weight' => 'bold', 'line-height' => '1.5',
            'font-size' => '12px', 'font-family' => '"A B", serif',
        ], self::expand('font', 'italic bold 12px/1.5 "A B", serif'));
        self::assertSame(['font-style' => 'normal', 'font-weight' => '600', 'line-height' => 'normal', 'font-size' => 'calc(1px + 1em)', 'font-family' => 'Times New Roman'], self::expand('font', '600 calc(1px + 1em) Times New Roman'));
    }

    #[Test]
    public function backgroundSetsEveryLonghandOfEveryLayer(): void
    {
        self::assertSame([
            'background-color' => 'red', 'background-image' => 'url(a.png)', 'background-position' => 'center',
            'background-size' => 'cover', 'background-repeat' => 'no-repeat', 'background-attachment' => 'scroll',
            'background-origin' => 'padding-box', 'background-clip' => 'border-box',
        ], self::expand('background', 'url(a.png) no-repeat center / cover red'));
        $none = self::expand('background', 'none');
        self::assertSame(['transparent', 'none', '0% 0%', 'auto', 'repeat'], array_slice(array_values($none), 0, 5));

        $two = self::expand('background', 'url(a.png) right 10px bottom 5px / 20px auto content-box, url(b.png) fixed repeat space padding-box content-box red');
        self::assertSame('url(a.png),url(b.png)', $two['background-image']);
        self::assertSame('right 10px bottom 5px,0% 0%', $two['background-position']);
        self::assertSame('20px auto,auto', $two['background-size']);
        self::assertSame('repeat,repeat space', $two['background-repeat']);
        self::assertSame('content-box,padding-box', $two['background-origin']);
        self::assertSame('content-box,content-box', $two['background-clip']);
        self::assertSame('red', $two['background-color']);
    }

    #[Test]
    public function listStyleAndDecorationAndPageBreaks(): void
    {
        $warnings = new Warnings();

        self::assertSame(['list-style-type' => 'square'], self::expand('list-style', 'square inside', $warnings));
        self::assertSame(['list-style-type' => 'none'], self::expand('list-style', 'none'));
        self::assertSame(['text-decoration-line' => 'underline overline'], self::expand('text-decoration', 'underline overline wavy red', $warnings));
        self::assertCount(3, $warnings->all());
        self::assertSame(['break-before' => 'page'], self::expand('page-break-before', 'always'));
        self::assertSame(['break-inside' => 'avoid'], self::expand('page-break-inside', 'avoid'));
    }

    #[Test]
    public function wideKeywordsReachEveryLonghand(): void
    {
        self::assertSame(array_fill(0, 4, 'inherit'), array_values(self::expand('margin', 'inherit')));
    }

    /** @return iterable<array{string, string}> */
    public static function invalid(): iterable
    {
        yield ['margin', '1px 2px 3px 4px 5px'];
        yield ['border', '1px 2px'];
        yield ['border', 'solid wobbly'];
        yield ['font', 'bold'];
        yield ['font', '12px'];
        yield ['background', 'bogus'];
        yield ['background', 'red, url(a.png)'];
        yield ['background', 'url(a.png) / cover'];
        yield ['background', 'url(a.png) center /'];
        yield ['background', 'url(a.png) url(b.png)'];
        yield ['page-break-before', 'column'];
        yield ['margin', ''];
    }

    #[Test]
    #[DataProvider('invalid')]
    public function itRejectsInvalidShorthands(string $name, string $value): void
    {
        $this->expectException(InvalidValue::class);

        self::expand($name, $value);
    }
}
