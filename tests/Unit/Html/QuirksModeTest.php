<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Html;

use Dom\HTMLDocument;
use Papyrus\Html\QuirksMode;
use Papyrus\Papyrus;
use Papyrus\Tests\EndToEnd\PdfInspector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class QuirksModeTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function doctypes(): iterable
    {
        yield 'none' => ['', true];
        yield 'HTML 5' => ['<!doctype html>', false];
        yield 'HTML 5, legacy' => ['<!DOCTYPE html SYSTEM "about:legacy-compat">', false];
        yield 'another name' => ['<!DOCTYPE svg>', true];
        yield 'HTML 4.01 strict' => ['<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">', false];
        yield 'HTML 4.01 transitional' => ['<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01 Transitional//EN" "http://www.w3.org/TR/html4/loose.dtd">', false];
        yield 'HTML 4.01 transitional, no address' => ['<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01 Transitional//EN">', true];
        yield 'XHTML 1.0 transitional, as in e-mail' => ['<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">', false];
        yield 'HTML 4.0 transitional' => ['<!DOCTYPE HTML PUBLIC "-//w3c//dtd html 4.0 transitional//en" "http://www.w3.org/TR/REC-html40/loose.dtd">', true];
        yield 'HTML 3.2' => ['<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 3.2 Final//EN">', true];
        yield 'HTML 2' => ['<!DOCTYPE HTML PUBLIC "-//IETF//DTD HTML 2.0//EN">', true];
    }

    #[Test]
    #[DataProvider('doctypes')]
    public function the_doctype_decides(string $doctype, bool $expected): void
    {
        self::assertSame($expected, QuirksMode::of(HTMLDocument::createFromString("$doctype<p>a</p>", LIBXML_NOERROR)));
    }

    #[Test]
    public function text_align_goes_into_tables_only_without_quirks(): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
        $table = '<div style="text-align:right"><table width="300" cellspacing="0" cellpadding="0"><tr><td>WORD</td></tr></table></div>';
        $left = static function (string $doctype) use ($table): array {
            $bytes = Papyrus::html("$doctype<style>@page { size: 400px 300px; margin: 50px } body { margin: 0 }</style>".$table.str_replace('WORD', 'own', str_replace('<table', '<table style="text-align:inherit"', $table)))
                ->header(str_replace('WORD', 'head', $table))->tableOfContents()->render()->bytes();
            $words = [];
            foreach (PdfInspector::pages($bytes) as $page) {
                foreach ($page['words'] as $word) {
                    $words[$word['text']] = $word['x0'] < 40;
                }
            }

            return array_intersect_key($words, ['WORD' => 1, 'own' => 1, 'head' => 1]);
        };

        self::assertEquals(['WORD' => false, 'own' => false, 'head' => false], $left('<!DOCTYPE html>'));
        self::assertEquals(['WORD' => true, 'own' => false, 'head' => true], $left(''));
    }
}
