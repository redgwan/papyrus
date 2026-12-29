<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Effects;

use PHPUnit\Framework\Attributes\Test;

final class OpacityTest extends EffectsTestCase
{
    private const string BOX = 'div { width: 50px; height: 20px; background: red } ';

    #[Test]
    public function theBoxAndItsContentAreOneGroup(): void
    {
        $result = self::render(self::BOX.'div { opacity: 40% }', '<div>text</div>');
        $pdf = $result->bytes();

        self::assertSame([], $result->warnings());
        self::assertSame(1, preg_match_all('/\/Subtype \/Form[^\n]*\/S \/Transparency \/I true/', $pdf));
        self::assertStringContainsString('/ca 0.4 /CA 0.4', $pdf);
        $streams = self::streams($result);
        self::assertStringContainsString("/Grp1 Do\nQ", $streams);
        // Text and background are both inside the form, at full strength.
        self::assertMatchesRegularExpression('/1 0 0 rg[^Q]*re\nf/', $streams);
        self::assertStringContainsString(' TJ', $streams);
    }

    #[Test]
    public function groupsNestAndComeAfterTheRestOfTheirSurroundings(): void
    {
        $result = self::render(
            'div div { width: 10px; height: 10px; background: blue } .o { opacity: .5 }',
            '<div class="o"><div class="o"></div></div><div><div></div></div>',
        );
        $streams = self::streams($result);

        self::assertStringContainsString('/Grp2 Do', $streams);
        self::assertSame(2, preg_match_all('/\/Subtype \/Form/', $result->bytes()));
        // The page draws the second box before the group of the first.
        $page = substr($streams, 0, (int) strpos($streams, '/Grp2 Do'));
        self::assertStringContainsString('0 0 1 rg', $page);
    }

    #[Test]
    public function linksAndTextSurvive(): void
    {
        $result = self::render('p { opacity: .3 }', '<p><a href="https://example.com/">go</a></p>');

        self::assertStringContainsString('https://example.com/', $result->bytes());
    }

    #[Test]
    public function deepNestingStopsAtTheLimit(): void
    {
        $result = self::render('div { opacity: .99 }', str_repeat('<div>', 150).'x'.str_repeat('</div>', 150));

        self::assertSame(32, preg_match_all('/\/Subtype \/Form/', $result->bytes()));
        self::assertStringContainsString('maxGroupDepth', implode(' ', $result->warnings()));
    }

    #[Test]
    public function inlineBoxesAndRowsWarn(): void
    {
        self::assertStringContainsString('inline elements', implode(' ', self::render('span { opacity: .5 }', '<span>a</span>')->warnings()));
        self::assertStringContainsString('table rows', implode(' ', self::render('tr { opacity: .5 }', '<table><tr><td>a</table>')->warnings()));
        self::assertNotSame([], self::render('table { border-collapse: collapse } td { opacity: .5 }', '<table><tr><td>a</table>')->warnings());
    }

    #[Test]
    public function fullOpacityChangesNothing(): void
    {
        self::assertSame(self::render(self::BOX)->bytes(), self::render(self::BOX.'div { opacity: 1.5 }')->bytes());
    }
}
