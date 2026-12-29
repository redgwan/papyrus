<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Pdf;

use Papyrus\Pdf\Engine\Font\Ttf\CffSubsetter;
use Papyrus\Pdf\Engine\Font\Ttf\TtfFile;
use Papyrus\Pdf\FontCollection;
use Papyrus\Pdf\FontGuard;
use Papyrus\Pdf\PhpPdfFont;
use Papyrus\PapyrusException;
use Papyrus\Text\FontBudget;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Collections and CFF outlines, well formed and hostile. */
final class FontCollectionTest extends TestCase
{
    public function testEachFaceIsAFontOfItsOwn(): void
    {
        $bytes = self::fixture('NotoSansCJK-sample.ttc');

        foreach ([0, 1] as $face) {
            FontGuard::check(FontCollection::extract($bytes, $face));
        }
        self::assertSame(
            'NotoSansCJKjp-Regular',
            (new TtfFile(FontCollection::extract($bytes, 'NotoSansCJKjp-Regular')))->postScriptName(),
        );
        self::assertSame(FontCollection::extract($bytes, 1), FontCollection::extract($bytes, 'NotoSansCJKsc-Regular'));
    }

    /** @return iterable<string, array{string, int|string, string}> */
    public static function hostile(): iterable
    {
        $header = 'ttcf'.pack('NN', 0x00010000, 1);
        $directory = "OTTO".pack('nnnn', 100, 0, 0, 0);
        yield 'no such face' => [self::fixture('NotoSansCJK-sample.ttc'), 2, 'no face 2'];
        yield 'no such name' => [self::fixture('NotoSansCJK-sample.ttc'), 'Nothing', 'no face named'];
        yield 'not a collection' => ['OTTO', 0, 'not a font collection'];
        yield 'billions of faces' => ['ttcf'.pack('NN', 0x00010000, 0xFFFFFFFF), 0, 'number of faces'];
        yield 'directory outside the file' => [$header.pack('N', 1 << 30), 0, 'out of bounds'];
        $record = 'abcd'.pack('NNN', 0, 0, 1500);
        yield 'tables that share the file' => [$header.pack('N', 16).$directory.str_repeat($record, 100), 0, 'overlap'];
        yield 'table outside the file' => [$header.pack('N', 16).$directory.str_repeat('abcd'.pack('NNN', 0, 1 << 30, 4), 100), 0, 'out of bounds'];
    }

    #[DataProvider('hostile')]
    public function testHostileCollectionIsRefused(string $bytes, int|string $face, string $problem): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($problem);

        FontCollection::extract($bytes, $face);
    }

    public function testFacesOfOneDocumentShareAByteBudget(): void
    {
        $file = dirname(__DIR__, 2).'/fixtures/cjk/NotoSansCJK-sample.ttc';
        $budget = new FontBudget;
        PhpPdfFont::load($file, false, $budget, 0);
        self::assertLessThan((new FontBudget)->faceBytes, $budget->faceBytes);

        $budget->faceBytes = 100;
        $this->expectException(PapyrusException::class);
        PhpPdfFont::load($file, false, $budget, 1);
    }

    /** @return iterable<string, array{string}> */
    public static function damaged(): iterable
    {
        yield 'CID-keyed' => ['NotoSansCJKsc-sample.otf'];
        yield 'name-keyed' => ['Inter-sample.otf'];
        yield 'collection' => ['NotoSansCJK-sample.ttc'];
    }

    #[DataProvider('damaged')]
    public function testDamagedFilesEndInAnExceptionOrAResult(string $file): void
    {
        $bytes = self::fixture($file);
        mt_srand(42);
        $refused = 0;
        for ($round = 0; $round < 3000; $round++) {
            $damaged = $bytes;
            for ($i = mt_rand(1, 4); $i > 0; $i--) {
                $at = mt_rand(0, strlen($bytes) - 4);
                $damaged = substr_replace($damaged, mt_rand(0, 1) === 0 ? pack('N', mt_rand(0, 0x7FFFFFFF)) : chr(mt_rand(0, 255)), $at, mt_rand(0, 1) === 0 ? 1 : 4);
            }
            if ($round % 10 === 0) {
                $damaged = substr($damaged, 0, mt_rand(0, strlen($damaged)));
            }
            try {
                $font = str_starts_with($damaged, 'ttcf') ? FontCollection::extract($damaged, $round % 2) : $damaged;
                FontGuard::check($font);
                // What the guard accepts must not fail in any other way.
                $ttf = new TtfFile($font);
                if ($ttf->isCff()) {
                    (new CffSubsetter)->subset($ttf, range(1, $ttf->numGlyphs() - 1));
                }
            } catch (\RuntimeException|\OutOfBoundsException|\InvalidArgumentException) {
                $refused++;
            }
        }
        self::assertGreaterThan(100, $refused);
    }

    private static function fixture(string $file): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/fixtures/cjk/'.$file);
    }
}
