<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Paint;

use Papyrus\Paint\ObjectFit;
use Papyrus\Style\Length;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Numbers worked out by hand. The frame is at (10, 20) and 100 x 50; the picture is 40 x 10,
 * a ratio of 4 to 1. Across the frame scales it by 2.5 and down by 5.
 */
final class ObjectFitTest extends TestCase
{
    private const array FRAME = [10.0, 20.0, 100.0, 50.0];

    #[Test]
    public function fillStretchesThePictureToTheFrame(): void
    {
        $this->assertSame(self::FRAME, ObjectFit::picture('fill', self::FRAME, 40, 10, null));
    }

    #[Test]
    public function fillStillMovesByAnAbsoluteOffset(): void
    {
        // The free space is zero, but 10px is a fixed offset from the frame's edge, as in browsers.
        $this->assertSame([20.0, 20.0, 100.0, 50.0], ObjectFit::picture('fill', self::FRAME, 40, 10, [new Length(10, 0), new Length(0, 0)]));
    }

    #[Test]
    public function containScalesByTheSmallerFactor(): void
    {
        // 2.5 across gives 100 x 25; the free height is 25, so 50 % of it is 12.5 down.
        $this->assertSame([10.0, 32.5, 100.0, 25.0], ObjectFit::picture('contain', self::FRAME, 40, 10, null));
    }

    #[Test]
    public function coverScalesByTheLargerFactorAndOverflows(): void
    {
        // 5 gives 200 x 50; the free width is -100, so 50 % of it is -50 across.
        $picture = ObjectFit::picture('cover', self::FRAME, 40, 10, null);
        $this->assertSame([-40.0, 20.0, 200.0, 50.0], $picture);
        $this->assertTrue(ObjectFit::overflows($picture, self::FRAME));
    }

    #[Test]
    public function noneKeepsTheNaturalSize(): void
    {
        // The free space is 60 across and 40 down: 30 and 20 of it.
        $this->assertSame([40.0, 40.0, 40.0, 10.0], ObjectFit::picture('none', self::FRAME, 40, 10, null));
    }

    #[Test]
    public function scaleDownIsNoneWhenTheContainWouldEnlarge(): void
    {
        $this->assertSame([40.0, 40.0, 40.0, 10.0], ObjectFit::picture('scale-down', self::FRAME, 40, 10, null));
    }

    #[Test]
    public function scaleDownIsContainWhenTheContainWouldShrink(): void
    {
        // A frame of 20 x 10 scales the picture by 0.5: 20 x 5, centred.
        $this->assertSame([10.0, 22.5, 20.0, 5.0], ObjectFit::picture('scale-down', [10.0, 20.0, 20.0, 10.0], 40, 10, null));
        $this->assertSame(ObjectFit::picture('contain', [10.0, 20.0, 20.0, 10.0], 40, 10, null), ObjectFit::picture('scale-down', [10.0, 20.0, 20.0, 10.0], 40, 10, null));
    }

    #[Test]
    public function positionMovesThePictureAcrossTheFreeSpace(): void
    {
        // Left top puts it at the frame's corner; right and bottom at the other one.
        $left = ObjectFit::picture('cover', self::FRAME, 40, 10, [new Length(0, 0), new Length(0, 0)]);
        $this->assertSame([10.0, 20.0], [$left[0], $left[1]]);
        $right = ObjectFit::picture('cover', self::FRAME, 40, 10, [new Length(0, 100), new Length(0, 100)]);
        $this->assertSame([-90.0, 20.0], [$right[0], $right[1]]);
        // A length is measured from the edge it names: 5px from the left is -5 + 0 %.
        $offset = ObjectFit::picture('none', self::FRAME, 40, 10, [new Length(5, 0), new Length(0, 0)]);
        $this->assertSame(15.0, $offset[0]);
    }

    #[Test]
    public function aPercentageAndALengthCombine(): void
    {
        // 10px + 20 % of the free width 60 = 22 px, from the frame's left edge at 10.
        $picture = ObjectFit::picture('none', self::FRAME, 40, 10, [new Length(10, 20), new Length(0, 50)]);
        $this->assertSame(32.0, $picture[0]);
    }

    #[Test]
    public function aPictureThatFitsExactlyDoesNotOverflow(): void
    {
        $picture = ObjectFit::picture('contain', [0.0, 0.0, 100.0, 25.0], 40, 10, null);
        $this->assertFalse(ObjectFit::overflows($picture, [0.0, 0.0, 100.0, 25.0]));
        // Rounding in layout is not an overflow.
        $this->assertFalse(ObjectFit::overflows([0.0, 0.0, 100.0 + 1e-9, 25.0], [0.0, 0.0, 100.0, 25.0]));
        $this->assertTrue(ObjectFit::overflows([0.0, 0.0, 100.5, 25.0], [0.0, 0.0, 100.0, 25.0]));
    }

