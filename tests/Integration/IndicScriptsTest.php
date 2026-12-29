<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Document;
use Papyrus\Tests\EndToEnd\PdfInspector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Scripts no bundled font has, with small fonts such as a user may bring. */
final class IndicScriptsTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function sentences(): iterable
    {
        yield 'Gurmukhi' => ['Gurmukhi', 'ਸਤਿ ਸ੍ਰੀ ਅਕਾਲ। ਪੰਜਾਬੀ ੧੨੩ ਗੁਰਮੁਖੀ'];
        yield 'Gujarati' => ['Gujarati', 'શ્રી ગુજરાતી ક્ષત્રિય (જ્ઞાન) ૧,૨૫૦'];
        yield 'Oriya' => ['Oriya', 'ଓଡ଼ିଶା ରାଜ୍ୟ। ୧୨୩ ସ୍ତ୍ରୀ (ଶକ୍ତି)'];
        yield 'Tamil' => ['Tamil', 'தமிழ் மொழி: ௧௨௩ ஸ்ரீ ஶ்ரீ க்ஷ கொ கோ கௌ'];
        yield 'Telugu' => ['Telugu', 'తెలుగు రాష్ట్రం: ౧౨౩ స్త్రీ (శక్తి)'];
        yield 'Kannada' => ['Kannada', 'ಕನ್ನಡ ರಾಷ್ಟ್ರ: ೧೨೩ ಸ್ತ್ರೀ (ಶಕ್ತಿ)'];
        yield 'Malayalam' => ['Malayalam', 'മലയാളം കേരളം: ൧൨൩ എന്റെ സ്ത്രീ (ശക്തി)'];
    }

    #[Test]
    #[DataProvider('sentences')]
    public function copiedTextEqualsTheSource(string $script, string $text): void
    {
        if (!PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
        $result = (new Document("<p>$text</p><p style='letter-spacing:1px'>$text</p>"))
            ->font('sans-serif', dirname(__DIR__)."/fixtures/shaping/NotoSerif$script-Regular-sample.ttf")
            ->created(new \DateTimeImmutable('2026-01-01T00:00:00Z'))->render();
        $words = array_column(PdfInspector::pages($result->bytes())[0]['words'], 'text');

        self::assertSame([], $result->warnings());
        self::assertSame("$text $text", implode(' ', $words));
    }
}
