<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Css;

use Dom\Element;
use Dom\HTMLDocument;
use Papyrus\Css\DomSelector;
use Papyrus\Css\Matcher;
use Papyrus\Css\Tokenizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MatcherTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function selectors(): iterable
    {
        foreach ([
            '*', 'b', '.a', 'div .a', 'div > .a', '.a + b', '.a ~ b', 'div .a ~ i > b', 'div  >  i', '#one b',
            'div div b', 'b ~ i ~ b', ':is(div .a, i) b', ':where(.a + b)', 'b:not(.a b, i > b)', 'b:not(:not(div > b))',
            ':has(b)', 'div:has(> .a)', '.a:has(+ b)', '.a:has(~ i, > b)', 'div:has(.a > b + i)', 'div:has(div:has(.a ~ b)) i',
            'i:nth-child(odd)', 'div b:nth-last-of-type(2n + 1)', 'div > :nth-child(1 of .a)', 'b:is(.a, .b):first-child', '[title="a b"] b', 'i[title~=b]:not(p i)',
        ] as $selector) {
            yield $selector => [$selector];
        }
    }

    #[DataProvider('selectors')]
    public function testMatchingByStepsFindsWhatTheDomFinds(string $selector): void
    {
        $document = $this->document('<div id=one><b class=a>x</b><i><b>x</b><b class=b></b><i title="a b"><b></b></i></i><b></b></div>'
            .'<div class=a><div><i class=a><b class="a b"></b><i></i></i><b></b><i title=b><b></b></i></div><b></b><div><i></i></div></div><i><b></b></i>');
        $tokens = Tokenizer::tokenize($selector);
        $expected = iterator_to_array($document->querySelectorAll(DomSelector::from($tokens)), false);
        $found = (new Matcher($document, 0.0))->find($tokens);

        self::assertNotSame([], $expected);
        self::assertNotNull($found);
        self::assertSame($expected, [...$found]);
    }

    /** @return iterable<string, array{string}> */
    public static function manyWays(): iterable
    {
        yield 'ancestors' => ['.q '.str_repeat('div ', 20).'p'];
        yield 'siblings' => ['.q ~ '.str_repeat('p ~ ', 6).'p'];
        yield 'both, in :is()' => [':is(.q '.str_repeat('div ', 6).':is(.q ~ p ~ p)) ~ p ~ p'];
        yield 'descendants' => [':has(* * * * * .q)'];
        yield 'later siblings' => ['p:has(~ p:has(~ p:has(~ .q)))'];
    }

    #[DataProvider('manyWays')]
    public function testTheWaysToMatchAreNotTriedOneByOne(string $selector): void
    {
        $document = $this->document(str_repeat('<div>', 180).str_repeat('<p>', 2000));
        $start = hrtime(true);

        self::assertCount(0, (new Matcher($document))->find(Tokenizer::tokenize($selector)) ?? [1]);
        self::assertLessThan(5.0, (hrtime(true) - $start) / 1e9);
    }

    public function testPositionsAmongVeryManySiblingsAreNotCountedOverAndOver(): void
    {
        $matcher = new Matcher($this->document(str_repeat('<p>', 6000)));

        self::assertNull($matcher->find(Tokenizer::tokenize('p'.str_repeat(':nth-last-child(n+1)', 400))));
        self::assertCount(3000, $matcher->find(Tokenizer::tokenize('p:nth-child(even)')) ?? []);
    }

    public function testLongAttributesAreNotReadOverAndOver(): void
    {
        $matcher = new Matcher($this->document('<p class="'.str_repeat('a ', 100_000).'b">'));

        self::assertNull($matcher->find(Tokenizer::tokenize('p'.str_repeat('.b', 30_000))));
        self::assertCount(1, $matcher->find(Tokenizer::tokenize('p'.str_repeat('.b', 30))) ?? []);
    }

    private function document(string $body): HTMLDocument
    {
        return HTMLDocument::createFromString("<body>$body", LIBXML_NOERROR);
    }
}
