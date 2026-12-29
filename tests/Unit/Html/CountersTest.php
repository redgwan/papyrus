<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Html;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Html\Counters;
use Papyrus\Style\ComputedStyle;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CountersTest extends TestCase
{
    #[Test]
    public function an_earlier_state_can_be_asked_for_after_the_counter_has_gone(): void
    {
        $counters = new Counters(new Warnings);
        $counters->apply(new ComputedStyle(counterReset: [['a', 1]]), 2);
        $first = $counters->now();
        $counters->apply(new ComputedStyle(counterReset: [['a', 5]]), 3);
        $counters->apply(new ComputedStyle(counterIncrement: [['a', 2]]), 4);
        $second = $counters->now();
        $counters->leave(2);
        $counters->leave(1);

        self::assertSame('1', $counters->text('a', 'decimal', '.', $first));
        self::assertSame('1.7', $counters->text('a', 'decimal', '.', $second));
        self::assertSame('vii', $counters->text('a', 'lower-roman', null, $second));
        self::assertSame('0', $counters->text('a', 'decimal'));
        self::assertSame('0', $counters->text('a', 'decimal', null, 0));
    }

    #[Test]
    public function a_counter_that_nothing_reset_starts_where_it_is_used(): void
    {
        $counters = new Counters(new Warnings);
        $counters->apply(new ComputedStyle(counterIncrement: [['a', 3]]), 3);

        self::assertSame('3', $counters->text('a', 'decimal'));
        $counters->leave(2);
        self::assertSame('0', $counters->text('a', 'decimal'));
    }

    #[Test]
    public function values_stop_at_the_ends_of_32_bits(): void
    {
        $counters = new Counters(new Warnings);
        $counters->apply(new ComputedStyle(counterReset: [['a', -2147483648]], counterIncrement: [['a', -1]]), 1);

        self::assertSame('-2147483648', $counters->text('a', 'decimal'));
    }
}
