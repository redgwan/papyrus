<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\Line;
use Papyrus\Layout\LineBuilder;
use Papyrus\Pdf\PhpPdfFont;
use Papyrus\Style\ComputedStyle;
use Papyrus\Text\FontRegistry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * At 100px: Noto Serif reaches 106.9 up and 29.3 down (136.2 in all), and its companion
 * Noto Serif Bengali 109.2 and 50.2 (159.4). Neither has a line gap.
 */
final class NormalLineHeightTest extends TestCase
{
    #[Test]
    public function latinTextTakesThePrimaryFontsHeight(): void
    {
        self::assertLines([[136.2, 106.9]], self::lines([self::text('Ab')]));
    }

    #[Test]
    public function fallbackFontsGrowOnlyTheirOwnLine(): void
    {
        $lines = self::lines([self::text('Ab'), self::br(), self::text('Ab বাংলা'), self::br(), self::text('Ab')]);

        self::assertLines([[136.2, 106.9], [159.4, 109.2], [136.2, 106.9]], $lines);
    }

    #[Test]
    public function aLineOfFallbackTextStillHoldsTheStrut(): void
    {
        // The strut reaches less far than the Bangla font both ways, so changes nothing.
        self::assertLines([[159.4, 109.2]], self::lines([self::text('বাংলা')]));
    }

    #[Test]
    public function anExplicitLineHeightIgnoresFallbackFonts(): void
    {
        $lines = self::lines([self::text('Ab বাংলা', 200.0)], 200.0);

        // Half-leading around the primary font: (200 - 136.2) / 2 + 106.9
        self::assertLines([[200.0, 138.8]], $lines);
    }

    #[Test]
    public function emptyLinesAreAsHighAsTheStrut(): void
    {
        $lines = self::lines([self::text('Ab'), self::br(), self::br(), self::text('Ab')]);

        self::assertLines([[136.2, 106.9], [136.2, 106.9], [136.2, 106.9]], $lines);
        self::assertEqualsWithDelta(136.2, self::builder()->strutHeight(self::style(null)), 1e-9);
        self::assertSame(20.0, self::builder()->strutHeight(self::style(20.0)));
    }

    private static function style(?float $lineHeight): ComputedStyle
    {
        return new ComputedStyle(fontFamily: ['serif'], fontSize: 100.0, lineHeight: $lineHeight);
    }

    private static function text(string $text, ?float $lineHeight = null): Box
    {
        $box = new Box(BoxKind::Text, self::style($lineHeight));
        $box->text = $text;

        return $box;
    }

    private static function br(): Box
    {
        return new Box(BoxKind::LineBreak, self::style(null));
    }

    private static function builder(): LineBuilder
    {
        return new LineBuilder(new FontRegistry(new Warnings, static fn (string $source, bool $isBytes): PhpPdfFont => PhpPdfFont::load($source, $isBytes)));
    }

    /**
     * @param  list<Box>  $children
     * @return list<Line>
     */
    private static function lines(array $children, ?float $lineHeight = null): array
    {
        $block = new Box(BoxKind::Block, self::style($lineHeight));
        $block->children = $children;

        return self::builder()->lines($block, 10_000);
    }

    /**
     * @param  list<array{float, float}>  $expected  Height and baseline of each line
     * @param  list<Line>  $lines
     */
    private static function assertLines(array $expected, array $lines): void
    {
        self::assertCount(count($expected), $lines);
        foreach ($lines as $i => $line) {
            self::assertEqualsWithDelta($expected[$i][0], $line->height, 1e-9, "height of line $i");
            self::assertEqualsWithDelta($expected[$i][1], $line->baseline, 1e-9, "baseline of line $i");
        }
    }
}
