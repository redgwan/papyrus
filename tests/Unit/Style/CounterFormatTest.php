<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Style;

use Papyrus\Style\CounterFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CounterFormatTest extends TestCase
{
    /** @return iterable<array{int, string, string}> */
    public static function values(): iterable
    {
        yield [7, 'decimal', '7'];
        yield [7, 'decimal-leading-zero', '07'];
        yield [2026, 'bengali', '২০২৬'];
        yield [-3, 'bengali', '-৩'];
        yield [1234567890, 'devanagari', '१२३४५६७८९०'];
        yield [-20, 'gurmukhi', '-੨੦'];
        yield [39, 'gujarati', '૩૯'];
        yield [48, 'oriya', '୪୮'];
        yield [57, 'tamil', '௫௭'];
        yield [66, 'telugu', '౬౬'];
        yield [75, 'kannada', '೭೫'];
        yield [84, 'malayalam', '൮൪'];
        yield [28, 'lower-alpha', 'ab'];
        yield [3, 'upper-latin', 'C'];
        yield [1984, 'upper-roman', 'MCMLXXXIV'];
        yield [4000, 'lower-roman', '4000'];
        yield [2, 'lower-greek', 'β'];
        yield [2026, 'arabic-indic', '٢٠٢٦'];
        yield [-45, 'persian', '-۴۵'];
        yield [0, 'hebrew', '0'];
        yield [15, 'hebrew', 'טו'];
        yield [116, 'hebrew', 'קטז'];
        yield [5786, 'hebrew', 'ה׳תשפו'];
        yield [11000, 'hebrew', '11000'];
        yield [5, 'urdu', '5'];
        yield [5, 'nonsense', '5'];
    }

    #[Test]
    #[DataProvider('values')]
    public function writes_the_value(int $value, string $style, string $expected): void
    {
        self::assertSame($expected, CounterFormat::format($value, $style));
    }
}
