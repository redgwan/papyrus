<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Pdf;

use Papyrus\Pdf\ImageMatrix;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ImageMatrixTest extends TestCase
{
    /**
     * Where the stored top left and top right corners must land, as EXIF defines the values: the
     * side that the first row is on and the side that the first column is on.
     *
     * @return iterable<int, array{int, string, string}>
     */
    public static function corners(): iterable
    {
        yield 1 => [1, 'top left', 'top right'];
        yield 2 => [2, 'top right', 'top left'];
        yield 3 => [3, 'bottom right', 'bottom left'];
        yield 4 => [4, 'bottom left', 'bottom right'];
        yield 5 => [5, 'top left', 'bottom left'];
        yield 6 => [6, 'top right', 'bottom right'];
        yield 7 => [7, 'bottom right', 'top right'];
        yield 8 => [8, 'bottom left', 'top left'];
    }

    #[Test]
    #[DataProvider('corners')]
    public function theStoredCornersLandWhereExifSays(int $orientation, string $topLeft, string $topRight): void
    {
        [$a, $b, $c, $d, $e, $f] = ImageMatrix::of($orientation, 10.0, 20.0, 30.0, 40.0);
        $name = static fn (float $u, float $v): string => ($b * $u + $d * $v + $f > 40.0 ? 'top ' : 'bottom ')
            .($a * $u + $c * $v + $e > 25.0 ? 'right' : 'left');
        // The first row of the data is at v = 1.
        $this->assertSame($topLeft, $name(0, 1));
        $this->assertSame($topRight, $name(1, 1));
        // The picture fills the rectangle: its four corners are those of the rectangle.
        $xs = $ys = [];
        foreach ([[0, 0], [1, 0], [0, 1], [1, 1]] as [$u, $v]) {
            $xs[] = $a * $u + $c * $v + $e;
            $ys[] = $b * $u + $d * $v + $f;
        }
        $this->assertSame([10.0, 40.0, 20.0, 60.0], [min($xs), max($xs), min($ys), max($ys)]);
    }
}
