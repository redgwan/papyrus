<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Barcode;

use Papyrus\Barcode\Code128Encoder;
use Papyrus\Barcode\Ean13Encoder;
use Papyrus\Barcode\QrEccLevel;
use Papyrus\Barcode\QrEncoder;
use PHPUnit\Framework\TestCase;

/** The encoders checked against published examples and the structure the standards give. */
final class EncodersTest extends TestCase
{
    public function testEan13ComputesTheCheckDigitOfPublishedExamples(): void
    {
        self::assertSame('4006381333931', (new Ean13Encoder('400638133393'))->canonical);
        self::assertSame('5901234123457', (new Ean13Encoder('590123412345'))->canonical);
        self::assertSame('4006381333931', (new Ean13Encoder('4006381333931'))->canonical);
    }

    public function testEan13ModulesFollowTheParityTableOfItsFirstDigit(): void
    {
        // First digit 4 selects L, G, L, L, G, G for the left digits 0 0 6 3 8 1.
        $bits = self::bits((new Ean13Encoder('4006381333931'))->modules());

        self::assertSame(95, strlen($bits));
        self::assertSame('101', substr($bits, 0, 3));
        self::assertSame('0001101'.'0100111'.'0101111'.'0111101'.'0001001'.'0110011', substr($bits, 3, 42));
        self::assertSame('01010', substr($bits, 45, 5));
        self::assertSame('101', substr($bits, -3));
    }

    public function testEan13RejectsAWrongCheckDigitAndWrongLengths(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('checksum mismatch');

        new Ean13Encoder('4006381333932');
    }

    public function testEan13RejectsOtherLengths(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Ean13Encoder('40063813339');
    }

    public function testCode128FramesTheDataWithStartAndStop(): void
    {
        // Start B and Stop, as ISO/IEC 15417 gives them.
        $bits = self::bits((new Code128Encoder('PJJ123C'))->modules());

        self::assertSame('11010010000', substr($bits, 0, 11));
        self::assertSame('1100011101011', substr($bits, -13));
        // Start, seven characters, check character, Stop: 9 symbols of 11 modules and the 13-module Stop.
        self::assertSame(112, strlen($bits));
    }

    public function testCode128ModuleStringsAreBarsOfAtLeastOneModule(): void
    {
        $bits = self::bits((new Code128Encoder('Code 128 example 2026'))->modules());

        self::assertMatchesRegularExpression('/^1[01]+$/', $bits);
        self::assertStringNotContainsString('000000', $bits);
    }

    public function testQrHasTheFinderTimingAndDarkModulesOfVersionOne(): void
    {
        // "HELLO WORLD" at level Q fits version 1, which is 21 modules wide.
        $qr = new QrEncoder('HELLO WORLD', QrEccLevel::Q);
        $m = $qr->modules();

        self::assertSame(1, $qr->version);
        self::assertSame(21, $qr->size);
        foreach ([[0, 0], [14, 0], [0, 14]] as [$x, $y]) {
            // A finder pattern: 7x7 with a dark ring, a light ring and a 3x3 dark centre.
            for ($i = 0; $i < 7; $i++) {
                self::assertTrue($m[$y][$x + $i]);
                self::assertTrue($m[$y + 6][$x + $i]);
                self::assertTrue($m[$y + $i][$x]);
                self::assertTrue($m[$y + $i][$x + 6]);
                self::assertTrue($m[$y + 3][$x + 3]);
            }
            self::assertFalse($m[$y + 1][$x + 1]);
        }
        // Timing pattern on row and column 6: dark at even positions, starting at 8.
        for ($i = 8; $i < 13; $i++) {
            self::assertSame($i % 2 === 0, $m[6][$i]);
            self::assertSame($i % 2 === 0, $m[$i][6]);
        }
        // The dark module, always at column 8 of row 4 * version + 9.
        self::assertTrue($m[13][8]);
    }

    public function testQrEncodesUtf8BytesOfBangla(): void
    {
        $qr = new QrEncoder('নমস্কার বিশ্ব', QrEccLevel::M, eciDesignator: 26);

        self::assertGreaterThan(21, $qr->size);
        self::assertSame($qr->size, count($qr->modules()));
    }

    public function testQrRefusesTooLongInput(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('too long');

        new QrEncoder(str_repeat('a', 3000), QrEccLevel::H);
    }

    /** @param list<bool> $modules */
    private static function bits(array $modules): string
    {
        return implode('', array_map(static fn (bool $dark): string => $dark ? '1' : '0', $modules));
    }
}
