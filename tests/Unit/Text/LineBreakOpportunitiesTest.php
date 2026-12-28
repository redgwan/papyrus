<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Text;

use Papyrus\Text\LineBreakOpportunities;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LineBreakOpportunitiesTest extends TestCase
{
    #[Test]
    #[DataProvider('texts')]
    public function it_marks_where_a_line_may_break(string $expected): void
    {
        $marked = LineBreakOpportunities::mark(str_replace('|', '', $expected));

        self::assertSame($expected, str_replace(LineBreakOpportunities::MARK, '|', $marked));
    }

    /** @return iterable<string, array{string}> */
    public static function texts(): iterable
    {
        yield 'spaces' => ['a  |bc |d'];
        yield 'hyphen between letters' => ['well-|known'];
        yield 'dashes' => ["a\u{2013}|b\u{2014}|c"];
        yield 'minus before a digit' => ['-5 |x-5'];
        yield 'years' => ['2020-2021'];
        yield 'leading hyphen' => ['-ab'];
        yield 'soft hyphen' => ["ab\u{00AD}|cd"];
        yield 'zero-width space' => ["ab\u{200B}|cd"];
        yield 'no-break space' => ["a\u{00A0}b"];
        yield 'CJK' => ['中|文|字'];
        yield 'CJK and Latin' => ['ab|中|cd'];
        yield 'CJK punctuation' => ['中、|文。|「字」|好！？'];
        yield 'opening bracket' => ['中|（文）|字'];
        yield 'image' => ["ab|\u{FFFC}|cd"];
    }
}
