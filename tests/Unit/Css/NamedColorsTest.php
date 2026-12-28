<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Css;

use Papyrus\Css\NamedColors;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(NamedColors::class)]
final class NamedColorsTest extends TestCase
{
    #[Test]
    public function itContainsExactly148Colours(): void
    {
        self::assertCount(148, NamedColors::RGB);
    }

    #[Test]
    public function keysAreLowercaseAscii(): void
    {
        foreach (array_keys(NamedColors::RGB) as $name) {
            self::assertIsString($name);
            self::assertMatchesRegularExpression('/^[a-z]+$/', $name);
        }
    }

    #[Test]
    public function keysAreSortedAlphabetically(): void
    {
        $keys = array_keys(NamedColors::RGB);
        $sorted = $keys;
        sort($sorted, SORT_STRING);

        self::assertSame($sorted, $keys);
    }

    #[Test]
    public function transparentAndCurrentColorAreExcluded(): void
    {
        self::assertArrayNotHasKey('transparent', NamedColors::RGB);
        self::assertArrayNotHasKey('currentcolor', NamedColors::RGB);
    }

    #[Test]
    public function everyGrayHasAMatchingGreySpelling(): void
    {
        $grays = array_filter(
            array_keys(NamedColors::RGB),
            static fn (string $name): bool => str_contains($name, 'gray'),
        );

        self::assertNotEmpty($grays);

        foreach ($grays as $gray) {
            $grey = str_replace('gray', 'grey', $gray);
            self::assertArrayHasKey($grey, NamedColors::RGB, "Missing {$grey}");
            self::assertSame(NamedColors::RGB[$gray], NamedColors::RGB[$grey], "{$gray} != {$grey}");
        }
    }

    #[Test]
    public function rebeccapurpleIsPresent(): void
    {
        self::assertSame(0x663399, NamedColors::RGB['rebeccapurple']);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function spotChecks(): iterable
    {
        yield 'black' => ['black', 0x000000];
        yield 'white' => ['white', 0xFFFFFF];
        yield 'red' => ['red', 0xFF0000];
        yield 'lime' => ['lime', 0x00FF00];
        yield 'blue' => ['blue', 0x0000FF];
        yield 'aqua' => ['aqua', 0x00FFFF];
        yield 'fuchsia' => ['fuchsia', 0xFF00FF];
        yield 'yellow' => ['yellow', 0xFFFF00];
        yield 'gray' => ['gray', 0x808080];
        yield 'silver' => ['silver', 0xC0C0C0];
        yield 'maroon' => ['maroon', 0x800000];
        yield 'olive' => ['olive', 0x808000];
        yield 'purple' => ['purple', 0x800080];
        yield 'teal' => ['teal', 0x008080];
        yield 'navy' => ['navy', 0x000080];
        yield 'orange' => ['orange', 0xFFA500];
        yield 'gold' => ['gold', 0xFFD700];
        yield 'tomato' => ['tomato', 0xFF6347];
        yield 'coral' => ['coral', 0xFF7F50];
        yield 'salmon' => ['salmon', 0xFA8072];
        yield 'crimson' => ['crimson', 0xDC143C];
        yield 'indigo' => ['indigo', 0x4B0082];
        yield 'violet' => ['violet', 0xEE82EE];
        yield 'lavender' => ['lavender', 0xE6E6FA];
        yield 'cornflowerblue' => ['cornflowerblue', 0x6495ED];
        yield 'dodgerblue' => ['dodgerblue', 0x1E90FF];
        yield 'steelblue' => ['steelblue', 0x4682B4];
        yield 'seagreen' => ['seagreen', 0x2E8B57];
        yield 'darkolivegreen' => ['darkolivegreen', 0x556B2F];
        yield 'chocolate' => ['chocolate', 0xD2691E];
        yield 'goldenrod' => ['goldenrod', 0xDAA520];
        yield 'hotpink' => ['hotpink', 0xFF69B4];
        yield 'wheat' => ['wheat', 0xF5DEB3];
        yield 'slategray' => ['slategray', 0x708090];
        yield 'papayawhip' => ['papayawhip', 0xFFEFD5];
        yield 'rebeccapurple' => ['rebeccapurple', 0x663399];
    }

    #[Test]
    #[DataProvider('spotChecks')]
    public function spotCheckValuesMatchCssSpecification(string $name, int $expected): void
    {
        self::assertArrayHasKey($name, NamedColors::RGB);
        self::assertSame($expected, NamedColors::RGB[$name]);
    }
}
