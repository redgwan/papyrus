<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Pdf;

use Papyrus\Pdf\PageLabels;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PageLabelsTest extends TestCase
{
    #[Test]
    public function nothing_is_written_while_each_page_shows_its_place(): void
    {
        $labels = new PageLabels;
        foreach ([1 => 'lower-roman', 2 => 'decimal'] as $number => $style) {
            $labels->add($number);
            $labels->number($number, $style);
        }

        self::assertSame([], $labels->ranges());
    }

    #[Test]
    public function pages_that_count_on_share_a_range(): void
    {
        $labels = new PageLabels;
        foreach ([[1, 'lower-roman'], [2, 'lower-roman'], [1, 'bengali'], [2, 'bengali'], [3, 'upper-roman']] as $i => [$number, $style]) {
            $labels->add($i + 1);
            $labels->number($number, $style);
        }
        // A page of another file has its place as its number.
        $labels->add(6);

        self::assertSame([
            ['startPage' => 0, 'style' => 'lower-roman', 'firstNumber' => 1],
            ['startPage' => 2, 'style' => 'decimal', 'firstNumber' => 1],
            ['startPage' => 4, 'style' => 'upper-roman', 'firstNumber' => 3],
            ['startPage' => 5, 'style' => 'decimal', 'firstNumber' => 6],
        ], $labels->ranges());
    }

    #[Test]
    public function numbers_a_viewer_cannot_count_to_are_given_as_text(): void
    {
        $labels = new PageLabels;
        foreach ([[0, 'decimal'], [-4, 'lower-roman'], [27, 'lower-alpha'], [4000, 'upper-roman']] as $i => [$number, $style]) {
            $labels->add($i + 1);
            $labels->number($number, $style);
        }

        self::assertSame([
            ['startPage' => 0, 'prefix' => '0'],
            ['startPage' => 1, 'prefix' => '-4'],
            ['startPage' => 2, 'prefix' => 'aa'],
            ['startPage' => 3, 'style' => 'decimal', 'firstNumber' => 4000],
        ], $labels->ranges());
    }
}
