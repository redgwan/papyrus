<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Text\Shaping;

use Papyrus\Text\FontBudget;
use Papyrus\Text\Shaping\Shaper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ShaperTest extends TestCase
{
    private const FONT = __DIR__.'/../../../../resources/fonts/NotoSansBengali-Regular.ttf';

    private const TEXT = 'কর্মকর্তা স্ত্রী ক্ষ্মী আমি উন্নয়ন ্া র‍্যাব ৳১২৩, VAT AVATAR ক্ৌক়্ ো';

    #[Test]
    #[DataProvider('texts')]
    public function it_handles_text_in_indic_scripts(bool $expected, string $text): void
    {
        self::assertSame($expected, Shaper::handles($text));
    }

    /** @return iterable<string, array{bool, string}> */
    public static function texts(): iterable
    {
        yield 'a word' => [true, 'বাংলা'];
        yield 'a digit among Latin' => [true, 'No. ১'];
        yield 'the last code point' => [true, "\u{09FF}"];
        yield 'Latin' => [false, 'Hello, Ünïcode €'];
        yield 'Devanagari' => [true, 'हिन्दी'];
        yield 'a full stop shared by several scripts' => [false, 'A।'];
        yield 'the last Malayalam code point' => [true, "\u{0D7F}"];
        yield 'Sinhala' => [false, "\u{0D9A}"];
        yield 'nothing' => [false, ''];
        yield 'a cut character' => [false, "\xE0\xA6"];
    }

    #[Test]
    public function it_draws_the_vowel_sign_before_its_consonant(): void
    {
        $shaper = $this->shaper();
        [$ka] = $shaper->shape('ক');
        $word = $shaper->shape('কি');

        self::assertCount(2, $word);
        self::assertSame($ka->gid, $word[1]->gid);
        self::assertSame([0, 0], array_column($word, 'cluster'));
    }

    #[Test]
    public function clusters_are_byte_offsets_in_the_whole_text(): void
    {
        $text = 'Nr. ১২: কি দাম?';
        $clusters = array_column($this->shaper()->shape($text), 'cluster');

        $sorted = $clusters;
        sort($sorted);
        self::assertSame($sorted, $clusters);
        self::assertContains((int) strpos($text, 'কি'), $clusters);
        self::assertSame((int) strpos($text, '?'), end($clusters));
        foreach ($clusters as $cluster) {
            self::assertTrue(mb_check_encoding(substr($text, $cluster), 'UTF-8'));
        }
    }

    #[Test]
    public function words_are_the_same_the_second_time_and_in_another_place(): void
    {
        $shaper = $this->shaper();
        $first = $shaper->shape('কর্মকর্তা');
        $line = $shaper->shape('কর্মকর্তা কর্মকর্তা');

        self::assertEquals($first, $shaper->shape('কর্মকর্তা'));
        self::assertEquals($first, array_slice($line, 0, count($first)));
        self::assertEquals(
            array_column($first, 'gid'),
            array_column(array_slice($line, -count($first)), 'gid'),
        );
    }

    #[Test]
    public function bytes_that_are_not_utf8_count_as_question_marks(): void
    {
        $shaper = $this->shaper();

        self::assertEquals($shaper->shape('ক??খ'), $shaper->shape("ক\xE0\xA6খ"));
        self::assertEquals($shaper->shape('?'), $shaper->shape("\xFF"));
        self::assertSame([], $shaper->shape(''));
    }

    #[Test]
    public function a_very_long_word_keeps_its_clusters_and_stays_within_memory(): void
    {
        $text = str_repeat('ক্ষ্মী', 20_000);
        $shaper = $this->shaper();
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $glyphs = $shaper->shape($text);

        self::assertLessThan(60_000_000, memory_get_peak_usage() - $before);
        self::assertGreaterThanOrEqual(20_000, count($glyphs));
        self::assertLessThan(strlen($text), $glyphs[count($glyphs) - 1]->cluster);
    }

    #[Test]
    public function something_that_is_no_font_gives_a_missing_glyph_per_character(): void
    {
        foreach (['', 'no font', str_repeat("\xFF", 1000), "\0\1\0\0\xFF\xFF".str_repeat("\0", 50)] as $bytes) {
            $glyphs = (new Shaper($bytes))->shape('কখ');
            self::assertSame([0, 0], array_column($glyphs, 'gid'));
        }
    }

    #[Test]
    #[DataProvider('damagedFonts')]
    public function damaged_fonts_give_glyphs_without_warnings(string $file): void
    {
        $bytes = (string) file_get_contents($file);
        $tables = [];
        for ($i = 0, $count = self::u16($bytes, 4); $i < $count; $i++) {
            $record = 12 + $i * 16;
            $tables[substr($bytes, $record, 4)] = [
                self::u16($bytes, $record + 8) << 16 | self::u16($bytes, $record + 10),
                self::u16($bytes, $record + 12) << 16 | self::u16($bytes, $record + 14),
            ];
        }
        $tables = array_values(array_intersect_key($tables, array_flip(['GSUB', 'GPOS', 'GDEF', 'cmap', 'hhea', 'maxp', 'head'])));
        mt_srand(1);
        for ($i = 0; $i < 120; $i++) {
            $damaged = $bytes;
            [$offset, $length] = $tables[$i % count($tables)];
            for ($j = mt_rand(1, 40); $j > 0; $j--) {
                $at = $offset + mt_rand(0, max(0, min($length, $i % 2 === 0 ? 300 : $length) - 2));
                $value = [0, 1, 0xFFFF, mt_rand(0, 0xFFFF), mt_rand(0, 40)][mt_rand(0, 4)];
                $damaged = substr_replace($damaged, pack('n', $value), $at, 2);
            }
            if ($i % 10 === 0) {
                $damaged = substr($damaged, 0, mt_rand(0, strlen($damaged)));
            }
            $last = 0;
            $glyphs = (new Shaper($damaged))->shape(self::TEXT.' affi mnk gqhf jpik');
            self::assertLessThan(1000, count($glyphs));
            foreach ($glyphs as $glyph) {
                self::assertGreaterThanOrEqual($last, $glyph->cluster);
                $last = $glyph->cluster;
            }
        }
    }

    /** @return iterable<string, array{string}> */
    public static function damagedFonts(): iterable
    {
        yield 'Bangla font' => [self::FONT];
        yield 'all lookup types' => [__DIR__.'/../../../fixtures/shaping/LookupTypes.ttf'];
    }

    #[Test]
    public function a_lookup_that_multiplies_glyphs_is_stopped(): void
    {
        // Glyph 1 becomes sixty of itself, by each of a hundred lookups.
        $multiply = pack('n*', 1, 8 + 122, 1, 8).pack('n*', 60, ...array_fill(0, 60, 1)).pack('n*', 1, 1, 1);

        self::assertLimited($this->hostileFont(2, $multiply));
    }

    #[Test]
    public function a_context_that_applies_itself_is_stopped(): void
    {
        // One glyph, and sixty times the lookup itself applied to it.
        $context = pack('n*', 3, 1, 60, 8 + 240).str_repeat(pack('n*', 0, 0), 60).pack('n*', 1, 1, 1);

        self::assertLimited($this->hostileFont(5, $context));
    }

    private static function assertLimited(string $font): void
    {
        $start = hrtime(true);
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $glyphs = (new Shaper($font))->shape(str_repeat('ক', 5000));

        self::assertGreaterThanOrEqual(5000, count($glyphs));
        self::assertLessThan(25_000, count($glyphs));
        self::assertSame(1, $glyphs[0]->gid);
        self::assertLessThan(40_000_000, memory_get_peak_usage() - $before);
        self::assertLessThan(20, (hrtime(true) - $start) / 1e9);
    }

    /** A font with one letter, and a feature with a hundred lookups that are all the same. */
    private function hostileFont(int $type, string $subtable): string
    {
        $count = 100;
        $scripts = pack('n', 1).'bng2'.pack('n*', 8, 4, 0, 0, 0xFFFF, 1, 0);
        $features = pack('n', 1).'rlig'.pack('n*', 8, 0, $count, ...range(0, $count - 1));
        $lookups = pack('n*', $count, ...array_fill(0, $count, 2 + $count * 2)).pack('n*', $type, 0, 1, 8).$subtable;
        $tables = [
            'GSUB' => pack('n*', 1, 0, 10, 10 + strlen($scripts), 10 + strlen($scripts.$features)).$scripts.$features.$lookups,
            'cmap' => pack('n*', 0, 1, 3, 10).pack('N', 12).pack('n*', 12, 0).pack('N*', 28, 0, 1, 0x0995, 0x0995, 1),
            'head' => str_repeat("\0", 18).pack('n', 1000).str_repeat("\0", 34),
            'hhea' => str_repeat("\0", 34).pack('n', 2),
            'hmtx' => pack('n*', 500, 0, 600, 0),
            'maxp' => pack('Nn', 0x00010000, 2),
        ];
        $header = pack('N', 0x00010000).pack('n*', count($tables), 0, 0, 0);
        $body = '';
        foreach ($tables as $tag => $table) {
            $header .= $tag.pack('N*', 0, 12 + count($tables) * 16 + strlen($body), strlen($table));
            $body .= $table;
        }

        return $header.$body;
    }

    private function shaper(): Shaper
    {
        return new Shaper((string) file_get_contents(self::FONT));
    }

    private static function u16(string $bytes, int $at): int
    {
        return ord($bytes[$at]) << 8 | ord($bytes[$at + 1]);
    }

    #[Test]
    public function it_remembers_words_when_no_more_glyphs_are_allowed(): void
    {
        $budget = new FontBudget();
        $shaper = new Shaper((string) file_get_contents(self::FONT), $budget);
        $budget->glyphs = -1;
        $word = 'ক'.str_repeat("\u{09BC}", 1000);
        $first = $shaper->shape($word);
        $steps = $budget->steps;

        self::assertEquals($first, $shaper->shape($word));
        self::assertSame($steps, $budget->steps);
    }
}
