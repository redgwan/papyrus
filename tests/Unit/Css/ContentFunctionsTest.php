<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Css;

use Papyrus\Css\Content;
use Papyrus\Css\InvalidValue;
use Papyrus\Css\RunningElement;
use Papyrus\Css\Tokenizer;
use Papyrus\Diagnostics\Warnings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ContentFunctionsTest extends TestCase
{
    #[Test]
    public function counters_and_targets_are_parsed(): void
    {
        $value = Tokenizer::tokenize('counters(a, ".", upper-roman) target-counters(url(#x), b, "-") target-text("#y", first-letter)');

        self::assertSame([
            ['counter', 'a', 'upper-roman', '.'],
            ['target-counter', ['string', '#x'], 'b', 'decimal', '-'],
            ['target-text', ['string', '#y'], 'first-letter'],
        ], Content::parse($value, new Warnings));
    }

    #[Test]
    public function no_space_is_needed_between_the_parts(): void
    {
        self::assertSame(
            [['string', 'p. '], ['counter', 'a', 'decimal', null], ['string', '.'], ['attr', 'x']],
            Content::parse(Tokenizer::tokenize('"p. "counter(a)"."attr(x)'), new Warnings),
        );
    }

    #[Test]
    public function margin_boxes_read_strings_and_running_elements(): void
    {
        $counter = static fn (): string => '';
        $string = static fn (string $name, string $keyword): string => "$name:$keyword";

        self::assertSame('a:first b:last', Content::evaluate(Tokenizer::tokenize('string(a) " " string(b, last)'), new Warnings, $counter, $string));
        self::assertEquals(new RunningElement('h', 'start'), Content::evaluate(Tokenizer::tokenize('element(h, start)'), new Warnings, $counter));
    }

    #[Test]
    public function a_margin_box_text_is_not_joined_far_past_its_limit(): void
    {
        $value = Tokenizer::tokenize(str_repeat('string(s) ', 2000));
        $string = static fn (): string => str_repeat('x', 4000);

        $text = Content::evaluate($value, new Warnings, static fn (): string => '', $string, 4096);

        self::assertIsString($text);
        self::assertSame(8000, strlen($text));
    }

    /** @return iterable<string, array{string}> */
    public static function invalid(): iterable
    {
        foreach (['counter()', 'counter(a, b, c)', 'counters(a)', 'counter("a")', 'target-counter("#a")', 'target-counter(5, page)',
            'target-text(attr(href), middle)', 'content()'] as $value) {
            yield $value => [$value];
        }
    }

    #[Test]
    #[DataProvider('invalid')]
    public function broken_functions_are_refused(string $value): void
    {
        $this->expectException(InvalidValue::class);

        Content::parse(Tokenizer::tokenize($value), new Warnings);
    }
}
