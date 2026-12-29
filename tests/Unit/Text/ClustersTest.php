<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Text;

use Papyrus\Text\Clusters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ClustersTest extends TestCase
{
    #[Test]
    public function it_passes_the_official_grapheme_break_test(): void
    {
        $failed = [];
        $count = 0;
        foreach (file(__DIR__.'/../../fixtures/GraphemeBreakTest.txt', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim(explode('#', $line)[0]);
            if ($line === '') {
                continue;
            }
            $expected = [];
            foreach (explode('÷', trim($line, "÷ ")) as $cluster) {
                $codes = preg_split('/[\s×]+/u', trim($cluster)) ?: [];
                $expected[] = implode('', array_map(static fn (string $hex): string => (string) mb_chr((int) hexdec($hex), 'UTF-8'), $codes));
            }
            $count++;
            if (Clusters::split(implode('', $expected)) !== $expected) {
                $failed[] = $line;
            }
        }

        self::assertGreaterThan(700, $count);
        self::assertSame([], $failed);
    }

    #[Test]
    public function it_keeps_bangla_conjuncts_and_vowel_signs_whole(): void
    {
        self::assertSame(['ক্ষ্ম'], Clusters::split('ক্ষ্ম'));
        self::assertSame(['কি', 'কো', 'র্ম'], Clusters::split('কিকোর্ম'));
    }

    /** @return iterable<string, array{list<string>}> */
    public static function syllables(): iterable
    {
        yield 'Devanagari' => [['रा', 'ष्ट्री', 'य', 'र्कि', "क्\u{200D}ष", "क्\u{200C}", 'ष']];
        yield 'Gurmukhi' => [['ਪ੍ਰੀ', 'ਤ', 'ਸਿੰ', 'ਘ']];
        yield 'Gujarati' => [['ગુ', 'જ', 'રા', 'ત', 'ક્ષ']];
        yield 'Oriya' => [['ଓ', 'ଡ଼ି', 'ଶା', 'ସ୍ତ୍ରୀ']];
        yield 'Tamil' => [['த', 'மி', 'ழ்', 'நா', 'ட்', 'டு', 'க்ஷ', 'ஸ்ரீ', 'கொ', 'ஸ்', 'ர']];
        yield 'Telugu' => [['తె', 'లు', 'గు', 'రా', 'ష్ట్రం']];
        yield 'Kannada' => [['ಕ', 'ನ್ನ', 'ಡ', 'ರಾ', 'ಷ್ಟ್ರ', 'ಕೋ']];
        yield 'Malayalam' => [['മ', 'ല', 'യാ', 'ളം', 'ക്ഷ', 'ന്റെ']];
    }

    /** @param list<string> $expected */
    #[Test]
    #[DataProvider('syllables')]
    public function it_keeps_syllables_whole(array $expected): void
    {
        self::assertSame($expected, Clusters::split(implode('', $expected)));
    }

    #[Test]
    public function it_splits_plain_latin_text_by_character(): void
    {
        self::assertSame(['a', 'é', ' ', 'ż'], Clusters::split('aé ż'));
        self::assertSame(["\r\n", "e\u{301}"], Clusters::split("\r\ne\u{301}"));
        self::assertSame([], Clusters::split(''));
    }
}
