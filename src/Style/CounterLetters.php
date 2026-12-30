<?php

declare(strict_types=1);

namespace Papyrus\Style;

/**
 * The counter styles that count in the letters and signs of a script. Sources and the choice of
 * letters are listed in docs/css-support.md. Symbols of styles named by the W3C are copied from
 * "Ready-made Counter Styles" (W3C Software and Document License, see THIRD_PARTY_NOTICES.md).
 */
final class CounterLetters
{
    /**
     * Counted like CSS "alphabetic": after the last letter come pairs. The symbols are divided by
     * spaces, as one letter may be several code points (ড়, a joining heh).
     */
    private const array ALPHABETIC = [
        // Bangla
        'bengali-vowels' => 'অ আ ই ঈ উ ঊ ঋ এ ঐ ও ঔ',
        'bengali-consonants' => 'ক খ গ ঘ ঙ চ ছ জ ঝ ঞ ট ঠ ড ঢ ণ ত থ দ ধ ন প ফ ব ভ ম য র ল শ ষ স হ',
        'bangla' => 'ক খ গ ঘ ঙ চ ছ জ ঝ ঞ ট ঠ ড ড় ঢ ঢ় ণ ত ৎ থ দ ধ ন প ফ ব ভ ম য য় র ল শ ষ স হ',
        // Devanagari: Hindi, Marathi, Nepali
        'devanagari-vowels' => 'अ आ इ ई उ ऊ ऋ ए ऐ ओ औ',
        'devanagari-consonants' => 'क ख ग घ ङ च छ ज झ ञ ट ठ ड ढ ण त थ द ध न प फ ब भ म य र ल व श ष स ह',
        'hindi' => 'क ख ग घ ङ च छ ज झ ञ ट ठ ड ढ ण त थ द ध न प फ ब भ म य र ल व श ष स ह',
        'marathi' => 'क ख ग घ ङ च छ ज झ ञ ट ठ ड ढ ण त थ द ध न प फ ब भ म य र ल व श ष स ह ळ',
        // Gujarati
        'gujarati-vowels' => 'અ આ ઇ ઈ ઉ ઊ ઋ એ ઐ ઓ ઔ',
        'gujarati-consonants' => 'ક ખ ગ ઘ ઙ ચ છ જ ઝ ઞ ટ ઠ ડ ઢ ણ ત થ દ ધ ન પ ફ બ ભ મ ય ર લ વ શ ષ સ હ ળ',
        'gujarati-alpha' => 'ક ખ ગ ઘ ઙ ચ છ જ ઝ ઞ ટ ઠ ડ ઢ ણ ત થ દ ધ ન પ ફ બ ભ મ ય ર લ વ શ ષ સ હ ળ',
        // Gurmukhi
        'gurmukhi-vowels' => 'ਅ ਆ ਇ ਈ ਉ ਊ ਏ ਐ ਓ ਔ',
        'gurmukhi-consonants' => 'ਸ ਹ ਕ ਖ ਗ ਘ ਙ ਚ ਛ ਜ ਝ ਞ ਟ ਠ ਡ ਢ ਣ ਤ ਥ ਦ ਧ ਨ ਪ ਫ ਬ ਭ ਮ ਯ ਰ ਲ ਵ ੜ',
        'punjabi' => 'ੳ ਅ ੲ ਸ ਹ ਕ ਖ ਗ ਘ ਙ ਚ ਛ ਜ ਝ ਞ ਟ ਠ ਡ ਢ ਣ ਤ ਥ ਦ ਧ ਨ ਪ ਫ ਬ ਭ ਮ ਯ ਰ ਲ ਵ ੜ',
        // Kannada
        'kannada-vowels' => 'ಅ ಆ ಇ ಈ ಉ ಊ ಋ ಎ ಏ ಐ ಒ ಓ ಔ',
        'kannada-consonants' => 'ಕ ಖ ಗ ಘ ಙ ಚ ಛ ಜ ಝ ಞ ಟ ಠ ಡ ಢ ಣ ತ ಥ ದ ಧ ನ ಪ ಫ ಬ ಭ ಮ ಯ ರ ಲ ವ ಶ ಷ ಸ ಹ ಳ',
        'kannada-alpha' => 'ಅ ಆ ಇ ಈ ಉ ಊ ಋ ಎ ಏ ಐ ಒ ಓ ಔ ಕ ಖ ಗ ಘ ಙ',
        // Malayalam
        'malayalam-vowels' => 'അ ആ ഇ ഈ ഉ ഊ ഋ എ ഏ ഐ ഒ ഓ ഔ',
        'malayalam-consonants' => 'ക ഖ ഗ ഘ ങ ച ഛ ജ ഝ ഞ ട ഠ ഡ ഢ ണ ത ഥ ദ ധ ന പ ഫ ബ ഭ മ യ ര ല വ ശ ഷ സ ഹ ള ഴ റ',
        'malayalam-alpha' => 'ക ൿ ഖ ഗ ഘ ങ ച ഛ ജ ഝ ഞ ട ഠ ഡ ഢ ണ ൺ ത ഥ ദ ധ ന ൻ പ ഫ ബ ഭ മ യ ര ർ ല ൽ വ ശ ഷ സ ഹ ള ൾ ഴ റ',
        // Odia
        'oriya-vowels' => 'ଅ ଆ ଇ ଈ ଉ ଊ ଋ ଏ ଐ ଓ ଔ',
        'oriya-consonants' => 'କ ଖ ଗ ଘ ଙ ଚ ଛ ଜ ଝ ଞ ଟ ଠ ଡ ଢ ଣ ତ ଥ ଦ ଧ ନ ପ ଫ ବ ଭ ମ ଯ ୟ ର ଲ ଳ ୱ ଶ ଷ ସ ହ',
        'odia' => 'କ ଖ ଗ ଘ ଙ ଚ ଛ ଜ ଝ ଞ ଟ ଠ ଡ ଡ଼ ଢ ଢ଼ ଣ ତ ଥ ଦ ଧ ନ ପ ଫ ବ ଭ ମ ଯ ୟ ର ଲ ଳ ୱ ଶ ଷ ସ ହ',
        // Tamil
        'tamil-vowels' => 'அ ஆ இ ஈ உ ஊ எ ஏ ஐ ஒ ஓ ஔ',
        'tamil-consonants' => 'க ங ச ஞ ட ண த ந ப ம ய ர ல வ ழ ள ற ன',
        // Telugu
        'telugu-vowels' => 'అ ఆ ఇ ఈ ఉ ఊ ఋ ఎ ఏ ఐ ఒ ఓ ఔ',
        'telugu-consonants' => 'క ఖ గ ఘ ఙ చ ఛ జ ఝ ఞ ట ఠ డ ఢ ణ త థ ద ధ న ప ఫ బ భ మ య ర ల వ శ ష స హ ళ',
        'telugu-alpha' => 'క ఖ గ ఘ ఙ చ ౘ ఛ జ ఝ ఞ ట ఠ డ ఢ ణ త థ ద ధ న ప ఫ బ భ మ య ర ఱ ల ళ ఴ వ శ ష స హ',
        // Arabic
        'arabic-alphabetic' => "ا ب ت ث ج ح خ د ذ ر ز س ش ص ض ط ظ ع غ ف ق ك ل م ن ه\u{200D} و ي",
        'arabic-abjad' => "ا ب ج د ه\u{200D} و ز ح ط ي ك ل م ن س ع ف ص ق ر ش ت ث خ ذ ض ظ غ",
        'maghrebi-abjad' => "ا ب ج د ه\u{200D} و ز ح ط ي ك ل م ن ض ع ف ص ق ر س ت ث خ ذ ظ غ ش",
        // Persian
        'persian-alphabetic' => "ا ب پ ت ث ج چ ح خ د ذ ر ز ژ س ش ص ض ط ظ ع غ ف ق ک گ ل م ن و ه\u{200D} ی",
        'persian-abjad' => "ا ب ج د ه\u{200D} و ز ح ط ی ک ل م ن س ع ف ص ق ر ش ت ث خ ذ ض ظ غ",
        // Urdu
        'urdu-alphabetic' => 'ا ب پ ت ٹ ث ج چ ح خ د ڈ ذ ر ڑ ز ژ س ش ص ض ط ظ ع غ ف ق ک گ ل م ن ں و ہ ھ ء ی',
        'urdu-abjad' => 'ا ب ج د ہ و ز ح ط ی ک ل م ن س ع ف ص ق ر ش ت ث خ ذ ض ظ غ',
        // Cyrillic: the upper- styles are these in capitals
        'lower-russian' => 'а б в г д е ж з и к л м н о п р с т у ф х ц ч ш щ э ю я',
        'lower-russian-full' => 'а б в г д е ё ж з и й к л м н о п р с т у ф х ц ч ш щ ъ ы ь э ю я',
        'lower-ukrainian' => 'а б в г д е є ж з и і к л м н о п р с т у ф х ц ч ш ю я',
        'lower-ukrainian-full' => 'а б в г ґ д е є ж з и і ї й к л м н о п р с т у ф х ц ч ш щ ь ю я',
        // Japanese kana and Korean hangul
        'hiragana' => 'あ い う え お か き く け こ さ し す せ そ た ち つ て と な に ぬ ね の は ひ ふ へ ほ ま み む め も や ゆ よ ら り る れ ろ わ ゐ ゑ を ん',
        'hiragana-iroha' => 'い ろ は に ほ へ と ち り ぬ る を わ か よ た れ そ つ ね な ら む う ゐ の お く や ま け ふ こ え て あ さ き ゆ め み し ゑ ひ も せ す',
        'katakana' => 'ア イ ウ エ オ カ キ ク ケ コ サ シ ス セ ソ タ チ ツ テ ト ナ ニ ヌ ネ ノ ハ ヒ フ ヘ ホ マ ミ ム メ モ ヤ ユ ヨ ラ リ ル レ ロ ワ ヰ ヱ ヲ ン',
        'katakana-iroha' => 'イ ロ ハ ニ ホ ヘ ト チ リ ヌ ル ヲ ワ カ ヨ タ レ ソ ツ ネ ナ ラ ム ウ ヰ ノ オ ク ヤ マ ケ フ コ エ テ ア サ キ ユ メ ミ シ ヱ ヒ モ セ ス',
        'hangul' => '가 나 다 라 마 바 사 아 자 차 카 타 파 하',
        'hangul-consonant' => 'ㄱ ㄴ ㄷ ㄹ ㅁ ㅂ ㅅ ㅇ ㅈ ㅊ ㅋ ㅌ ㅍ ㅎ',
    ];

