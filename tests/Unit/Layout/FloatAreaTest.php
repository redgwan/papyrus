<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Layout\Band;
use Papyrus\Layout\FloatArea;
use Papyrus\Layout\Side;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The area against a slow list of all floats, which looks at each of them for every question. */
final class FloatAreaTest extends TestCase
{
    #[Test]
    public function floats_stand_beside_each_other_and_then_below(): void
    {
        $area = new FloatArea;
        self::assertSame([0.0, 0.0, 100.0], self::place($area, Side::Left, 40.0, 50.0));
        self::assertSame([0.0, 40.0, 100.0], self::place($area, Side::Left, 40.0, 20.0));
        self::assertSame([20.0, 40.0, 100.0], self::place($area, Side::Right, 30.0, 10.0));
        self::assertSame([50.0, 0.0, 100.0], self::place($area, Side::Left, 90.0, 10.0));
        self::assertSame(60.0, $area->bottom(Side::Left));
        self::assertSame(30.0, $area->bottom(Side::Right));
        self::assertSame(60.0, $area->bottom(Side::Both));
    }

    #[Test]
    public function no_float_is_higher_than_one_before_it(): void
    {
        $area = new FloatArea;
        self::place($area, Side::Left, 60.0, 10.0);
        self::place($area, Side::Left, 60.0, 10.0);

        self::assertSame([10.0, 60.0, 100.0], self::place($area, Side::Right, 5.0, 10.0));
    }

    #[Test]
    public function a_float_wider_than_its_container_goes_below_the_others_and_sticks_out(): void
    {
        $area = new FloatArea;
        self::place($area, Side::Left, 10.0, 25.0);

        self::assertSame([25.0, 0.0, 100.0], self::place($area, Side::Left, 300.0, 10.0));
        self::assertSame([35.0, 0.0, 100.0], self::place($area, Side::Right, 300.0, 10.0));
    }

    #[Test]
    public function a_line_at_the_end_of_a_float_is_below_it_in_spite_of_rounding(): void
    {
        $area = new FloatArea;
        $area->occupy(Side::Left, 0.0, 0.0, 10.0, 0.3);

        self::assertFalse($area->band(0.1 + 0.1 + 0.0999999, 5.0, 0.0, 100.0)->isNarrow);
    }

    #[Test]
    public function random_floats_stand_where_the_slow_list_puts_them(): void
    {
        mt_srand(20261230);
        for ($run = 0; $run < 10000; $run++) {
            $this->compare($run);
        }
    }

    /** @return iterable<string, array{\Closure(int): array{Side, float, float, float}}> */
    public static function manyFloats(): iterable
    {
        yield 'one row after another' => [static fn (int $i): array => [Side::Left, 1.0, 1.0, 0.0]];
        yield 'each shorter than the one before' => [static fn (int $i): array => [Side::Left, 0.001, 100001.0 - $i, 0.0]];
        yield 'each higher than the one before' => [static fn (int $i): array => [Side::Left, 0.001, 1.0 + $i, 0.0]];
        yield 'left and right in turn' => [static fn (int $i): array => [$i % 2 === 0 ? Side::Left : Side::Right, 60.0, 2.0, 0.0]];
        yield 'without any size' => [static fn (int $i): array => [Side::Left, 0.0, 0.0, 0.0]];
        yield 'too wide' => [static fn (int $i): array => [Side::Right, 1000.0, 1.0, 0.0]];
        yield 'in containers of many widths' => [static fn (int $i): array => [Side::Left, 90.0 - $i % 90, 1.0 + $i % 7, (float) ($i % 60)]];
    }

    /** @param \Closure(int): array{Side, float, float, float} $float */
    #[Test]
    #[DataProvider('manyFloats')]
    public function a_hundred_thousand_floats_take_little_time(\Closure $float): void
    {
        $start = getrusage();
        $area = new FloatArea;
        for ($i = 0; $i < 100000; $i++) {
            [$side, $width, $height, $left] = $float($i);
            self::place($area, $side, $width, $height, $left);
            $width = $area->band($area->top, 10.0, 0.0, 100.0)->width();
            self::assertLessThanOrEqual(100.0, $width);
        }
        $end = getrusage();
        self::assertIsArray($start);
        self::assertIsArray($end);

        self::assertLessThan(3.0, $end['ru_utime.tv_sec'] - $start['ru_utime.tv_sec'] + ($end['ru_utime.tv_usec'] - $start['ru_utime.tv_usec']) / 1e6);
    }

