<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Style;

use Papyrus\Style\CounterFormat;
use Papyrus\Style\CounterLetters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CounterLettersTest extends TestCase
{
    /** @return iterable<string, array{string, int, string, string}> style, number of letters, first, last */
    public static function alphabets(): iterable
    {
        yield 'bengali-vowels' => ['bengali-vowels', 11, 'অ', 'ঔ'];
        yield 'bengali-consonants' => ['bengali-consonants', 32, 'ক', 'হ'];
        yield 'bangla' => ['bangla', 36, 'ক', 'হ'];
        yield 'devanagari-vowels' => ['devanagari-vowels', 11, 'अ', 'औ'];
        yield 'devanagari-consonants' => ['devanagari-consonants', 33, 'क', 'ह'];
        yield 'hindi' => ['hindi', 33, 'क', 'ह'];
        yield 'marathi' => ['marathi', 34, 'क', 'ळ'];
        yield 'gujarati-vowels' => ['gujarati-vowels', 11, 'અ', 'ઔ'];
        yield 'gujarati-consonants' => ['gujarati-consonants', 34, 'ક', 'ળ'];
        yield 'gujarati-alpha' => ['gujarati-alpha', 34, 'ક', 'ળ'];
        yield 'gurmukhi-vowels' => ['gurmukhi-vowels', 10, 'ਅ', 'ਔ'];
        yield 'gurmukhi-consonants' => ['gurmukhi-consonants', 32, 'ਸ', 'ੜ'];
        yield 'punjabi' => ['punjabi', 35, 'ੳ', 'ੜ'];
        yield 'kannada-vowels' => ['kannada-vowels', 13, 'ಅ', 'ಔ'];
        yield 'kannada-consonants' => ['kannada-consonants', 34, 'ಕ', 'ಳ'];
        yield 'kannada-alpha' => ['kannada-alpha', 18, 'ಅ', 'ಙ'];
        yield 'malayalam-vowels' => ['malayalam-vowels', 13, 'അ', 'ഔ'];
        yield 'malayalam-consonants' => ['malayalam-consonants', 36, 'ക', 'റ'];
        yield 'malayalam-alpha' => ['malayalam-alpha', 42, 'ക', 'റ'];
        yield 'oriya-vowels' => ['oriya-vowels', 11, 'ଅ', 'ଔ'];
        yield 'oriya-consonants' => ['oriya-consonants', 35, 'କ', 'ହ'];
        yield 'odia' => ['odia', 37, 'କ', 'ହ'];
        yield 'tamil-vowels' => ['tamil-vowels', 12, 'அ', 'ஔ'];
        yield 'tamil-consonants' => ['tamil-consonants', 18, 'க', 'ன'];
        yield 'telugu-vowels' => ['telugu-vowels', 13, 'అ', 'ఔ'];
        yield 'telugu-consonants' => ['telugu-consonants', 34, 'క', 'ళ'];
        yield 'telugu-alpha' => ['telugu-alpha', 37, 'క', 'హ'];
        yield 'arabic-alphabetic' => ['arabic-alphabetic', 28, 'ا', 'ي'];
        yield 'arabic-abjad' => ['arabic-abjad', 28, 'ا', 'غ'];
        yield 'maghrebi-abjad' => ['maghrebi-abjad', 28, 'ا', 'ش'];
        yield 'persian-alphabetic' => ['persian-alphabetic', 32, 'ا', 'ی'];
        yield 'persian-abjad' => ['persian-abjad', 28, 'ا', 'غ'];
        yield 'urdu-alphabetic' => ['urdu-alphabetic', 38, 'ا', 'ی'];
        yield 'urdu-abjad' => ['urdu-abjad', 28, 'ا', 'غ'];
        yield 'lower-russian' => ['lower-russian', 28, 'а', 'я'];
        yield 'lower-russian-full' => ['lower-russian-full', 33, 'а', 'я'];
        yield 'lower-ukrainian' => ['lower-ukrainian', 28, 'а', 'я'];
        yield 'lower-ukrainian-full' => ['lower-ukrainian-full', 33, 'а', 'я'];
        yield 'hiragana' => ['hiragana', 48, 'あ', 'ん'];
        yield 'hiragana-iroha' => ['hiragana-iroha', 47, 'い', 'す'];
        yield 'katakana' => ['katakana', 48, 'ア', 'ン'];
        yield 'katakana-iroha' => ['katakana-iroha', 47, 'イ', 'ス'];
        yield 'hangul' => ['hangul', 14, '가', '하'];
        yield 'hangul-consonant' => ['hangul-consonant', 14, 'ㄱ', 'ㅎ'];
        yield 'upper-russian' => ['upper-russian', 28, 'А', 'Я'];
        yield 'upper-russian-full' => ['upper-russian-full', 33, 'А', 'Я'];
        yield 'upper-ukrainian' => ['upper-ukrainian', 28, 'А', 'Я'];
        yield 'upper-ukrainian-full' => ['upper-ukrainian-full', 33, 'А', 'Я'];
        yield 'upper-greek' => ['upper-greek', 24, 'Α', 'Ω'];
    }

    #[Test]
    #[DataProvider('alphabets')]
    public function letters_are_followed_by_pairs(string $style, int $count, string $first, string $last): void
    {
        self::assertSame($first, CounterFormat::format(1, $style));
        self::assertSame($last, CounterFormat::format($count, $style));
        self::assertSame($first.$first, CounterFormat::format($count + 1, $style));
        self::assertSame($last.$last, CounterFormat::format($count * $count + $count, $style));
        self::assertSame('0', CounterFormat::format(0, $style));
        self::assertSame('-3', CounterFormat::format(-3, $style));
    }

    /** @return iterable<array{int, string, string}> */
    public static function signs(): iterable
    {
        yield [0, 'cjk-decimal', '〇'];
        yield [1, 'cjk-decimal', '一'];
        yield [2026, 'cjk-decimal', '二〇二六'];
        yield [-4, 'cjk-decimal', '-4'];
        yield [1, 'cjk-earthly-branch', '子'];
        yield [12, 'cjk-earthly-branch', '亥'];
        yield [13, 'cjk-earthly-branch', '一三'];
        yield [0, 'cjk-earthly-branch', '〇'];
        yield [1, 'cjk-heavenly-stem', '甲'];
        yield [10, 'cjk-heavenly-stem', '癸'];
        yield [11, 'cjk-heavenly-stem', '一一'];
        yield [0, 'cjk-heavenly-stem', '〇'];
        yield [0, 'japanese-informal', '〇'];
        yield [1, 'japanese-informal', '一'];
        yield [9999, 'japanese-informal', '九千九百九十九'];
        yield [10000, 'japanese-informal', '一〇〇〇〇'];
        yield [-1203, 'japanese-informal', 'マイナス千二百三'];
        yield [0, 'japanese-formal', '零'];
        yield [1, 'japanese-formal', '壱'];
        yield [9999, 'japanese-formal', '九阡九百九拾九'];
        yield [10000, 'japanese-formal', '一〇〇〇〇'];
        yield [-1203, 'japanese-formal', 'マイナス壱阡弐百参'];
        yield [0, 'korean-hangul-formal', '영'];
        yield [1, 'korean-hangul-formal', '일'];
        yield [9999, 'korean-hangul-formal', '구천구백구십구'];
        yield [10000, 'korean-hangul-formal', '一〇〇〇〇'];
        yield [-1203, 'korean-hangul-formal', '마이너스 일천이백삼'];
        yield [0, 'korean-hanja-informal', '零'];
        yield [1, 'korean-hanja-informal', '一'];
        yield [9999, 'korean-hanja-informal', '九千九百九十九'];
        yield [10000, 'korean-hanja-informal', '一〇〇〇〇'];
        yield [-1203, 'korean-hanja-informal', '마이너스 千二百三'];
        yield [0, 'korean-hanja-formal', '零'];
        yield [1, 'korean-hanja-formal', '壹'];
        yield [9999, 'korean-hanja-formal', '九仟九百九拾九'];
        yield [10000, 'korean-hanja-formal', '一〇〇〇〇'];
        yield [-1203, 'korean-hanja-formal', '마이너스 壹仟貳百參'];
    }

    #[Test]
    #[DataProvider('signs')]
    public function writes_the_signs(int $value, string $style, string $expected): void
    {
        self::assertSame($expected, CounterFormat::format($value, $style));
    }

    #[Test]
    public function every_style_is_tested_and_a_list_style_type(): void
    {
        $tested = [...array_column(iterator_to_array(self::alphabets()), 0), ...array_column(iterator_to_array(self::signs(), false), 1)];

        self::assertEqualsCanonicalizing(CounterLetters::names(), array_values(array_unique($tested)));
        foreach (CounterLetters::names() as $name) {
            self::assertTrue(CounterLetters::has($name), $name);
        }
        self::assertFalse(CounterLetters::has('klingon'));
    }

    #[Test]
    public function symbols_are_distinct_and_in_normal_form(): void
    {
        foreach (CounterLetters::names() as $name) {
            $letters = CounterLetters::alphabet($name) ?? [];
            self::assertSame(array_unique($letters), $letters, $name);
            if (class_exists(\Normalizer::class)) {
                foreach ($letters as $letter) {
                    self::assertTrue(\Normalizer::isNormalized($letter), "$name $letter");
                }
            }
        }
    }
}
