<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Diagnostics;

use Papyrus\Diagnostics\Warnings;
use PHPUnit\Framework\TestCase;

final class WarningsTest extends TestCase
{
    public function testDocumentTextCannotForgeOrFloodALog(): void
    {
        $warnings = new Warnings();
        $warnings->add("Unknown font family: x\r\n2026 ERROR\e[2J\u{202E}".str_repeat('A', 100_000));

        [$message] = $warnings->all();
        self::assertStringStartsWith('Unknown font family: x 2026 ERROR [2J AAA', $message);
        self::assertSame(301, mb_strlen($message));
    }

    public function testTheirNumberIsLimited(): void
    {
        $warnings = new Warnings();
        for ($i = 0; $i < 5000; $i++) {
            $warnings->add("Warning $i");
        }

        self::assertCount(1001, $warnings->all());
        self::assertStringContainsString('more warnings', $warnings->all()[1000]);
    }
}