    /** @return array{float, float, float} */
    private static function place(FloatArea $area, Side $side, float $width, float $height, float $left = 0.0): array
    {
        $band = $area->find(0.0, $width, $left, 100.0);
        $area->occupy($side, $side === Side::Left ? $band->left : $band->right - $width, $band->y, $width, $height);

        return [$band->y, $band->left, $band->right];
    }

    private function compare(int $run): void
    {
        $area = new FloatArea;
        /** @var list<array{Side, float, float, float, float}> $all side, left, right, top, bottom */
        $all = [];
        $y = 0.0;
        for ($i = mt_rand(1, 14); $i > 0; $i--) {
            $side = mt_rand(0, 1) === 0 ? Side::Left : Side::Right;
            $left = (float) [0, 0, 0, 10, 25][mt_rand(0, 4)];
            $right = (float) [100, 100, 100, 90, 60][mt_rand(0, 4)];
            $width = (float) [0, 5, 10, 30, 45, 70, 120][mt_rand(0, 6)];
            $height = (float) [0, 5, 10, 20, 50, 90][mt_rand(0, 5)];
            $y += [0, 0, 0, 7, 20][mt_rand(0, 4)];

            $band = $area->find($y, $width, $left, $right);
            $expected = self::slowPlace($all, $y, $width, $left, $right);
            self::assertSame($expected, [$band->y, $band->left, $band->right], "run $run");
            $x = $side === Side::Left ? $band->left : $band->right - $width;
            $area->occupy($side, $x, $band->y, $width, $height);
            $all[] = [$side, $x, $x + $width, $band->y, $band->y + $height];

            $at = (float) mt_rand(0, 150);
            $over = (float) [0, 1, 12, 60, 1000][mt_rand(0, 4)];
            $band = $area->band($at, $over, $left, $right);
            self::assertSame(self::slowBand($all, $at, $over, $left, $right), [$band->left, $band->right], "run $run");
            self::checkNext($area, $band, $over, $left, $right);
            foreach ([Side::Left, Side::Right, Side::Both] as $clear) {
                $bottoms = array_column(array_filter($all, static fn (array $float): bool => $clear->holds($float[0])), 4);
                self::assertSame($bottoms === [] ? -INF : max($bottoms), $area->bottom($clear));
            }
        }
    }

    /** Going down gives no more room before the y named by the band. */
    private static function checkNext(FloatArea $area, Band $band, float $height, float $left, float $right): void
    {
        self::assertGreaterThan($band->y, $band->next);
        self::assertTrue($band->next < INF || ! $band->isNarrow);
        for ($y = $band->y + 1; $y < min($band->next, 260.0); $y += 3) {
            $lower = $area->band($y, $height, $left, $right);
            self::assertTrue($lower->left >= $band->left && $lower->right <= $band->right);
        }
    }

    /**
     * @param  list<array{Side, float, float, float, float}>  $all
     * @return array{float, float, float}
     */
    private static function slowPlace(array $all, float $y, float $width, float $left, float $right): array
    {
        $y = max([$y, ...array_column($all, 3)]);
        $tries = [$y, ...array_filter(array_column($all, 4), static fn (float $bottom): bool => $bottom > $y)];
        sort($tries);
        foreach ($tries as $try) {
            [$from, $to] = self::slowBand($all, $try, 0.0, $left, $right);
            if ($width <= $to - $from || ($from === $left && $to === $right)) {
                return [$try, $from, $to];
            }
        }
        self::fail('There is always room below all floats.');
    }

    /**
     * @param  list<array{Side, float, float, float, float}>  $all
     * @return array{float, float}
     */
    private static function slowBand(array $all, float $y, float $height, float $left, float $right): array
    {
        foreach ($all as [$side, $from, $to, $top, $bottom]) {
            if ($bottom <= $y || ($top > $y && $top >= $y + $height) || $bottom <= $top) {
                continue;
            }
            if ($side === Side::Left) {
                $left = max($left, $to);
            } else {
                $right = min($right, $from);
            }
        }

        return [$left, $right];
    }
}
