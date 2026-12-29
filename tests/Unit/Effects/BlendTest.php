<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Effects;

use PHPUnit\Framework\Attributes\Test;

final class BlendTest extends EffectsTestCase
{
    #[Test]
    public function theBoxIsAGroupPaintedWithTheBlendMode(): void
    {
        $result = self::render('div { width: 40px; height: 20px; background: red; mix-blend-mode: color-dodge }');

        self::assertSame([], $result->warnings());
        self::assertStringContainsString('/BM /ColorDodge', $result->bytes());
        self::assertStringContainsString('/S /Transparency /I true', $result->bytes());
        self::assertStringContainsString('/Grp1 Do', self::streams($result));
    }

    #[Test]
    public function unknownModesAndInlineElementsWarn(): void
    {
        self::assertNotSame([], self::render('div { mix-blend-mode: plus-lighter }')->warnings());
        self::assertNotSame([], self::render('span { mix-blend-mode: multiply }', '<span>a</span>')->warnings());
    }
}
