<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Document;
use Papyrus\Limits;
use Papyrus\PdfResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Whole documents with background images. Tiles are read back from the content streams,
 * in PDF points: 1px is 0.75pt, and y grows upwards from the bottom of the page.
 */
final class BackgroundTest extends TestCase
{
    /** A 200x100px page with the body at (10, 10), 100px wide. */
    private const string PAGE = '@page { size: 200px 100px; margin: 10px } body { margin: 0 }'
        .' div { width: 100px; height: 50px }';

    private static string $dir;

    public static function setUpBeforeClass(): void
    {
        self::$dir = sys_get_temp_dir().'/papyrus-bg-'.getmypid();
        mkdir(self::$dir.'/base/css/img', 0o777, true);
        // 20x10, a single colour.
        file_put_contents(self::$dir.'/base/a.png', self::png(20, 10));
        file_put_contents(self::$dir.'/base/css/img/b.png', self::png(8, 8));
        file_put_contents(self::$dir.'/base/css/s.css', 'div { background: url(img/b.png) no-repeat } :root { --x: url(img/b.png) } p { background-image: var(--x) }');
        file_put_contents(self::$dir.'/outside.png', self::png(8, 8));
    }

    public static function tearDownAfterClass(): void
    {
        foreach (['base/css/img/b.png', 'base/css/s.css', 'base/a.png', 'outside.png'] as $file) {
            unlink(self::$dir.'/'.$file);
        }
        foreach (['base/css/img', 'base/css', 'base', ''] as $folder) {
            rmdir(self::$dir.'/'.$folder);
        }
    }

    private static function png(int $width, int $height): string
    {
        $row = "\0".str_repeat("\xC0\x20\x20", $width);
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NN', $width, $height)."\x08\x02\0\0\0")
            .$chunk('IDAT', (string) gzcompress(str_repeat($row, $height))).$chunk('IEND', '');
    }

    private static function render(string $css, string $body = '<div></div>', ?Limits $limits = null, string $head = ''): PdfResult
    {
        $document = new Document("<html><head>$head<style>".self::PAGE." $css</style></head><body>$body</body></html>", self::$dir.'/base');
        $document->created(new \DateTimeImmutable('2026-01-01T00:00:00Z'));
        if ($limits !== null) {
            $document->limits($limits);
        }

        return $document->render();
    }

    /** @return list<string> the content streams that draw something */
    private static function streams(PdfResult $result): array
    {
        preg_match_all('/<<([^<>]*)>>\s*stream\r?\n(.*?)\r?\nendstream/s', $result->bytes(), $matches, PREG_SET_ORDER);
        $streams = [];
        foreach ($matches as [, $dictionary, $data]) {
            if (str_contains($dictionary, '/Subtype')) {
                continue;
            }
            $data = str_contains($dictionary, '/FlateDecode') ? (string) gzuncompress($data) : $data;
            if (preg_match('/\bre\b| Do\b/', $data) === 1) {
                $streams[] = $data;
            }
        }

        return $streams;
    }

    /** @return list<array{float, float, float, float}> width, height, x and y of each image drawn */
    private static function tiles(PdfResult $result): array
    {
        preg_match_all('/([\d.-]+) 0 0 ([\d.-]+) ([\d.-]+) ([\d.-]+) cm\s+\/Im\d+ Do/', implode("\n", self::streams($result)), $m, PREG_SET_ORDER);

        return array_map(static fn (array $t): array => [(float) $t[1], (float) $t[2], (float) $t[3], (float) $t[4]], $m);
    }

    /** @return list<string> "x y w h" of each clip */
    private static function clips(PdfResult $result): array
    {
        preg_match_all('/([\d.-]+ [\d.-]+ [\d.-]+ [\d.-]+) re\s+W n/', implode("\n", self::streams($result)), $m);

        return $m[1];
    }

    private static function images(PdfResult $result): int
    {
        return (int) preg_match_all('/\/Subtype\s*\/Image\b/', $result->bytes());
    }

