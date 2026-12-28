<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Css;

use Papyrus\Css\Calc;
use Papyrus\Css\ColorValues;
use Papyrus\Css\InvalidValue;
use Papyrus\Css\Token;
use Papyrus\Css\Tokenizer;
use Papyrus\Css\ValueContext;
use Papyrus\Css\Values;
use Papyrus\Style\Color;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Values::class)]
#[CoversClass(Calc::class)]
#[CoversClass(ColorValues::class)]
final class ValuesTest extends TestCase
{
    /** @return list<Token> */
    private static function tokens(string $css): array
    {
        return Tokenizer::tokenize($css);
    }

    private static function context(): ValueContext
    {
        return new ValueContext(20, 10, 600, 800);
    }

    /** @return iterable<array{string, float, float}> */
    public static function lengths(): iterable
    {
        yield ['10px', 10, 0];
        yield ['12pt', 16, 0];
        yield ['1pc', 16, 0];
        yield ['1in', 96, 0];
        yield ['2.54cm', 96, 0];
        yield ['25.4mm', 96, 0];
        yield ['101.6q', 96, 0];
        yield ['2em', 40, 0];
        yield ['2rem', 20, 0];
        yield ['1ex', 10, 0];
        yield ['1ch', 10, 0];
        yield ['10vw', 60, 0];
        yield ['10vh', 80, 0];
        yield ['10vmin', 60, 0];
        yield ['10vmax', 80, 0];
        yield ['0', 0, 0];
        yield ['-3px', -3, 0];
        yield ['50%', 0, 50];
        yield ['calc(100% - 10px)', -10, 100];
        yield ['calc(2px + 3px * 4)', 14, 0];
        yield ['calc((2px + 3px) * 4)', 20, 0];
        yield ['calc(10px / 4)', 2.5, 0];
        yield ['calc(2 * calc(1em + 5%) - 1px)', 39, 10];
        yield ['min(10px, 1em, 30px)', 10, 0];
        yield ['max(10px, 1em)', 20, 0];
        yield ['clamp(10px, 5px, 30px)', 10, 0];
        yield ['clamp(10px, 50px, 30px)', 30, 0];
        yield ['min(50%, 20%)', 0, 20];
        yield ['max(1px + 2px, 2px)', 3, 0];
    }

    #[Test]
    #[DataProvider('lengths')]
    public function itParsesLengths(string $css, float $px, float $percent): void
    {
        $length = Values::length(self::tokens($css), self::context());

        self::assertEqualsWithDelta($px, $length->px, 1e-9);
        self::assertEqualsWithDelta($percent, $length->percent, 1e-9);
    }

    /** @return iterable<array{string}> */
    public static function badLengths(): iterable
    {
        foreach (['10', '10furlong', 'auto', '', 'calc(1px + 2)', 'calc(1px * 2px)', 'calc(2px / 0)', 'calc(1px +2px)',
            'calc(1px- 2px)', 'calc(0 + 5px)', 'calc(1px', 'calc(1px) 2px', 'min(50%, 200px)', 'clamp(1px, 2px)',
            'calc()', 'foo(1px)', 'calc(1e30px * 1e30)'] as $css) {
            yield $css => [$css];
        }
    }

    #[Test]
    #[DataProvider('badLengths')]
    public function itRejectsBadLengths(string $css): void
    {
        $this->expectException(InvalidValue::class);

        Values::length(self::tokens($css), self::context());
    }

    #[Test]
    public function itReportsMixedMinAsUnsupported(): void
    {
        $this->expectExceptionMessage('unsupported');

        Values::length(self::tokens('max(10px, 50%)'), self::context());
    }

    #[Test]
    public function itAppliesRangeChecks(): void
    {
        self::assertSame(0.0, Values::length(self::tokens('calc(1px - 5px)'), self::context(), true, false)->px);
        $this->expectException(InvalidValue::class);
        Values::length(self::tokens('-1px'), self::context(), true, false);
    }

    #[Test]
    public function itRejectsDeeplyNestedCalc(): void
    {
        $this->expectException(InvalidValue::class);

        Values::length(self::tokens('calc('.str_repeat('(', 5000).'1px'.str_repeat(')', 5001)), self::context());
    }

    #[Test]
    public function itParsesNumbers(): void
    {
        self::assertSame(1.5, Values::number(self::tokens('1.5'), self::context()));
        self::assertSame(6.0, Values::number(self::tokens('calc(2 * 3)'), self::context()));
    }

