<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Text;

use Papyrus\Text\Clusters;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ClustersTest extends TestCase
{
    #[Test]
    public function it_passes_the_official_grapheme_break_test(): void
    {
        $failed = [];
        $count = 0;
        foreach (file(__DIR__.'/../../fixtures/GraphemeBreakTest.txt', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim(explode('#', $line)[0]);
            if ($line === '') {
                continue;
            }
            $expected = [];
            foreach (explode('÷', trim($line, "÷ ")) as $cluster) {
                $codes = preg_split('/[\s×]+/u', trim($cluster)) ?: [];
                $expected[] = implode('', array_map(static fn (string $hex): string => (string) mb_chr((int) hexdec($hex), 'UTF-8'), $codes));
            }
            $count++;
            if (Clusters::split(implode('', $expected)) !== $expected) {
                $failed[] = $line;
            }
        }

        self::assertGreaterThan(700, $count);
        self::assertSame([], $failed);
    }

    #[Test]
    public function it_keeps_bangla_conjuncts_and_vowel_signs_whole(): void
    {
        self::assertSame(['ক্ষ্ম'], Clusters::split('ক্ষ্ম'));
        self::assertSame(['কি', 'কো', 'র্ম'], Clusters::split('কিকোর্ম'));
    }

    #[Test]
    public function it_splits_plain_latin_text_by_character(): void
    {
        self::assertSame(['a', 'é', ' ', 'ż'], Clusters::split('aé ż'));
        self::assertSame(["\r\n", "e\u{301}"], Clusters::split("\r\ne\u{301}"));
        self::assertSame([], Clusters::split(''));
    }
}