    /**
     * The div is at (10, 10) on a 100px high page: its bottom is at y = 40px = 30pt.
     *
     * @return iterable<string, array{string, array{float, float, float, float}}> width, height, left, top in px
     */
    public static function geometry(): iterable
    {
        yield 'natural size' => ['', [20, 10, 10, 10]];
        // 100x50 area, 20x10 image: both scales are 5.
        yield 'cover, same ratio' => ['background-size: cover', [100, 50, 10, 10]];
        yield 'cover' => ['height: 80px; background-size: cover; background-position: center', [160, 80, -20, 10]];
        yield 'contain' => ['height: 80px; background-size: contain; background-position: center', [100, 50, 10, 25]];
        yield 'one length' => ['background-size: 40px', [40, 20, 10, 10]];
        yield 'two percentages' => ['background-size: 50% 100%', [50, 50, 10, 10]];
        yield 'auto height' => ['background-size: auto 20px', [40, 20, 10, 10]];
        // Percentages are of the free space: 80px across and 40px down.
        yield 'percentages' => ['background-position: 25% 75%', [20, 10, 30, 40]];
        yield 'lengths' => ['background-position: 3px 4px', [20, 10, 13, 14]];
        yield 'right bottom' => ['background-position: right bottom', [20, 10, 90, 50]];
        yield 'offsets from right and bottom' => ['background-position: right 6px bottom 2px', [20, 10, 84, 48]];
        yield 'bottom first' => ['background-position: bottom 2px center', [20, 10, 50, 48]];
        yield 'three values' => ['background-position: left 10% bottom', [20, 10, 18, 50]];
        yield 'keywords in either order' => ['background-position: top right', [20, 10, 90, 10]];
        // The padding box is inside the 5px border; the positioning area is 120x70.
        yield 'padding-box origin' => ['padding: 10px; border: 5px solid; background-position: right bottom', [20, 10, 115, 75]];
        yield 'border-box origin' => ['padding: 10px; border: 5px solid; background-origin: border-box', [20, 10, 10, 10]];
        yield 'content-box origin' => ['padding: 10px; border: 5px solid; background-origin: content-box', [20, 10, 25, 25]];
    }

    /** @param array{float, float, float, float} $expected */
    #[Test]
    #[DataProvider('geometry')]
    public function oneImageIsSizedAndPlaced(string $css, array $expected): void
    {
        $result = self::render("div { background-image: url(a.png); background-repeat: no-repeat; $css }");
        $tiles = self::tiles($result);

        self::assertSame([], $result->warnings());
        self::assertCount(1, $tiles);
        [$width, $height, $x, $y] = $tiles[0];
        [$w, $h, $left, $top] = $expected;
        self::assertEqualsWithDelta($w * 0.75, $width, 0.01);
        self::assertEqualsWithDelta($h * 0.75, $height, 0.01);
        self::assertEqualsWithDelta($left * 0.75, $x, 0.01);
        self::assertEqualsWithDelta((100 - $top - $h) * 0.75, $y, 0.01);
    }

    #[Test]
    public function imagesRepeatAlongTheirAxesAndAreClipped(): void
    {
        $all = self::render('div { background: url(a.png) }');
        self::assertCount(25, self::tiles($all));
        // x 10px, bottom edge 40px from the bottom, 100x50px.
        self::assertSame(['7.5 30 75 37.5'], self::clips($all));
        self::assertCount(5, self::tiles(self::render('div { background: url(a.png) repeat-x }')));
        self::assertCount(5, self::tiles(self::render('div { background: url(a.png) repeat-y }')));
        self::assertCount(5, self::tiles(self::render('div { background: url(a.png) repeat no-repeat }')));
        // Shifted by 5px, the tiles start a part of one to the left: six of them.
        self::assertCount(6, self::tiles(self::render('div { background: url(a.png) 5px 0 repeat-x }')));
    }

