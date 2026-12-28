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
        self::assertSame(151, mb_strlen($message));
    }
}
