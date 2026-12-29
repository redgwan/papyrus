<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Barcode;

use Papyrus\Barcode\Code128Encoder;
use Papyrus\Barcode\Ean13Encoder;
use Papyrus\Barcode\QrEccLevel;
use Papyrus\Barcode\QrEncoder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The encoders checked against published examples and the structure the standards give. */
final class EncodersTest extends TestCase
{
    public function testEan13ComputesTheCheckDigitOfPublishedExamples(): void
    {
        self::assertSame('4006381333931', (new Ean13Encoder('400638133393'))->digits);
        self::assertSame('5901234123457', (new Ean13Encoder('590123412345'))->digits);
        self::assertSame('4006381333931', (new Ean13Encoder('4006381333931'))->digits);
    }

    public function testEan13ModulesFollowTheParityTableOfItsFirstDigit(): void
    {
        // First digit 4 selects L, G, L, L, G, G for the left digits 0 0 6 3 8 1.
        $bits = (new Ean13Encoder('4006381333931'))->modules;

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
        $bits = Code128Encoder::modules('PJJ123C');

        self::assertSame('11010010000', substr($bits, 0, 11));
        self::assertSame('1100011101011', substr($bits, -13));
        // Start, seven characters, check character, Stop: 9 symbols of 11 modules and the 13-module Stop.
        self::assertSame(112, strlen($bits));
    }

    public function testCode128ModuleStringsAreBarsOfAtLeastOneModule(): void
    {
        $bits = Code128Encoder::modules('Code 128 example 2026');

        self::assertMatchesRegularExpression('/^1[01]+$/', $bits);
        self::assertStringNotContainsString('000000', $bits);
    }

    public function testQrHasTheFinderTimingAndDarkModulesOfVersionOne(): void
    {
        // "HELLO WORLD" at level Q fits version 1, which is 21 modules wide.
        $qr = new QrEncoder('HELLO WORLD', QrEccLevel::Q);
        $m = array_map(static fn (string $row): array => array_map(static fn (string $c): bool => $c === '1', str_split($row)), $qr->rows);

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
        $qr = new QrEncoder('নমস্কার বিশ্ব', QrEccLevel::M);

        self::assertGreaterThan(21, $qr->size);
        self::assertSame($qr->size, count($qr->rows));
    }

    public function testQrRefusesTooLongInput(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('too long');

        new QrEncoder(str_repeat('a', 3000), QrEccLevel::H);
    }

    /**
     * Matrices compared once with segno and qrcode, two other encoders; here as digests, with
     * the version and mask they chose.
     */
    #[DataProvider('matrices')]
    public function testQrMatrixIsUnchanged(string $value, string $level, int $version, string $digest): void
    {
        $qr = new QrEncoder($value, QrEccLevel::from($level));

        self::assertSame($version, $qr->version);
        self::assertSame($digest, hash('sha256', implode("\n", $qr->rows)));
    }

    /** @return iterable<string, array{string, string, int, string}> */
    public static function matrices(): iterable
    {
        yield '1 numeric' => ['01234567', 'M', 1, '60849ba798afd78ac74bba5d35470da20e0027742de341ed4c385752ac290abd'];
        yield '1 alphanumeric' => ['HELLO WORLD', 'Q', 1, '7cb519f187a1f6d6294385b11fd9d65487509b897a600c9c5e6398297cd45222'];
        yield '7 bytes' => [str_repeat('abcdefghij', 15), 'L', 7, 'a283614f333e5f3c1cb60e588ea72fe6526209ed9897eafe7e74810983f23894'];
        yield '10 UTF-8' => [str_repeat('বাংলা ', 11), 'M', 9, 'd6d3355c40686bc6e583c4671cb526494b70a833d59ba24b4564963ef503f994'];
        yield '14 bytes' => [str_repeat('Papyrus!', 31), 'Q', 14, 'a028fe8554111801f2f9de59cfa7bf8545a4701f27b4d94dc8d3e5116e5cc377'];
        yield '27 digits' => [str_repeat('9876543210', 190), 'Q', 27, '326f90db466526fa6614d526a939b47a0a4e2e9a7966d33cc8cd6b11aa62b172'];
        yield '32 alphanumeric' => [str_repeat('ABC 123-', 175), 'M', 25, '1e3e2a8794ee3444bca6a9eb92457de9a9d279cd9d3ecea5df404a53c42ef25a'];
        yield '40 bytes' => [str_repeat('z', 1273), 'H', 40, '3bf19607518f123dbe7310fa18e6bc72e506f3cb8579949ee2a0036d3c658f31'];
    }

    /** Capacities of ISO/IEC 18004:2015, table 7: the most bytes and digits of a version. */
    #[DataProvider('capacities')]
    public function testQrPicksTheSmallestVersionThatHolds(string $level, int $version, int $bytes, int $digits): void
    {
        $ecc = QrEccLevel::from($level);

        self::assertSame($version, (new QrEncoder(str_repeat('a', $bytes), $ecc))->version);
        self::assertSame($version, (new QrEncoder(str_repeat('1', $digits), $ecc))->version);
        if ($version < 40) {
            self::assertSame($version + 1, (new QrEncoder(str_repeat('a', $bytes + 1), $ecc))->version);
        }
    }

    /** @return iterable<string, array{string, int, int, int}> */
    public static function capacities(): iterable
    {
        yield '1-L' => ['L', 1, 17, 41];
        yield '10-M' => ['M', 10, 213, 513];
        yield '27-Q' => ['Q', 27, 805, 1933];
        yield '40-L' => ['L', 40, 2953, 7089];
        yield '40-H' => ['H', 40, 1273, 3057];
    }

    public function testQrTakesDigitsWithANewLineAsBytes(): void
    {
        // 19 bytes need version 2; as digits they would fit version 1.
        self::assertSame(2, (new QrEncoder(str_repeat('1', 18)."\n", QrEccLevel::L))->version);
    }

    public function testCode128UsesSetCWhereItIsShorter(): void
    {
        // Start, the symbols, check and stop: 11 modules each and 13 for the stop.
        $symbols = static fn (string $value): int => intdiv(strlen(Code128Encoder::modules($value)) - 13, 11) - 2;

        self::assertSame(3, $symbols('123456'));
        self::assertSame(4, $symbols('12345'));
        self::assertSame(1, $symbols('12'));
        self::assertSame(5, $symbols('AB1234'));
        self::assertSame(6, $symbols('A1234B'));
        self::assertSame(7, $symbols('AB1234567'));
    }
}
