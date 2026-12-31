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
            'i:nth-child(odd)', 'div b:nth-last-of-type(2n + 1)', 'div > :nth-child(1 of .a)', 'b:is(.a, .b):first-child', '[title="a b"] b', 'b:first-of-type', 'b:last-of-type', 'i:only-of-type', 'b:nth-of-type(-n+2)', ':nth-last-child(even)', ':nth-child(-2n+3)', ':nth-child(n+3)', ':nth-child(2)', 'b:nth-last-child(2n of :not(.a))', ':empty', 'b:not(:first-of-type)', 'i[title~=b]:not(p i)',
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

    /** @return iterable<string, array{string, string, int}> */
    public static function costly(): iterable
    {
        $many = str_repeat('<p>', 20_000);
        $types = implode('', array_map(static fn (int $i): string => "<x$i></x$i>", range(1, 20_000)));
        $names = implode(' ', array_map(static fn (int $i): string => "a$i", range(1, 1000)));
        yield 'positions' => [str_repeat('<p>', 75_000), 'p:nth-child(even)', 37_500];
        yield 'many positions' => [$many, 'p'.str_repeat(':nth-last-child(n+1)', 400), 20_000];
        yield 'types' => [$types, 'body > '.str_repeat(':first-of-type', 100), 20_000];
        yield 'descendants of an ancestor' => ["<div>$many</div>", ':has(.q, .r, .s, .t) p', 0];
        yield 'an ancestor with comments' => ['<div>'.str_repeat('<!---->', 20_000)."$many</div>", 'div:is('.implode(', ', array_fill(0, 50, ':empty')).') p', 0];
        yield 'comments between siblings' => ['<b>'.str_repeat('<!---->', 20_000)."<i>$many", 'b + i p', 0];
        yield 'an ancestor with a long class' => ['<div class="'.str_repeat('a ', 500_000)."\">$many</div>", '.q p', 0];
        yield 'an ancestor with a long attribute' => ['<div title="'.str_repeat('a', 1_000_000)."\">$many</div>", '[title*=ab] p', 0];
        yield 'an ancestor with many attributes' => ["<div $names>$many</div>", ':is('.implode(',', array_map(static fn (int $i): string => "[b$i]", range(1, 200))).') p', 0];
        yield 'a long class tested often' => ['<p class="'.str_repeat('a ', 100_000).'b">', 'p'.str_repeat('.b', 30_000), 1];
        yield 'ways through long classes' => [str_repeat('<div class="'.str_repeat('a ', 499).'">', 190).$many, '.q .r p', 0];
    }

    #[DataProvider('costly')]
    public function testWhatTheDomIsSlowAtIsMatchedInOnePass(string $body, string $selector, int $count): void
    {
        $matcher = new Matcher($this->document($body));
        $start = hrtime(true);

        self::assertCount($count, $matcher->find(Tokenizer::tokenize($selector)) ?? [1, 2]);
        self::assertLessThan(3.0, (hrtime(true) - $start) / 1e9);
    }

    /** The forms that are left to the DOM, on the documents where they take longest. */
    public function testWhatIsLeftToTheDomIsQuick(): void
    {
        $attributes = implode(' ', array_map(static fn (int $i): string => "a$i=".str_repeat('x', 90), range(1, 20)));
        $many = str_repeat('<p>', 40_000);
        $documents = [
            str_repeat('<div>', 190).$many,
            str_repeat("<div $attributes>", 150).$many,
            str_repeat('<div class="'.str_repeat('a ', 49).'">', 190).$many,
            str_repeat("<p $attributes>", 15_000),
            str_repeat('<!---->', 3000).str_repeat('<p>', 3000),
        ];
        $selectors = [
            '.q p', '.q div p', '.q div div p', '[a20*=xy] p', '.q + p', '.q ~ p', '.q ~ p ~ p', 'p:first-child ~ .q', str_repeat('.a', 20).' p',
            str_repeat('.a', 20), ':is('.implode(',', array_fill(0, 19, '[a20*=xy]')).')', str_repeat(':first-child', 20),
        ];
        $native = 0;
        foreach ($documents as $body) {
            $matcher = new Matcher($this->document($body));
            foreach ($selectors as $selector) {
                $start = hrtime(true);
                $native += is_array($matcher->find(Tokenizer::tokenize($selector))) ? 0 : 1;

                self::assertLessThan(3.0, (hrtime(true) - $start) / 1e9, $selector);
            }
        }
        self::assertGreaterThan(20, $native);
    }

    public function testVeryLongTextIsNotLookedForInAttributes(): void
    {
        $matcher = new Matcher($this->document('<p title="'.str_repeat('a', 1_000_000).'">'));

        self::assertNull($matcher->find(Tokenizer::tokenize('[title*="'.str_repeat('a', 5000).'b"]')));
    }

    private function document(string $body): HTMLDocument
    {
        return HTMLDocument::createFromString("<body>$body", LIBXML_NOERROR);
    }

    public function testAListOfSelectorsIsMatchedOnceAndInDocumentOrder(): void
    {
        $document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><h2 id=a>x</h2><h1 id=b>x</h1><h2 id=c class=n>x</h2>');
        $ids = [];
        foreach (\Papyrus\Html\SelectorLookup::all(new Matcher($document), 'h1, h2, .n') as $element) {
            $ids[] = $element->id;
        }

        self::assertSame(['a', 'b', 'c'], $ids);
        self::assertSame('a', \Papyrus\Html\SelectorLookup::first(new Matcher($document), '.n, h2:has(~ .n)')?->id);
    }
}
