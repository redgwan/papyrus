<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Style;

use Papyrus\Style\ComputedStyle;
use Papyrus\Style\PageCounter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PageCounterTest extends TestCase
{
    #[Test]
    public function only_the_page_counter_is_read(): void
    {
        self::assertNull(PageCounter::change(new ComputedStyle(counterReset: [['chapter', 1]], counterIncrement: [['pages', 1]])));
        self::assertSame([4, null, null], PageCounter::change(new ComputedStyle(counterReset: [['page', 2], ['x', 9], ['page', 4]])));
        self::assertSame([null, 5, 8], PageCounter::change(new ComputedStyle(counterIncrement: [['page', 2], ['page', 3]], counterSet: [['page', 8]])));
    }

    #[Test]
    public function adding_stops_at_the_ends_of_the_range(): void
    {
        self::assertSame(2147483647, PageCounter::add(2147483647, 2147483647));
        self::assertSame(-2147483648, PageCounter::add(-2147483648, -1));
        self::assertSame(3, PageCounter::add(5, -2));
    }
}