    #[Test]
    public function theClipBoxLimitsImageAndColour(): void
    {
        $result = self::render('div { padding: 10px; border: 5px solid transparent; background: url(a.png) red content-box }');

        self::assertSame(['18.75 18.75 75 37.5'], self::clips($result));
        self::assertStringContainsString('18.75 18.75 75 37.5 re', implode('', self::streams($result)));
        self::assertSame(['11.25 11.25 90 52.5'], self::clips(self::render('div { padding: 10px; border: 5px solid transparent; background: url(a.png); background-clip: padding-box }')));
    }

    #[Test]
    public function layersAreDrawnFromTheLastToTheFirst(): void
    {
        $tiles = self::tiles(self::render('div { background: url(a.png) no-repeat, url(css/img/b.png) no-repeat }'));

        self::assertSame([6.0, 15.0], array_column($tiles, 0));
    }

    #[Test]
    public function theBodyCoversEveryWholePage(): void
    {
        $result = self::render(
            'body { background: url(a.png) center / cover no-repeat } p { break-after: page; margin: 0 }',
            '<p>1</p><p>2</p><p>3</p>',
        );

        self::assertSame(3, $result->pageCount());
        // The 200x100px page has the image's ratio.
        self::assertSame(array_fill(0, 3, [150.0, 75.0, 0.0, 0.0]), self::tiles($result));
        self::assertSame(1, self::images($result));
    }

    #[Test]
    public function pageRulesCoverTheSheetAndCascade(): void
    {
        $css = '@page { background: url(a.png) no-repeat } @page :first { background-position: right bottom }'
            .' p { break-after: page; margin: 0 }';
        $result = self::render($css, '<p>1</p><p>2</p>');

        self::assertSame([[15.0, 7.5, 135.0, 0.0], [15.0, 7.5, 0.0, 67.5]], self::tiles($result));
        self::assertSame(1, self::images($result));
    }

    #[Test]
    public function aFirstPageImageStaysOnTheFirstPage(): void
    {
        $result = self::render('@page :first { background-image: url(a.png) } p { break-after: page; margin: 0 }', '<p>1</p><p>2</p>');

        self::assertCount(100, self::tiles($result));
        self::assertCount(1, self::clips($result));
    }

    #[Test]
    public function marginBoxesHaveBackgrounds(): void
    {
        $result = self::render('@page { @top-center { content: ""; width: 40px; background: url(a.png) no-repeat } }', '');

        self::assertSame([], $result->warnings());
        self::assertSame([[15.0, 7.5, 60.0, 67.5]], self::tiles($result));
    }

    #[Test]
    public function headerAndFooterDoNotRepeatTheirOwnBackgrounds(): void
    {
        $render = static function (?string $band): PdfResult {
            $document = (new Document('<style>'.self::PAGE.'</style><p>x</p>', self::$dir.'/base'))
                ->css('html { background: lime } body { background: url(a.png) lime no-repeat }')
                ->created(new \DateTimeImmutable('2026-01-01T00:00:00Z'));
            if ($band !== null) {
                $document->header($band)->footer($band);
            }

            return $document->render();
        };
        $plain = $render(null);
        $banded = $render('<style>html, body { height: 10px; width: 30px }</style>');

        self::assertSame(self::tiles($plain), self::tiles($banded));
        $lime = static fn (PdfResult $result): int => substr_count(implode('', self::streams($result)), '0 1 0 rg');
        self::assertSame($lime($plain), $lime($banded));
    }

    #[Test]
    public function elementsInsideAHeaderPaintTheirBackgrounds(): void
    {
        $document = new Document('<style>'.self::PAGE.'</style><p>x</p>', self::$dir.'/base');
        $result = $document->header('<div style="height: 10px; width: 20px; background: url(a.png) no-repeat"></div>')->render();

        self::assertCount(1, self::tiles($result));
    }

    #[Test]
    public function inlineBoxesAndImagesAndListItemsHaveBackgrounds(): void
    {
        $result = self::render(
            'span, li, img { background: url(a.png) no-repeat } img { padding: 5px }',
            '<span>x</span><ul><li>y</li></ul><img src="a.png">',
        );

        self::assertSame([], $result->warnings());
        // Three backgrounds and the image itself.
        self::assertCount(4, self::tiles($result));
    }