    /** @return iterable<string, array{'contain'|'cover'|'none'|'scale-down', array{float, float, float, float}, float, float}> */
    public static function degenerate(): iterable
    {
        yield 'zero natural width' => ['cover', self::FRAME, 0.0, 10.0];
        yield 'zero natural height' => ['contain', self::FRAME, 40.0, 0.0];
        yield 'zero frame' => ['cover', [10.0, 20.0, 0.0, 50.0], 40.0, 10.0];
        yield 'infinite frame' => ['contain', [10.0, 20.0, INF, 50.0], 40.0, 10.0];
        yield 'NAN natural size' => ['none', self::FRAME, NAN, 10.0];
        yield 'huge frame' => ['cover', [0.0, 0.0, 1e300, 1e300], 1.0, 1e-300];
        yield 'extreme ratio' => ['cover', [0.0, 0.0, 1e12, 1.0], 1.0, 1e12];
    }

    /**
     * @param  'contain'|'cover'|'none'|'scale-down'  $fit
     * @param  array{float, float, float, float}  $frame
     */
    #[Test]
    #[DataProvider('degenerate')]
    public function degenerateSizesNeverDivideByZeroOrGiveNonFiniteNumbers(string $fit, array $frame, float $naturalWidth, float $naturalHeight): void
    {
        $picture = ObjectFit::picture($fit, $frame, $naturalWidth, $naturalHeight, null);
        foreach ($picture as $number) {
            $this->assertTrue(is_finite($number), 'Every number must be finite');
        }
    }

    #[Test]
    public function aHugeFrameStaysFinite(): void
    {
        // A square picture scales by 1e300 and stays finite; a picture of 1 x 1e-300 would not, and falls back to the frame.
        $picture = ObjectFit::picture('cover', [0.0, 0.0, 1e300, 1e300], 1.0, 1.0, null);
        $this->assertEqualsWithDelta(1e300, $picture[2], 1e285);
        $this->assertSame([0.0, 0.0, 1e300, 1e300], ObjectFit::picture('cover', [0.0, 0.0, 1e300, 1e300], 1.0, 1e-300, null));
    }

    #[Test]
    public function scaleDownIsLimitedByTheHeightToo(): void
    {
        // Contain scales a 40 x 10 picture by 0.5 to fit a frame 5 px high: 20 x 5, centred across.
        $this->assertSame([40.0, 0.0, 20.0, 5.0], ObjectFit::picture('scale-down', [0.0, 0.0, 100.0, 5.0], 40, 10, null));
        $this->assertSame([40.0, 0.0, 20.0, 5.0], ObjectFit::picture('contain', [0.0, 0.0, 100.0, 5.0], 40, 10, null));
    }

    #[Test]
    public function aPictureCanStickOutOnlyAtTheTop(): void
    {
        // Cover makes a 40 x 20 picture 100 x 50 in a frame 40 high; the free height is -10.
        $top = ObjectFit::picture('cover', [0.0, 0.0, 100.0, 40.0], 40, 20, [new Length(0, 50), new Length(0, 100)]);
        $this->assertSame([0.0, -10.0, 100.0, 50.0], $top);
        $this->assertTrue(ObjectFit::overflows($top, [0.0, 0.0, 100.0, 40.0]));
        // Fitted to the top edge instead, it sticks out only at the bottom.
        $bottom = ObjectFit::picture('cover', [0.0, 0.0, 100.0, 40.0], 40, 20, [new Length(0, 50), new Length(0, 0)]);
        $this->assertSame([0.0, 0.0, 100.0, 50.0], $bottom);
        $this->assertTrue(ObjectFit::overflows($bottom, [0.0, 0.0, 100.0, 40.0]));
    }

    #[Test]
    public function aPictureThatOnlyTouchesTheEdgesDoesNotOverflow(): void
    {
        $this->assertFalse(ObjectFit::overflows([0.0, 0.0, 100.0, 40.0], [0.0, 0.0, 100.0, 40.0]));
        $this->assertFalse(ObjectFit::overflows([10.0, 0.0, 80.0, 40.0], [0.0, 0.0, 100.0, 40.0]));
    }

    #[Test]
    public function aZeroSizeFrameGivesNothingToDraw(): void
    {
        // Nothing is scaled: the frame comes back with its zero width, and the layout draws nothing of it.
        $this->assertSame([10.0, 20.0, 0.0, 50.0], ObjectFit::picture('cover', [10.0, 20.0, 0.0, 50.0], 40, 10, null));
        $this->assertSame([10.0, 20.0, 100.0, 0.0], ObjectFit::picture('contain', [10.0, 20.0, 100.0, 0.0], 40, 10, null));
    }
}
