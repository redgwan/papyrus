<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Papyrus;
use Papyrus\Pdf\PhpPdfFont;
use Papyrus\PdfResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** "initial-letter": size and place, read back from the drawing operators of the PDF. */
final class InitialLetterTest extends TestCase
{
    private const string TEXT = 'orning came slowly to the harbour town and the boats that had waited all night for the tide began to stir on their ropes while a baker opened her shutters and two gulls argued.';

    /** The text is 12px, its lines 21px; a CSS pixel is 0.75pt. */
    private const float SIZE = 9.0;

    private const float PITCH = 15.75;

    /** @return iterable<string, array{string, string, string, int}> value, letter, the reference of its script, line it stands on */
    public static function letters(): iterable
    {
        yield 'Latin, three lines' => ['3', 'M', '', 3];
        yield 'two lines' => ['2', 'M', '', 2];
        yield 'raised' => ['3 1', 'M', '', 1];
        yield 'raise' => ['raise 3', 'M', '', 1];
        yield 'partly raised' => ['3 2', 'M', '', 2];
        yield 'deeper than high' => ['2 3', 'M', '', 3];
        yield 'not a whole number' => ['2.5', 'M', '', 2];
        yield 'Bangla, level with the headline' => ['3', 'ম', 'ক', 3];
        yield 'Devanagari, level with the headline' => ['3', 'म', 'क', 3];
    }

    #[Test]
    #[DataProvider('letters')]
    public function its_top_and_base_are_where_the_lines_say(string $value, string $letter, string $reference, int $sink): void
    {
        $file = match ($reference) {
            'ক' => 'NotoSansBengali', 'क' => 'NotoSansDevanagari', default => 'NotoSans',
        };
        $font = PhpPdfFont::load(__DIR__."/../../resources/fonts/$file-Regular.ttf");
        $top = $reference === '' ? (float) $font->capHeight() : ($font->ink($reference) ?? [0.0])[0];
        $rest = $reference === '' ? self::TEXT : str_repeat(" $letter$letter$letter", 60);

        $result = self::render("<p>$letter$rest</p>", "initial-letter: $value");

        [$lines, $cap] = self::drawn($result);
        $size = (float) preg_replace('/[^0-9. ].*/', '', $value === 'raise 3' ? '3' : $value);
        // The letter's top is as high as that of the first line's letters, unless it is raised above
        // that line or sunk deeper than it is high.
        self::assertEqualsWithDelta($lines[0] + $top * self::SIZE + ($size - $sink) * self::PITCH, $cap['y'] + $top * $cap['size'], 0.05);
        // ...and its base is the baseline of the line it sinks to.
        self::assertEqualsWithDelta($lines[0] - ($sink - 1) * self::PITCH, $cap['y'], 0.05);
        self::assertEqualsWithDelta((($size - 1) * self::PITCH + $top * self::SIZE) / $top, $cap['size'], 0.05);
        self::assertSame([], array_values(array_diff($result->warnings(), ['"initial-letter" works on ::first-letter only'])));
    }

    /** @return iterable<string, array{string, int, float}> value, lines beside it, how much lower the first line starts */
    public static function room(): iterable
    {
        yield 'three lines' => ['3', 3, 0.0];
        yield 'raised' => ['3 1', 1, 2.0];
        yield 'partly raised' => ['3 2', 2, 1.0];
        yield 'two lines' => ['2', 2, 0.0];
    }

    #[Test]
    #[DataProvider('room')]
    public function lines_go_beside_it_down_to_the_one_it_stands_on(string $value, int $beside, float $raise): void
    {
        $html = '<p>M'.self::TEXT.' '.self::TEXT.'</p>';
        $plain = self::drawn(self::render($html, 'color: black'))[0];
        [$lines, , $starts] = self::drawn(self::render($html, "initial-letter: $value"));

        self::assertEqualsWithDelta($plain[0] - $raise * self::PITCH, $lines[0], 0.05);
        self::assertCount($beside, array_filter($starts, static fn (float $x): bool => $x > 8.0));
        self::assertGreaterThan(8.0, $starts[$beside - 1]);
        self::assertEqualsWithDelta(0.0, $starts[$beside], 0.05);
    }

    #[Test]
    public function it_stands_at_the_start_side_and_needs_no_float(): void
    {
        $result = self::render('<p dir="rtl">'.str_repeat('בוקר אחד יצא הדייג אל הים ', 8).'</p>', 'initial-letter: 3');

        // The page is 300pt wide.
        self::assertGreaterThan(200.0, self::drawn($result)[1]['x']);
    }

