<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Style\ComputedStyle;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BoxTest extends TestCase
{
    /** A large table holds tens of thousands of boxes: three more properties once cost 22 MB. */
    #[Test]
    public function a_box_stays_small(): void
    {
        $style = new ComputedStyle;
        $boxes = array_fill(0, 1000, null);
        $before = memory_get_usage();
        for ($i = 0; $i < 1000; $i++) {
            $boxes[$i] = new Box(BoxKind::Block, $style);
        }

        self::assertLessThan(360, (memory_get_usage() - $before) / 1000);
    }
}
