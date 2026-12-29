<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Text;

use Papyrus\Text\UnicodeLineBreaker;
use PHPUnit\Framework\TestCase;

final class UnicodeLineBreakerTest extends TestCase
{
    public function testPassesUnicodesTestFile(): void
    {
        $failures = [];
        $lines = 0;
        foreach (file(dirname(__DIR__, 2).'/fixtures/LineBreakTest.txt', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $rule = trim(explode('#', $line)[0]);
            if ($rule === '') {
                continue;
            }
            $text = '';
            $breaks = [];
            foreach (preg_split('/\s+/', $rule) ?: [] as $token) {
                if ($token === '÷') {
                    $breaks[] = strlen($text);
                } elseif ($token !== '×') {
                    // Surrogates cannot be part of a PHP string that is valid UTF-8.
                    $cp = (int) hexdec($token);
                    $text .= $cp >= 0xD800 && $cp <= 0xDFFF ? 'a' : mb_chr($cp, 'UTF-8');
                }
            }
            $lines++;
            $actual = array_keys(array_filter(iterator_to_array(UnicodeLineBreaker::boundaries($text)), static fn (array $b): bool => $b[0]));
            $expected = array_values(array_filter($breaks, static fn (int $at): bool => $at > 0 && $at < strlen($text)));
            if ($actual !== $expected) {
                $failures[] = $line;
            }
        }

        self::assertGreaterThan(19000, $lines);
        self::assertSame([], array_slice($failures, 0, 10), count($failures).' lines differ');
    }
}
