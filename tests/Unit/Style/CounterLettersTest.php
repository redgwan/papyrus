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
    /** The two Bangla rows as a reader approved them on a printed sheet */
    #[Test]
    public function the_bangla_rows_are_the_ones_a_reader_approved(): void
    {
        self::assertRow('bengali-vowels', 'অ আ ই ঈ উ ঊ ঋ এ ঐ ও ঔ');
        self::assertRow('bengali-consonants', 'ক খ গ ঘ ঙ চ ছ জ ঝ ঞ ট ঠ ড ঢ ণ ত থ দ ধ ন প ফ ব ভ ম য র ল শ ষ স হ');
    }

    /**
     * Every other row in full, written without looking at CounterLetters: the W3C rows from the
     * note, Papyrus's own from the code points of Unicode.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function alphabets(): iterable
    {
        yield 'devanagari-vowels' => ['devanagari-vowels', 'अ आ इ ई उ ऊ ऋ ए ऐ ओ औ'];
        yield 'devanagari-consonants' => ['devanagari-consonants', 'क ख ग घ ङ च छ ज झ ञ ट ठ ड ढ ण त थ द ध न प फ ब भ म य र ल व श ष स ह'];
        yield 'marathi' => ['marathi', 'क ख ग घ ङ च छ ज झ ञ ट ठ ड ढ ण त थ द ध न प फ ब भ म य र ल व श ष स ह ळ'];
        yield 'gujarati-vowels' => ['gujarati-vowels', 'અ આ ઇ ઈ ઉ ઊ ઋ એ ઐ ઓ ઔ'];
        yield 'gujarati-consonants' => ['gujarati-consonants', 'ક ખ ગ ઘ ઙ ચ છ જ ઝ ઞ ટ ઠ ડ ઢ ણ ત થ દ ધ ન પ ફ બ ભ મ ય ર લ વ શ ષ સ હ ળ'];
        yield 'gurmukhi-vowels' => ['gurmukhi-vowels', 'ਅ ਆ ਇ ਈ ਉ ਊ ਏ ਐ ਓ ਔ'];
        yield 'punjabi' => ['punjabi', 'ੳ ਅ ੲ ਸ ਹ ਕ ਖ ਗ ਘ ਙ ਚ ਛ ਜ ਝ ਞ ਟ ਠ ਡ ਢ ਣ ਤ ਥ ਦ ਧ ਨ ਪ ਫ ਬ ਭ ਮ ਯ ਰ ਲ ਵ ੜ'];
        yield 'kannada-vowels' => ['kannada-vowels', 'ಅ ಆ ಇ ಈ ಉ ಊ ಋ ಎ ಏ ಐ ಒ ಓ ಔ'];
        yield 'kannada-consonants' => ['kannada-consonants', 'ಕ ಖ ಗ ಘ ಙ ಚ ಛ ಜ ಝ ಞ ಟ ಠ ಡ ಢ ಣ ತ ಥ ದ ಧ ನ ಪ ಫ ಬ ಭ ಮ ಯ ರ ಲ ವ ಶ ಷ ಸ ಹ ಳ'];
        yield 'malayalam-vowels' => ['malayalam-vowels', 'അ ആ ഇ ഈ ഉ ഊ ഋ എ ഏ ഐ ഒ ഓ ഔ'];
        yield 'malayalam-consonants' => ['malayalam-consonants', 'ക ഖ ഗ ഘ ങ ച ഛ ജ ഝ ഞ ട ഠ ഡ ഢ ണ ത ഥ ദ ധ ന പ ഫ ബ ഭ മ യ ര ല വ ശ ഷ സ ഹ ള ഴ റ'];
        yield 'oriya-vowels' => ['oriya-vowels', 'ଅ ଆ ଇ ଈ ଉ ଊ ଋ ଏ ଐ ଓ ଔ'];
        yield 'oriya-consonants' => ['oriya-consonants', 'କ ଖ ଗ ଘ ଙ ଚ ଛ ଜ ଝ ଞ ଟ ଠ ଡ ଢ ଣ ତ ଥ ଦ ଧ ନ ପ ଫ ବ ଭ ମ ଯ ୟ ର ଲ ଳ ୱ ଶ ଷ ସ ହ'];
        yield 'tamil-vowels' => ['tamil-vowels', 'அ ஆ இ ஈ உ ஊ எ ஏ ஐ ஒ ஓ ஔ'];
        yield 'tamil-consonants' => ['tamil-consonants', 'க ங ச ஞ ட ண த ந ப ம ய ர ல வ ழ ள ற ன'];
        yield 'telugu-vowels' => ['telugu-vowels', 'అ ఆ ఇ ఈ ఉ ఊ ఋ ఎ ఏ ఐ ఒ ఓ ఔ'];
        yield 'telugu-consonants' => ['telugu-consonants', 'క ఖ గ ఘ ఙ చ ఛ జ ఝ ఞ ట ఠ డ ఢ ణ త థ ద ధ న ప ఫ బ భ మ య ర ల వ శ ష స హ ళ'];
        yield 'arabic-alphabetic' => ['arabic-alphabetic', "ا ب ت ث ج ح خ د ذ ر ز س ش ص ض ط ظ ع غ ف ق ك ل م ن ه\u{200D} و ي"];
        yield 'arabic-abjad' => ['arabic-abjad', "ا ب ج د ه\u{200D} و ز ح ط ي ك ل م ن س ع ف ص ق ر ش ت ث خ ذ ض ظ غ"];
        yield 'maghrebi-abjad' => ['maghrebi-abjad', "ا ب ج د ه\u{200D} و ز ح ط ي ك ل م ن ض ع ف ص ق ر س ت ث خ ذ ظ غ ش"];
        yield 'persian-alphabetic' => ['persian-alphabetic', "ا ب پ ت ث ج چ ح خ د ذ ر ز ژ س ش ص ض ط ظ ع غ ف ق ک گ ل م ن و ه\u{200D} ی"];
        yield 'persian-abjad' => ['persian-abjad', "ا ب ج د ه\u{200D} و ز ح ط ی ک ل م ن س ع ف ص ق ر ش ت ث خ ذ ض ظ غ"];
        yield 'urdu-alphabetic' => ['urdu-alphabetic', 'ا ب پ ت ٹ ث ج چ ح خ د ڈ ذ ر ڑ ز ژ س ش ص ض ط ظ ع غ ف ق ک گ ل م ن ں و ہ ھ ء ی'];
        yield 'urdu-abjad' => ['urdu-abjad', 'ا ب ج د ہ و ز ح ط ی ک ل م ن س ع ف ص ق ر ش ت ث خ ذ ض ظ غ'];
        yield 'lower-russian' => ['lower-russian', 'а б в г д е ж з и к л м н о п р с т у ф х ц ч ш щ э ю я'];
        yield 'lower-russian-full' => ['lower-russian-full', 'а б в г д е ё ж з и й к л м н о п р с т у ф х ц ч ш щ ъ ы ь э ю я'];
        yield 'lower-ukrainian' => ['lower-ukrainian', 'а б в г д е є ж з и і к л м н о п р с т у ф х ц ч ш ю я'];
        yield 'lower-ukrainian-full' => ['lower-ukrainian-full', 'а б в г ґ д е є ж з и і ї й к л м н о п р с т у ф х ц ч ш щ ь ю я'];
        yield 'hiragana' => ['hiragana', 'あ い う え お か き く け こ さ し す せ そ た ち つ て と な に ぬ ね の は ひ ふ へ ほ ま み む め も や ゆ よ ら り る れ ろ わ ゐ ゑ を ん'];
        yield 'hiragana-iroha' => ['hiragana-iroha', 'い ろ は に ほ へ と ち り ぬ る を わ か よ た れ そ つ ね な ら む う ゐ の お く や ま け ふ こ え て あ さ き ゆ め み し ゑ ひ も せ す'];
        yield 'katakana' => ['katakana', 'ア イ ウ エ オ カ キ ク ケ コ サ シ ス セ ソ タ チ ツ テ ト ナ ニ ヌ ネ ノ ハ ヒ フ ヘ ホ マ ミ ム メ モ ヤ ユ ヨ ラ リ ル レ ロ ワ ヰ ヱ ヲ ン'];
        yield 'katakana-iroha' => ['katakana-iroha', 'イ ロ ハ ニ ホ ヘ ト チ リ ヌ ル ヲ ワ カ ヨ タ レ ソ ツ ネ ナ ラ ム ウ ヰ ノ オ ク ヤ マ ケ フ コ エ テ ア サ キ ユ メ ミ シ ヱ ヒ モ セ ス'];
        yield 'hangul' => ['hangul', '가 나 다 라 마 바 사 아 자 차 카 타 파 하'];
        yield 'hangul-consonant' => ['hangul-consonant', 'ㄱ ㄴ ㄷ ㄹ ㅁ ㅂ ㅅ ㅇ ㅈ ㅊ ㅋ ㅌ ㅍ ㅎ'];
        yield 'upper-russian' => ['upper-russian', 'А Б В Г Д Е Ж З И К Л М Н О П Р С Т У Ф Х Ц Ч Ш Щ Э Ю Я'];
        yield 'upper-russian-full' => ['upper-russian-full', 'А Б В Г Д Е Ё Ж З И Й К Л М Н О П Р С Т У Ф Х Ц Ч Ш Щ Ъ Ы Ь Э Ю Я'];
        yield 'upper-ukrainian' => ['upper-ukrainian', 'А Б В Г Д Е Є Ж З И І К Л М Н О П Р С Т У Ф Х Ц Ч Ш Ю Я'];
        yield 'upper-ukrainian-full' => ['upper-ukrainian-full', 'А Б В Г Ґ Д Е Є Ж З И І Ї Й К Л М Н О П Р С Т У Ф Х Ц Ч Ш Щ Ь Ю Я'];
        yield 'upper-greek' => ['upper-greek', 'Α Β Γ Δ Ε Ζ Η Θ Ι Κ Λ Μ Ν Ξ Ο Π Ρ Σ Τ Υ Φ Χ Ψ Ω'];
    }

    #[Test]
    #[DataProvider('alphabets')]
    public function the_row_is_exact(string $style, string $row): void
    {
        self::assertRow($style, $row);
    }

    private static function assertRow(string $style, string $row): void
    {
        $letters = explode(' ', $row);
        $count = count($letters);
        self::assertSame($letters, array_map(static fn (int $n): string => CounterFormat::format($n, $style), range(1, $count)));
        self::assertSame($letters[0].$letters[0], CounterFormat::format($count + 1, $style));
        self::assertSame($letters[$count - 1].$letters[$count - 1], CounterFormat::format($count * $count + $count, $style));
        self::assertSame('0', CounterFormat::format(0, $style));
        self::assertSame('-3', CounterFormat::format(-3, $style));
    }

    /** @return iterable<string, array{string, string, string, list<string>, bool}> style, digits, zero, places, whether "one" is written before a place */
    public static function sinoNumbers(): iterable
    {
        yield 'japanese-informal' => ['japanese-informal', '一二三四五六七八九', '〇', ['十', '百', '千'], false];
        yield 'japanese-formal' => ['japanese-formal', '壱弐参四伍六七八九', '零', ['拾', '百', '阡'], true];
        yield 'korean-hangul-formal' => ['korean-hangul-formal', '일이삼사오육칠팔구', '영', ['십', '백', '천'], true];
        yield 'korean-hanja-informal' => ['korean-hanja-informal', '一二三四五六七八九', '零', ['十', '百', '千'], false];
        yield 'korean-hanja-formal' => ['korean-hanja-formal', '壹貳參四五六七八九', '零', ['拾', '百', '仟'], true];
    }

    /** @param list<string> $places */
    #[Test]
    #[DataProvider('sinoNumbers')]
    public function every_digit_at_every_place(string $style, string $digits, string $zero, array $places, bool $one): void
    {
        self::assertSame($zero, CounterFormat::format(0, $style));
        foreach (mb_str_split($digits) as $i => $digit) {
            self::assertSame($digit, CounterFormat::format($i + 1, $style));
            foreach ($places as $p => $place) {
                $expected = ($i === 0 && ! $one ? '' : $digit).$place;
                self::assertSame($expected, CounterFormat::format(($i + 1) * 10 ** ($p + 1), $style));
            }
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function signRows(): iterable
    {
        yield 'cjk-decimal' => ['cjk-decimal', '一 二 三 四 五 六 七 八 九 一〇'];
        yield 'cjk-earthly-branch' => ['cjk-earthly-branch', '子 丑 寅 卯 辰 巳 午 未 申 酉 戌 亥 一三'];
        yield 'cjk-heavenly-stem' => ['cjk-heavenly-stem', '甲 乙 丙 丁 戊 己 庚 辛 壬 癸 一一'];
    }

    #[Test]
    #[DataProvider('signRows')]
    public function writes_the_signs_in_order(string $style, string $row): void
    {
        $expected = explode(' ', $row);

        self::assertSame($expected, array_map(static fn (int $n): string => CounterFormat::format($n, $style), range(1, count($expected))));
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
        $tested = ['bengali-vowels', 'bengali-consonants', ...array_column(iterator_to_array(self::alphabets()), 0),
            ...array_column(iterator_to_array(self::signs(), false), 1)];

        self::assertEqualsCanonicalizing(CounterLetters::names(), array_values(array_unique($tested)));
        foreach (CounterLetters::names() as $name) {
            self::assertTrue(CounterLetters::has($name), $name);
        }
        self::assertFalse(CounterLetters::has('klingon'));
    }

    #[Test]
    public function rows_that_nearly_repeat_another_are_left_out(): void
    {
        foreach (['bangla', 'hindi', 'gujarati-alpha', 'gurmukhi-consonants', 'kannada-alpha', 'malayalam-alpha', 'odia', 'telugu-alpha'] as $name) {
            self::assertFalse(CounterLetters::has($name), $name);
        }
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
