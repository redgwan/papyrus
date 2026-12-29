<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Style;

use Papyrus\Style\Length;
use PHPUnit\Framework\TestCase;

final class LengthTest extends TestCase
{
    public function testAddsPixelsAndAPercentageOfTheBase(): void
    {
        self::assertSame(7.0, (new Length(7))->resolve(200));
        self::assertSame(-13.0, (new Length(7, -10))->resolve(200));
    }

    public function testNestedPercentagesStayFinite(): void
    {
        $up = $down = 100.0;
        for ($i = 0; $i < 200; $i++) {
            $up = (new Length(0, 900_000))->resolve($up);
            $down = (new Length(-5, -900_000))->resolve(abs($down));
        }

        self::assertSame([1e12, -1e12], [$up, $down]);
        self::assertSame(0.0, (new Length(0))->resolve(INF));
    }
}