    #[Test]
    public function anInlineBoxCarriesItsImageOnToTheNextLine(): void
    {
        $result = self::render('p { width: 60px } span { background: url(a.png) repeat-x }', '<p><span>aaaaa aaaaa</span></p>');
        $clips = self::clips($result);
        $tiles = self::tiles($result);

        self::assertCount(2, $clips);
        // On the second line the tiles keep the phase they had where the first ended.
        [$x, , $width] = array_map('floatval', explode(' ', $clips[0]));
        $second = array_values(array_filter($tiles, static fn (array $t): bool => $t[3] !== $tiles[0][3]));
        self::assertEqualsWithDelta(fmod($x - $width + 1500, 15), fmod($second[0][2] + 1500, 15), 0.01);
    }

    #[Test]
    public function urlsStartFromTheStylesheetsFolder(): void
    {
        $result = self::render('', '<div></div><p>x</p>', head: '<link rel="stylesheet" href="css/s.css">');

        self::assertSame([], $result->warnings());
        self::assertSame(1, self::images($result));
        self::assertGreaterThan(1, count(self::tiles($result)));
    }

    #[Test]
    public function dataUrlsAreLoaded(): void
    {
        $data = 'data:image/png;base64,'.base64_encode(self::png(5, 5));
        $result = self::render("div { background: url(\"$data\") no-repeat }");

        self::assertSame([], $result->warnings());
        self::assertSame(1, self::images($result));
    }

    #[Test]
    public function missingAndOutsideFilesAreRefused(): void
    {
        foreach (['missing.png', '../outside.png', self::$dir.'/outside.png'] as $url) {
            $result = self::render("div { background: url('$url') lime }");

            self::assertSame(0, self::images($result), $url);
            self::assertCount(1, $result->warnings(), $url);
            self::assertStringContainsString('0 1 0 rg', implode('', self::streams($result)), $url);
        }
    }

    #[Test]
    public function unsupportedImagesWarnAndKeepTheColour(): void
    {
        $result = self::render('div { background: linear-gradient(red, blue) fixed lime; background-repeat: space }');

        self::assertCount(3, $result->warnings());
        self::assertStringContainsString('0 1 0 rg', implode('', self::streams($result)));
        self::assertCount(0, self::tiles($result));
    }

    #[Test]
    public function tooManyTilesAreStretchedInstead(): void
    {
        $tiny = 'div { background: url(a.png); background-size: 0.001px 0.001px }';
        $result = self::render($tiny);

        self::assertStringContainsString('maxBackgroundTiles', implode(' ', $result->warnings()));
        self::assertCount(1, self::tiles($result));
        self::assertLessThan(20_000, strlen($result->bytes()));

        // 5 tiles across each div; the third div no longer fits the total.
        $result = self::render(
            'div { height: 10px; background: url(a.png) repeat-x }',
            '<div></div><div></div><div></div>',
            new Limits(maxTotalBackgroundTiles: 12),
        );
        self::assertStringContainsString('maxTotalBackgroundTiles', implode(' ', $result->warnings()));
        self::assertCount(11, self::tiles($result));
    }

    #[Test]
    public function theOutputIsDeterministic(): void
    {
        $css = 'body { background: url(a.png) } div { background: url(css/img/b.png) center red }';

        self::assertSame(self::render($css)->bytes(), self::render($css)->bytes());
    }

    #[Test]
    public function manyLayersCostLittleAndKeepTheColour(): void
    {
        $start = microtime(true);
        $result = self::render('div{height:10px;background:'.str_repeat('none,', 30_000).'#ff0000}');

        self::assertLessThan(5.0, microtime(true) - $start);
        self::assertSame(['Only the first 8 background layers are drawn'], $result->warnings());
        self::assertMatchesRegularExpression('/\b1 0 0 rg\b/', implode("\n", self::streams($result)));
    }
}