    #[Test]
    public function a_joining_stroke_does_not_reach_into_the_text(): void
    {
        $result = self::render('<p dir="rtl" style="text-align: justify">'.str_repeat('محمد يقرأ كتابا ', 20).'</p>', 'initial-letter: 3');
        $cap = self::drawn($result)[1];
        $ink = PhpPdfFont::load(__DIR__.'/../../resources/fonts/NotoNaskhArabic-Regular.ttf')->ink("م\u{FDD0}");

        // The joined form of the letter reaches past its own width, on the side of the text.
        self::assertNotNull($ink);
        self::assertLessThan(0.0, $ink[2]);
        $words = PdfInspector::pages($result->bytes())[0]['words'];
        $second = array_values(array_unique(array_column($words, 'y0')))[1];
        $ends = array_column(array_filter($words, static fn (array $word): bool => $word['y0'] === $second), 'x1');
        self::assertNotSame([], $ends);
        $end = max([0.0, ...$ends]);
        self::assertEqualsWithDelta($cap['x'] + $ink[2] * $cap['size'], $end, 0.05);
    }

    #[Test]
    public function webkit_name_margins_and_descenders(): void
    {
        [, $plain] = self::drawn(self::render('<p>M'.self::TEXT.'</p>', '-webkit-initial-letter: 3'));
        [, $moved] = self::drawn(self::render('<p>M'.self::TEXT.'</p>', 'initial-letter: 3; margin-left: 8px; margin-top: 4px'));
        self::assertEqualsWithDelta($plain['x'] + 6.0, $moved['x'], 0.05);
        self::assertEqualsWithDelta($plain['y'] - 3.0, $moved['y'], 0.05);

        // The vowel sign under this letter hangs below its line, so one more line goes beside it.
        [, , $starts] = self::drawn(self::render('<p>কু'.str_repeat(' কুকুর', 80).'</p>', 'initial-letter: 3'));
        self::assertCount(4, array_filter($starts, static fn (float $x): bool => $x > 8.0));
    }

    #[Test]
    public function the_text_reads_whole_and_the_next_paragraph_wraps_round_a_tall_letter(): void
    {
        $result = self::render('<p>Morning.</p><p>Next one.</p>', 'initial-letter: 3');
        $words = PdfInspector::pages($result->bytes())[0]['words'];

        self::assertSame(['Morning.', 'Next', 'one.'], array_column($words, 'text'));
        self::assertGreaterThan(8.0, $words[1]['x0']);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function values(): iterable
    {
        foreach (['normal', '1', '3', '2.5 2', '3 drop', 'raise 3', '1000'] as $value) {
            yield $value => [$value, true];
        }
        foreach (['0.5', '-2', '0', '3 0', '3 1.5', '3px', 'drop', '3 1 1', 'big'] as $value) {
            yield $value => [$value, false];
        }
    }

    #[Test]
    #[DataProvider('values')]
    public function values_of_the_property(string $value, bool $isValid): void
    {
        $warnings = self::render('<p>Word</p>', "initial-letter: $value")->warnings();

        self::assertSame($isValid, $warnings === [], implode("\n", $warnings));
    }

    #[Test]
    public function it_is_for_first_letters_alone(): void
    {
        self::assertSame(
            ['"initial-letter" works on ::first-letter only'],
            Papyrus::html('<p style="initial-letter: 3">Word</p>')->render()->warnings(),
        );
    }

    private static function render(string $html, string $rule): PdfResult
    {
        return Papyrus::html('<style>@page { size: 400px 500px; margin: 0 } body { margin: 0; font-size: 12px; line-height: 21px }
            p { margin: 0 } p::first-letter { color: #f00; '.$rule.' }</style>'.$html)->render();
    }

    /**
     * @return array{list<float>, array{x: float, y: float, size: float}, list<float>} The baseline of each line of
     *                                                  text from the top down, the red letter, and where each line starts
     */
    private static function drawn(PdfResult $result): array
    {
        $content = PdfInspector::contents($result->bytes())[0]['content'];
        preg_match_all('~(1 0 0 rg\s+)?BT\s+/F\d+ ([\d.]+) Tf.*?([\d.-]+) ([\d.-]+) Td(.*?)ET~s', $content, $matches, PREG_SET_ORDER);
        $cap = ['x' => 0.0, 'y' => 0.0, 'size' => 0.0];
        $lines = [];
        foreach ($matches as [, $red, $size, $x, $y]) {
            if ($red !== '') {
                $cap = ['x' => (float) $x, 'y' => (float) $y, 'size' => (float) $size];
            } else {
                $lines[$y] = min($lines[$y] ?? INF, (float) $x);
            }
        }
        krsort($lines, SORT_NUMERIC);

        return [array_map(floatval(...), array_keys($lines)), $cap, array_values($lines)];
    }
}
