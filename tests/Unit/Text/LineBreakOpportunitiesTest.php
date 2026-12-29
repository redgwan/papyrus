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
        yield 'middle dot' => ["col\u{B7}legi"];
        yield 'decomposed Vietnamese' => ["Vie\u{302}\u{323}t |Na\u{323}n"];
        yield 'combining overline' => ["x\u{305}y"];
        yield 'CJK' => ['中|文|字'];
        yield 'kana' => ['ひ|ら|カ|ター|ｶﾞ|ﾀ'];
        yield 'shared CJK marks' => ['ア・|イ|゠|ウ|㈠|㍻|年'];
        yield 'CJK and Latin' => ['ab|中|cd'];
        yield 'CJK punctuation' => ['中、|文。|「字」|好！？'];
        yield 'opening bracket' => ['中|（文）|字'];
        yield 'image' => ["ab|\u{FFFC}|cd"];
    }

    #[Test]
    #[DataProvider('styled')]
    public function it_follows_line_break_and_word_break(string $strictness, string $words, string $expected): void
    {
        $marked = LineBreakOpportunities::mark(str_replace('|', '', $expected), [[0, $strictness, $words]]);

        self::assertSame($expected, str_replace(LineBreakOpportunities::MARK, '|', $marked));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function styled(): iterable
    {
        yield 'small kana stay with what they follow' => ['auto', 'normal', 'しゃ|し|んー々。'];
        yield 'strict keeps the wave dash' => ['strict', 'normal', '一〜|二'];
        yield 'normal breaks before small kana' => ['normal', 'normal', 'し|ゃ|し|ん|ー'];
        yield 'loose breaks before iteration marks and between leaders' => ['loose', 'normal', '人|々|……|中|・|文'];
        yield 'normal keeps punctuation' => ['normal', 'normal', '中。|文、|「字」|人々'];
        yield 'keep-all, Korean' => ['auto', 'keep-all', '한국어 |조판을 |한다'];
        yield 'keep-all, Chinese' => ['auto', 'keep-all', '中文，|排版。|很好'];
        yield 'normal, Korean' => ['auto', 'normal', '한|국|어 |조|판'];
        yield 'break-all with CJK' => ['auto', 'break-all', 'a|b|1|2|中|c|d'];
        yield 'break-all keeps punctuation' => ['auto', 'break-all', 'a|b.|c)|中'];
        yield 'anywhere' => ['anywhere', 'normal', 'a|b|.|中|。|x |y'];
        yield 'anywhere without CJK' => ['anywhere', 'normal', 'a|b|. |x́|y'];
    }

    #[Test]
    #[DataProvider('mixed')]
    public function it_leaves_text_away_from_cjk_characters_to_the_simple_rules(string $expected): void
    {
        $marked = LineBreakOpportunities::mark(str_replace('|', '', $expected));

        self::assertSame($expected, str_replace(LineBreakOpportunities::MARK, '|', $marked));
    }

    /** @return iterable<string, array{string}> */
    public static function mixed(): iterable
    {
        yield 'a slash stays' => ['and/or |中|a/b?c |文'];
        yield 'punctuation after a space, as UAX #14 next to CJK' => ['中 ! |a |!'];
        yield 'quotes' => ['中|“文”|中'];
        yield 'line feed' => ["中\n文"];
    }
}
