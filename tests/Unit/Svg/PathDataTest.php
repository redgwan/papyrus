<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Svg;

use Papyrus\Svg\PathData;
use Papyrus\Svg\SvgRefused;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PathDataTest extends TestCase
{
    #[Test]
    #[TestWith(['M1 2L3 4', "1 2 m\n3 4 l\n"])]
    #[TestWith(['m1 2 3 4', "1 2 m\n4 6 l\n"])]
    #[TestWith(['M1,1h4v5H0V0z', "1 1 m\n5 1 l\n5 6 l\n0 6 l\n0 0 l\nh\n"])]
    #[TestWith(['M0 0C1 2 3 4 5 6S9 10 11 12', "0 0 m\n1 2 3 4 5 6 c\n7 8 9 10 11 12 c\n"])]
    #[TestWith(['M0 0Q3 3 6 0T12 0', "0 0 m\n2 2 4 2 6 0 c\n8 -2 10 -2 12 0 c\n"])]
    #[TestWith(['M.5.5-1-1', "0.5 0.5 m\n-1 -1 l\n"])]
    #[TestWith(['M0 0 L1e1 0zl1 1', "0 0 m\n10 0 l\nh\n0 0 m\n1 1 l\n"])]
    public function commands_become_the_operators_of_a_pdf(string $data, string $expected): void
    {
        $path = new PathData();
        self::assertTrue($path->read($data));
        self::assertSame($expected, $path->path);
    }

    #[Test]
    public function an_arc_ends_where_it_says_and_bulges_as_the_flags_say(): void
    {
        // A half circle of radius 10 from (0,0) to (20,0): swept one way it goes above, the other below.
        foreach ([[1, -10.0], [0, 0.0]] as [$sweep, $top]) {
            $path = new PathData();
            self::assertTrue($path->read("M0 0A10 10 0 0 $sweep 20 0"));
            self::assertStringEndsWith(" 20 0 c\n", $path->path);
            [$x, $y, $width, $height] = $path->box() ?? [0.0, 0.0, 0.0, 0.0];
            self::assertEqualsWithDelta([0.0, $top, 20.0, 10.0], [$x, $y, $width, $height], 0.01);
        }
    }

    #[Test]
    public function arc_flags_may_be_written_without_spaces_and_short_radii_grow(): void
    {
        $path = new PathData();
        self::assertTrue($path->read('M0 0a1 1 0 0120 0'));
        self::assertEqualsWithDelta([0.0, -10.0, 20.0, 10.0], $path->box(), 0.01);
    }

    #[Test]
    public function reading_stops_at_the_first_error(): void
    {
        $path = new PathData();
        self::assertFalse($path->read('M0 0 L5 5 L6 nonsense L7 7'));
        self::assertSame("0 0 m\n5 5 l\n", $path->path);

        $path = new PathData();
        self::assertFalse($path->read('L5 5'));
        self::assertSame('', $path->path);
    }

    #[Test]
    #[TestWith(['M1e999 -1e999L1e308 1e308'])]
    #[TestWith(['M0 0A1e308 1e-308 1e308 1 1 -1e308 5'])]
    #[TestWith(['M0 0C1e99 1e99 -1e99 -1e99 1e-99 1e-99'])]
    public function no_number_a_pdf_cannot_hold_is_written(string $data): void
    {
        $path = new PathData();
        $path->read($data);
        self::assertDoesNotMatchRegularExpression('/inf|nan|[0-9]e/i', $path->path);
    }

    #[Test]
    public function segments_beyond_the_maximum_are_refused(): void
    {
        $this->expectException(SvgRefused::class);
        (new PathData(maximum: 3))->read('M0 0l1 1 1 1 1 1');
    }
}
