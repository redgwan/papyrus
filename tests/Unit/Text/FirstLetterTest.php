<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Text;

use Papyrus\Text\FirstLetter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FirstLetterTest extends TestCase
{
    /** @return iterable<string, array{string, string|null}> text and its first letter */
    public static function texts(): iterable
    {
        yield 'a letter' => ['Hello', 'H'];
        yield 'a digit' => ['42 days', '4'];
        yield 'a sign' => ['$100', '$'];
        yield 'after white space' => [" \n\t Hello", 'H'];
        yield 'quotation marks' => ['“Hello” she said', '“H'];
        yield 'brackets and marks on both sides' => ['(«[A]») x', '(«[A]»)'];
        yield 'a dash before' => ['—Hello', '—H'];
        yield 'a dash after is left' => ['A—B', 'A'];
        yield 'an opening bracket after is left' => ['A(bc)', 'A'];
        yield 'spaced French marks' => ['« Oui »', '« O'];
        yield 'with no-break spaces' => ["«\u{A0}Oui", "«\u{A0}O"];
        yield 'a space without punctuation after' => ["A\u{202F}B", 'A'];
        yield 'a narrow space and punctuation after' => ["A\u{202F}! x", "A\u{202F}!"];
        yield 'an ideographic space' => ["「\u{3000}字", null];
        yield 'a no-break space before, which stays with it' => ["\u{A0}Hello", "\u{A0}H"];
        yield 'an em space before' => ["\u{2003}Hello", "\u{2003}H"];
        yield 'an ideographic space before' => ["\u{3000}Hello", "\u{3000}H"];
        yield 'punctuation alone' => ['... ', null];
        yield 'white space alone' => ['   ', null];
        yield 'nothing' => ['', null];
        yield 'an emoji of several code points' => ['👨‍👩‍👧 family', '👨‍👩‍👧'];
        yield 'a flag' => ['🇧🇩 flag', '🇧🇩'];
        yield 'combining marks' => ["a\u{301}\u{323}b", "a\u{301}\u{323}"];
        yield 'Bangla vowel sign' => ['ছোট', 'ছো'];
        yield 'Bangla short u' => ['কুকুর', 'কু'];
        yield 'Bangla conjunct with a vowel sign before' => ['স্টিমার', 'স্টি'];
        yield 'Hindi conjunct' => ['स्त्री और', 'स्त्री'];
        yield 'Tamil' => ['நீ வா', 'நீ'];
        yield 'Telugu' => ['స్త్రీ', 'స్త్రీ'];
        yield 'Punjabi' => ['ਸ੍ਰੀ', 'ਸ੍ਰੀ'];
        yield 'Khmer' => ['ក្មេង', 'ក្មេ'];
        yield 'Sinhala with a joiner' => ["ක\u{DCA}\u{200D}රම", "ක\u{DCA}\u{200D}ර"];
        yield 'Arabic with vowel marks' => ['مَرْحَبًا', 'مَ'];
        yield 'lam and alef' => ['لا بأس', 'لا'];
        yield 'lam with a mark and alef' => ["لَأن", 'لَأ'];
        yield 'a soft hyphen before' => ["\u{AD}Hello", "\u{AD}H"];
        yield 'too much punctuation' => [str_repeat('!', 100).'A', null];
        yield 'as much punctuation as may be' => [str_repeat('!', 63).'A', str_repeat('!', 63).'A'];
        yield 'one mark more' => [str_repeat('!', 64).'A', null];
        yield 'very long' => [str_repeat('!', 100_000).'A', null];
    }

    #[Test]
    #[DataProvider('texts')]
    public function it_takes_a_whole_typographic_letter_with_its_punctuation(string $text, ?string $letter): void
    {
        $found = FirstLetter::find($text, false);

        self::assertSame($letter, $found === null || $found[1] < 0 ? null : substr($text, $found[0], $found[1] - $found[0]));
    }

    #[Test]
    public function dutch_takes_ij_as_one(): void
    {
        self::assertSame([0, 2, false], FirstLetter::find('IJsland', false, 'nl'));
        self::assertSame([0, 1, false], FirstLetter::find('IJsland', false, 'en'));
    }

    #[Test]
    public function a_kept_line_break_before_the_letter_leaves_none(): void
    {
        self::assertNull(FirstLetter::find("\nHello", true));
        self::assertSame([3, 4, false], FirstLetter::find('   Hello', true));
    }

    #[Test]
    public function it_says_when_more_text_could_belong_to_it(): void
    {
        self::assertSame([0, -1, true], FirstLetter::find('“', false));
        self::assertSame([0, 4, true], FirstLetter::find('“H', false));
    }
}
