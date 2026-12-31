<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Asset;

use Papyrus\Asset\Exif;
use Papyrus\Tests\EndToEnd\Photos;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ExifTest extends TestCase
{
    #[Test]
    public function readsAllEightOrientationsInBothByteOrders(): void
    {
        foreach (range(1, 8) as $orientation) {
            $this->assertSame($orientation, Exif::ofJpeg(Photos::jpeg($orientation)));
            $this->assertSame($orientation, Exif::ofJpeg(Photos::jpeg($orientation, bigEndian: true)));
        }
        $this->assertSame(1, Exif::ofJpeg(Photos::jpeg()));
    }

    /** A JPEG that is only segments, so that each case is what its name says. */
    private static function jpegOf(string ...$segments): string
    {
        return "\xFF\xD8".implode('', $segments)."\xFF\xDA\0\2\xFF\xD9";
    }

    private static function app1(string $data): string
    {
        return "\xFF\xE1".pack('n', strlen($data) + 2).$data;
    }

    private static function exif(string $tiff): string
    {
        return self::app1("Exif\0\0".$tiff);
    }

    /** @param list<array{int, int, int, int}> $entries tag, type, count, value */
    private static function directory(array $entries, int $at = 8, int $magic = 42, ?int $count = null): string
    {
        $body = pack('v', $count ?? count($entries));
        foreach ($entries as [$tag, $type, $number, $value]) {
            $body .= pack('vvVvv', $tag, $type, $number, $value, 0);
        }

        return 'II'.pack('vV', $magic, $at).str_repeat("\0", max(0, min($at, 64) - 8)).$body.pack('V', 0);
    }

    /** @return iterable<string, array{string, int}> what Chromium does with each, but for a directory inside the header */
    public static function segments(): iterable
    {
        $six = [0x0112, 3, 1, 6];
        $good = self::exif(self::directory([$six]));
        $xmp = self::app1("http://ns.adobe.com/xap/1.0/\0<x/>");

        yield 'no segment' => [self::jpegOf(), 1];
        yield 'another APP1 first' => [self::jpegOf($xmp, $good), 6];
        yield 'the first Exif segment counts' => [self::jpegOf($good, self::exif(Photos::tiff(3))), 6];
        yield 'even when it has none' => [self::jpegOf(self::exif(self::directory([])), $good), 1];
        yield 'even when it is broken' => [self::jpegOf(self::exif('nonsense'), $good), 1];
        yield 'any sixth byte' => [self::jpegOf(self::app1("Exif\0\xFF".Photos::tiff(6))), 6];
        yield 'not in APP2' => [self::jpegOf("\xFF\xE2".substr($good, 2)), 1];
        yield 'not after the scan' => ["\xFF\xD8\xFF\xDA\0\2".$good, 1];
        yield 'after padding' => [self::jpegOf("\xFF\xFF".$good), 6];
        yield 'directory further on' => [self::jpegOf(self::exif(self::directory([$six], at: 16))), 6];
        yield 'directory at nothing' => [self::jpegOf(self::exif(self::directory([$six], at: 0))), 1];
        yield 'directory inside the header' => [self::jpegOf(self::exif(self::directory([$six], at: 4))), 1];
        yield 'directory beyond the end' => [self::jpegOf(self::exif(self::directory([$six], at: 100_000))), 1];
        yield 'directory at the highest offset' => [self::jpegOf(self::exif(self::directory([$six], at: 0xFFFFFFFF))), 1];
        yield 'wrong magic number' => [self::jpegOf(self::exif(self::directory([$six], magic: 43))), 1];
        yield 'unknown byte order' => [self::jpegOf(self::exif('XX'.substr(Photos::tiff(6), 2))), 1];
        // The count says more than is there: the whole entries that are there are read.
        foreach ([2, 50, 65535] as $count) {
            yield "a count of $count for one entry" => [self::jpegOf(self::exif(self::directory([$six], count: $count))), 6];
        }
        $other = [0x010F, 3, 1, 1];
        yield 'a count of 3 for two entries' => [self::jpegOf(self::exif(self::directory([$other, $six], count: 3))), 6];
        // Without the four bytes of the next directory, the last entry ends the data.
        $toTheEnd = static fn (int $count, int $cut = 0): string => self::jpegOf(self::exif(substr(self::directory([$other, $six], count: $count), 0, -4 - $cut)));
        yield 'entries to the last byte' => [$toTheEnd(2), 6];
        yield 'too high a count, entries to the last byte' => [$toTheEnd(3), 6];
        foreach ([1, 3, 11] as $cut) {
            yield "the last entry $cut bytes short" => [$toTheEnd(2, $cut), 1];
        }
        // At offset 2 the magic number would be read as a count of 42, which reaches the entry at 16.
        // Chromium does turn this one.
        yield 'directory at offset 2' => [self::jpegOf(self::exif('II'.pack('vV', 42, 2).str_repeat("\0", 8).pack('vvVvv', 0x0112, 3, 1, 6, 0).pack('V', 0))), 1];
        foreach (['0x01' => "\x01", 'a second start' => "\xD8", 'the first restart' => "\xD0", 'the last restart' => "\xD7"] as $name => $marker) {
            yield "after $name, a marker without a length" => [self::jpegOf("\xFF".$marker, $good), 6];
        }
        yield 'Exif without its NUL' => [self::jpegOf(self::app1('Exif '."\0".Photos::tiff(6))), 1];
        foreach (['Exif'."\0\0", 'Exif'."\0"] as $i => $empty) {
            yield "after an Exif segment with nothing in it, $i" => [self::jpegOf(self::app1($empty), $good), 6];
        }
        yield 'not after a segment with one byte in it' => [self::jpegOf(self::app1("Exif\0\0I"), $good), 1];
        foreach ([0, 41, 0x2A00] as $magic) {
            yield "magic number $magic" => [self::jpegOf(self::exif(self::directory([$six], magic: $magic))), 1];
        }
        yield 'a LONG' => [self::jpegOf(self::exif(self::directory([[0x0112, 4, 1, 6]]))), 1];
        yield 'two values' => [self::jpegOf(self::exif(self::directory([[0x0112, 3, 2, 6]]))), 1];
        yield 'zero' => [self::jpegOf(self::exif(self::directory([[0x0112, 3, 1, 0]]))), 1];
        yield 'nine' => [self::jpegOf(self::exif(self::directory([[0x0112, 3, 1, 9]]))), 1];
        yield 'the first valid entry' => [self::jpegOf(self::exif(self::directory([[0x0112, 3, 1, 9], [0x0112, 3, 1, 3]]))), 3];
        yield 'after another tag' => [self::jpegOf(self::exif(self::directory([[0x010F, 3, 1, 1], $six]))), 6];
        yield 'a segment longer than the file' => ["\xFF\xD8\xFF\xE1\xFF\xFF".'Exif'."\0\0".Photos::tiff(6), 1];
        yield 'a segment of no length' => [self::jpegOf("\xFF\xE1\0\0", $good), 1];
    }

    #[Test]
    #[DataProvider('segments')]
    public function followsChromiumAndGivesUpOnDamage(string $jpeg, int $expected): void
    {
        $this->assertSame($expected, Exif::ofJpeg($jpeg));
    }

    #[Test]
    public function everyCutAndEveryChangedByteEndsInANumber(): void
    {
        $jpeg = self::jpegOf(self::exif(self::directory([[0x010F, 3, 1, 1], [0x0112, 3, 1, 6]])));
        for ($i = 0; $i <= strlen($jpeg); $i++) {
            $this->assertContains(Exif::ofJpeg(substr($jpeg, 0, $i)), [1, 6]);
        }
        for ($i = 2; $i < strlen($jpeg); $i++) {
            foreach (["\0", "\x01", "\x7F", "\xFF"] as $byte) {
                $changed = substr_replace($jpeg, $byte, $i, 1);
                $this->assertContains(Exif::ofJpeg($changed), range(1, 8));
            }
        }
    }

    #[Test]
    public function aFileOfMarkersTakesLittleMemory(): void
    {
        $jpeg = "\xFF\xD8".str_repeat("\xFF\xD0", 2_000_000);
        memory_reset_peak_usage();
        $before = memory_get_usage();

        $this->assertSame(1, Exif::ofJpeg($jpeg));
        $this->assertSame(1, Exif::ofJpeg("\xFF\xD8".str_repeat("\xFF", 2_000_000)));
        $this->assertLessThan(9_000_000, memory_get_peak_usage() - $before);
    }

    #[Test]
    public function pngTakesAChunkBeforeThePixelsWithARightChecksum(): void
    {
        $this->assertSame(6, Exif::ofPng(Photos::png(6)));
        $this->assertSame(1, Exif::ofPng(Photos::png(6, late: true)));
        $png = Photos::png(6);
        // The last byte of the chunk's checksum, after the header of 33 bytes, 8 of its own and 26 of data.
        $png[70] = chr(ord($png[70]) ^ 1);
        $this->assertSame(1, Exif::ofPng($png));
        for ($i = 0; $i <= strlen($png); $i++) {
            $this->assertContains(Exif::ofPng(substr(Photos::png(6), 0, $i)), [1, 6]);
        }
    }
}