    /** The CSS "fixed" styles: after the last sign the value is written in cjk-decimal */
    private const array FIXED = [
        'cjk-earthly-branch' => '子 丑 寅 卯 辰 巳 午 未 申 酉 戌 亥',
        'cjk-heavenly-stem' => '甲 乙 丙 丁 戊 己 庚 辛 壬 癸',
    ];

    /** The longhand Japanese and Korean styles of CSS Counter Styles 3, from -9999 to 9999 */
    private const array ADDITIVE = [
        'japanese-informal' => [
            9000 => '九千', 8000 => '八千', 7000 => '七千', 6000 => '六千', 5000 => '五千', 4000 => '四千', 3000 => '三千', 2000 => '二千', 1000 => '千', 900 => '九百', 800 => '八百', 700 => '七百', 600 => '六百', 500 => '五百', 400 => '四百', 300 => '三百', 200 => '二百', 100 => '百', 90 => '九十', 80 => '八十', 70 => '七十', 60 => '六十', 50 => '五十', 40 => '四十', 30 => '三十', 20 => '二十', 10 => '十', 9 => '九', 8 => '八', 7 => '七', 6 => '六', 5 => '五', 4 => '四', 3 => '三', 2 => '二', 1 => '一', 0 => '〇',
        ],
        'japanese-formal' => [
            9000 => '九阡', 8000 => '八阡', 7000 => '七阡', 6000 => '六阡', 5000 => '伍阡', 4000 => '四阡', 3000 => '参阡', 2000 => '弐阡', 1000 => '壱阡', 900 => '九百', 800 => '八百', 700 => '七百', 600 => '六百', 500 => '伍百', 400 => '四百', 300 => '参百', 200 => '弐百', 100 => '壱百', 90 => '九拾', 80 => '八拾', 70 => '七拾', 60 => '六拾', 50 => '伍拾', 40 => '四拾', 30 => '参拾', 20 => '弐拾', 10 => '壱拾', 9 => '九', 8 => '八', 7 => '七', 6 => '六', 5 => '伍', 4 => '四', 3 => '参', 2 => '弐', 1 => '壱', 0 => '零',
        ],
        'korean-hangul-formal' => [
            9000 => '구천', 8000 => '팔천', 7000 => '칠천', 6000 => '육천', 5000 => '오천', 4000 => '사천', 3000 => '삼천', 2000 => '이천', 1000 => '일천', 900 => '구백', 800 => '팔백', 700 => '칠백', 600 => '육백', 500 => '오백', 400 => '사백', 300 => '삼백', 200 => '이백', 100 => '일백', 90 => '구십', 80 => '팔십', 70 => '칠십', 60 => '육십', 50 => '오십', 40 => '사십', 30 => '삼십', 20 => '이십', 10 => '일십', 9 => '구', 8 => '팔', 7 => '칠', 6 => '육', 5 => '오', 4 => '사', 3 => '삼', 2 => '이', 1 => '일', 0 => '영',
        ],
        'korean-hanja-informal' => [
            9000 => '九千', 8000 => '八千', 7000 => '七千', 6000 => '六千', 5000 => '五千', 4000 => '四千', 3000 => '三千', 2000 => '二千', 1000 => '千', 900 => '九百', 800 => '八百', 700 => '七百', 600 => '六百', 500 => '五百', 400 => '四百', 300 => '三百', 200 => '二百', 100 => '百', 90 => '九十', 80 => '八十', 70 => '七十', 60 => '六十', 50 => '五十', 40 => '四十', 30 => '三十', 20 => '二十', 10 => '十', 9 => '九', 8 => '八', 7 => '七', 6 => '六', 5 => '五', 4 => '四', 3 => '三', 2 => '二', 1 => '一', 0 => '零',
        ],
        'korean-hanja-formal' => [
            9000 => '九仟', 8000 => '八仟', 7000 => '七仟', 6000 => '六仟', 5000 => '五仟', 4000 => '四仟', 3000 => '參仟', 2000 => '貳仟', 1000 => '壹仟', 900 => '九百', 800 => '八百', 700 => '七百', 600 => '六百', 500 => '五百', 400 => '四百', 300 => '參百', 200 => '貳百', 100 => '壹百', 90 => '九拾', 80 => '八拾', 70 => '七拾', 60 => '六拾', 50 => '五拾', 40 => '四拾', 30 => '參拾', 20 => '貳拾', 10 => '壹拾', 9 => '九', 8 => '八', 7 => '七', 6 => '六', 5 => '五', 4 => '四', 3 => '參', 2 => '貳', 1 => '壹', 0 => '零',
        ],
    ];

