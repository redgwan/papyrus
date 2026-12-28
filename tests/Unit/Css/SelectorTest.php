<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Css;

use Papyrus\Css\Selector;
use Papyrus\Css\Tokenizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SelectorTest extends TestCase
{
    /** @return iterable<string, array{string, array{int, int, int}}> */
    public static function specificities(): iterable
    {
        foreach ([
            '*' => [0, 0, 0],
            'ul li' => [0, 0, 2],
            '#a.b c' => [1, 1, 1],
            '[href="#x.y"]' => [0, 1, 0],
            '[a=b i] p' => [0, 1, 1],
            'a:hover' => [0, 1, 1],
            ':is(#a, b) c' => [1, 0, 1],
            ':not(.a, p.b)' => [0, 1, 1],
            'a:has(> #b)' => [1, 0, 1],
            ':where(#a) b' => [0, 0, 1],
            ':is(:not(:where(#a), .b))' => [0, 1, 0],
            'li:nth-child(2n+1)' => [0, 1, 1],
            'li:nth-child(2 of #a, .b)' => [1, 1, 1],
            ':lang(en)' => [0, 1, 0],
            'p::before' => [0, 0, 2],
            'p:before' => [0, 0, 2],
            'p::marker' => [0, 0, 2],
            'p::part(x) b' => [0, 0, 3],
            str_repeat(':is(', 100).'#a'.str_repeat(')', 100) => [1, 0, 0],
        ] as $selector => $expected) {
            yield $selector => [$selector, $expected];
        }
    }

    /** @param array{int, int, int} $expected */
    #[DataProvider('specificities')]
    public function testSpecificity(string $selector, array $expected): void
    {
        self::assertSame($expected, Selector::specificity(Tokenizer::tokenize($selector)));
    }

    public function testSpecificityOfHostileNestingIsBounded(): void
    {
        $tokens = Tokenizer::tokenize(str_repeat(':is(', 100_000).'a'.str_repeat(')', 100_000));

        self::assertSame([0, 0, 0], Selector::specificity($tokens));
        self::assertFalse(Selector::isValid($tokens));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function pseudoElements(): iterable
    {
        yield 'double colon' => ['a::before', 'a', 'before'];
        yield 'legacy' => ['a:AFTER', 'a', 'after'];
        yield 'pseudo-class' => ['a:hover', 'a:hover', ''];
        yield 'alone' => ['::before', '*', 'before'];
        yield 'after a descendant space' => ['a ::before', 'a *', 'before'];
        yield 'after a combinator' => ['a>::marker', 'a>*', 'marker'];
        yield 'escaped colon' => ['a\\:before', 'a\\:before', ''];
    }

    #[DataProvider('pseudoElements')]
    public function testPseudoElement(string $selector, string $rest, string $name): void
    {
        [$tokens, $found] = Selector::pseudoElement(Tokenizer::tokenize($selector));

        self::assertSame([$rest, $name], [Tokenizer::serialize($tokens), $found]);
    }

    public function testSplitOnTopLevelCommasOnly(): void
    {
        $parts = Selector::split(Tokenizer::tokenize('a, :is(b, c), [d=","] ,e'));

        self::assertSame(
            ['a', ':is(b, c)', '[d=","]', 'e'],
            array_map(static fn (array $p): string => Tokenizer::serialize($p), $parts),
        );
    }
}
