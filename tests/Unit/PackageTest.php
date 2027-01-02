<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class PackageTest extends TestCase
{
    public function testBundledFontFilesAndLicenseExist(): void
    {
        $fontsDir = dirname(__DIR__, 2) . '/resources/fonts';

        $expected = [];
        foreach (['NotoSans', 'NotoSerif'] as $family) {
            foreach (['Regular', 'Bold', 'Italic', 'BoldItalic'] as $style) {
                $expected[] = $family . '-' . $style . '.ttf';
            }
        }
        $expected[] = 'OFL.txt';

        self::assertCount(9, $expected);
        foreach ($expected as $file) {
            self::assertFileExists($fontsDir . '/' . $file);
        }
    }
}