    private const array CAPITALS = [
        'upper-russian' => 'lower-russian', 'upper-russian-full' => 'lower-russian-full',
        'upper-ukrainian' => 'lower-ukrainian', 'upper-ukrainian-full' => 'lower-ukrainian-full',
    ];

    private const string UPPER_GREEK = 'Α Β Γ Δ Ε Ζ Η Θ Ι Κ Λ Μ Ν Ξ Ο Π Ρ Σ Τ Υ Φ Χ Ψ Ω';

    private const array CJK_DIGITS = ['〇', '一', '二', '三', '四', '五', '六', '七', '八', '九'];

    public static function has(string $style): bool
    {
        return isset(self::ALPHABETIC[$style]) || isset(self::CAPITALS[$style]) || isset(self::ADDITIVE[$style])
            || isset(self::FIXED[$style]) || $style === 'upper-greek' || $style === 'cjk-decimal';
    }

    /** @return list<string> */
    public static function names(): array
    {
        return [
            ...array_keys(self::ALPHABETIC), ...array_keys(self::CAPITALS), 'upper-greek',
            'cjk-decimal', ...array_keys(self::FIXED), ...array_keys(self::ADDITIVE),
        ];
    }

    /** @return non-empty-list<string>|null the letters of a style that counts like CSS "alphabetic" */
    public static function alphabet(string $style): ?array
    {
        if (isset(self::CAPITALS[$style])) {
            return explode(' ', mb_strtoupper(self::ALPHABETIC[self::CAPITALS[$style]], 'UTF-8'));
        }
        $letters = $style === 'upper-greek' ? self::UPPER_GREEK : self::ALPHABETIC[$style] ?? null;

        return $letters === null ? null : explode(' ', $letters);
    }

