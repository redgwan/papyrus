<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Pdf;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class SrgbProfileTest extends TestCase
{
    public function testTheShippedProfileIsWhatTheScriptMakes(): void
    {
        $root = dirname(__DIR__, 3);
        $file = (string) tempnam(sys_get_temp_dir(), 'icc');
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg("$root/tools/generate-srgb-icc.php").' '.escapeshellarg($file), $output, $status);
        $made = (string) file_get_contents($file);
        unlink($file);

        self::assertSame(0, $status);
        self::assertSame(md5($made), md5_file("$root/resources/icc/sRGB.icc"));
        self::assertSame(strlen($made), unpack('N', $made)[1] ?? 0);
    }
}