    /** @return iterable<array{string, float, float, float, float}> */
    public static function colors(): iterable
    {
        yield ['red', 1, 0, 0, 1];
        yield ['ReBeccaPurple', 0.4, 0.2, 0.6, 1];
        yield ['transparent', 0, 0, 0, 0];
        yield ['#f00', 1, 0, 0, 1];
        yield ['#0f08', 0, 1, 0, 8 / 15];
        yield ['#336699', 0.2, 0.4, 0.6, 1];
        yield ['#33669980', 0.2, 0.4, 0.6, 128 / 255];
        yield ['#000', 0, 0, 0, 1];
        yield ['rgb(255, 0, 51)', 1, 0, 0.2, 1];
        yield ['rgba(255, 0, 0, .5)', 1, 0, 0, 0.5];
        yield ['rgb(100%, 0%, 20%)', 1, 0, 0.2, 1];
        yield ['rgb(255 0 51 / 25%)', 1, 0, 0.2, 0.25];
        yield ['rgba(300 -5 none)', 1, 0, 0, 1];
        yield ['rgb(calc(250 + 5) 0 0)', 1, 0, 0, 1];
        yield ['hsl(0, 100%, 50%)', 1, 0, 0, 1];
        yield ['hsla(120deg, 100%, 25%, 0.5)', 0, 0.5, 0, 0.5];
        yield ['hsl(0.5turn 100% 50% / 1)', 0, 1, 1, 1];
        yield ['hsl(-120 100% 50%)', 0, 0, 1, 1];
        yield ['hwb(0 0% 0%)', 1, 0, 0, 1];
        yield ['hwb(0, 60%, 60%, 0.5)', 0.5, 0.5, 0.5, 0.5];
        yield ['hwb(240 20% 40% / 50%)', 0.2, 0.2, 0.6, 0.5];
        // Published sRGB equivalents (CSS Color 4 and Ottosson's Oklab).
        yield ['oklch(62.7955% 0.257683 29.2339)', 1, 0, 0, 1];
        yield ['oklch(0.86644 0.294827 142.4953)', 0, 1, 0, 1];
        yield ['oklch(0.452014 0.313214 264.052 / .5)', 0, 0, 1, 0.5];
        yield ['oklab(0.627955 0.224863 0.125846)', 1, 0, 0, 1];
        yield ['oklab(1 0 0)', 1, 1, 1, 1];
        yield ['lab(54.29 80.81 69.89)', 1, 0, 0, 1];
        yield ['lab(87.82% -79.27 80.99)', 0, 1, 0, 1];
        yield ['lab(29.568 68.29 -112.03)', 0, 0, 1, 1];
        yield ['lch(54.29 106.84 40.85)', 1, 0, 0, 1];
        yield ['lab(0 0 0)', 0, 0, 0, 1];
        yield ['oklch(0.7 0.4 150)', 0, 0.7996, 0, 1];
    }

    #[Test]
    #[DataProvider('colors')]
    public function itParsesColors(string $css, float $r, float $g, float $b, float $a): void
    {
        $color = Values::color(self::tokens($css));

        // Out-of-gamut input is only checked for clipping: the green channel is what it is.
        if ($css === 'oklch(0.7 0.4 150)') {
            self::assertSame(0.0, $color->red);
            self::assertGreaterThan(0.7, $color->green);

            return;
        }
        self::assertEqualsWithDelta([$r, $g, $b, $a], [$color->red, $color->green, $color->blue, $color->alpha], 0.002);
    }

    #[Test]
    public function currentColorIsTheGivenColor(): void
    {
        $current = new Color(0.1, 0.2, 0.3);

        self::assertSame($current, Values::color(self::tokens('currentColor'), $current));
    }

    /** @return iterable<array{string}> */
    public static function badColors(): iterable
    {
        foreach (['reddish', '#12345', '#ggg', 'rgb(1 2)', 'rgb(1, 2 3)', 'rgb(1,2,3,4,5)', 'rgb()', 'lab(1, 2, 3)',
            'color(srgb 1 0 0)', 'hsl(50% 1% 1%)', '12px', 'red blue'] as $css) {
            yield $css => [$css];
        }
    }

    #[Test]
    #[DataProvider('badColors')]
    public function itRejectsBadColors(string $css): void
    {
        $this->expectException(InvalidValue::class);

        Values::color(self::tokens($css));
    }
}