    /** A value in a style that is not alphabetic; null for other styles. */
    public static function format(int $value, string $style): ?string
    {
        if (isset(self::FIXED[$style])) {
            $signs = explode(' ', self::FIXED[$style]);

            return $signs[$value - 1] ?? self::cjkDecimal($value);
        }
        if (isset(self::ADDITIVE[$style])) {
            return self::additive($value, $style);
        }

        return $style === 'cjk-decimal' ? self::cjkDecimal($value) : null;
    }

    private static function cjkDecimal(int $value): string
    {
        return $value < 0 ? (string) $value : strtr((string) $value, self::CJK_DIGITS);
    }

    private static function additive(int $value, string $style): string
    {
        if ($value < -9999 || $value > 9999) {
            return self::cjkDecimal($value);
        }
        $symbols = self::ADDITIVE[$style];
        if ($value === 0) {
            return $symbols[0];
        }
        $result = '';
        if ($value < 0) {
            $result = str_starts_with($style, 'japanese') ? 'マイナス' : '마이너스 ';
            $value = -$value;
        }
        foreach ($symbols as $size => $symbol) {
            if ($size > 0 && $value >= $size) {
                // Each sign of these styles fits once: the sizes are one to nine of each place.
                $result .= $symbol;
                $value -= $size;
            }
        }

        return $result;
    }
}
