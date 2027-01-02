<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use Papyrus\PdfResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Whole documents through the public API, checked against their own source. */
final class FixtureTest extends TestCase
{
    /** @var array<string, PdfResult> */
    private static array $results = [];

    /** @return iterable<string, array{string}> */
    public static function fixtures(): iterable
    {
        foreach (array_keys(Fixtures::ALL) as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('fixtures')]
    public function testRendersWithoutWarningsOnTheExpectedPages(string $name): void
    {
        $result = self::rendered($name);

        self::assertSame([], $result->warnings());
        self::assertSame(Fixtures::ALL[$name][0], $result->pageCount());
        self::assertStringStartsWith('%PDF-', $result->bytes());
        self::assertCount($result->pageCount(), PdfInspector::contents($result->bytes()));
    }

    #[DataProvider('fixtures')]
    public function testBodyTextIsTheSourceTextInOrder(string $name): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
        [, $top, $bottom] = Fixtures::ALL[$name];
        $words = [];
        foreach (PdfInspector::pages(self::rendered($name)->bytes()) as $page) {
            foreach ($page['words'] as $word) {
                // Headers and footers live in the margins; list numbers are not in the source.
                $middle = ($word['y0'] + $word['y1']) / 2;
                if ($middle > $top * 72 / 25.4 && $middle < $page['height'] - $bottom * 72 / 25.4
                    && preg_match('/^\d{1,2}\.$/', $word['text']) !== 1) {
                    $words[] = $word['text'];
                }
            }
        }

        $document = HTMLDocument::createFromFile(Fixtures::DIRECTORY."/$name.html", LIBXML_NOERROR);
        self::assertNotNull($document->body);
        self::assertSame(self::words(self::text($document->body)), self::words(implode(' ', $words)));
    }

    #[DataProvider('fixtures')]
    public function testLinksAndBookmarksAreThoseOfTheSource(string $name): void
    {
        $bytes = self::rendered($name)->bytes();
        $document = HTMLDocument::createFromFile(Fixtures::DIRECTORY."/$name.html", LIBXML_NOERROR);
        $uris = $targets = $titles = [];
        foreach ($document->querySelectorAll('a[href]') as $link) {
            $href = (string) $link->getAttribute('href');
            if (str_starts_with($href, '#')) {
                $targets[] = $href === '#' ? '#top' : substr($href, 1);
            } else {
                $uris[] = $href;
            }
        }
        foreach ($document->querySelectorAll('h1, h2, h3, h4, h5, h6') as $heading) {
            $titles[] = implode(' ', self::words(self::text($heading), false));
        }

        $links = PdfInspector::links($bytes);
        // A link that wraps has one annotation per line.
        self::assertSame(self::sorted($uris), self::sorted($links['uris']));
        self::assertSame(self::sorted($targets), self::sorted($links['targets']));
        self::assertSame([], array_values(array_diff($targets, PdfInspector::destinations($bytes))));
        self::assertSame($titles, PdfInspector::outline($bytes));
    }

    #[DataProvider('fixtures')]
    public function testQpdfAcceptsTheFile(string $name): void
    {
        if (! PdfInspector::has('qpdf')) {
            self::markTestSkipped('qpdf is not installed');
        }
        self::assertSame('', PdfInspector::check(self::rendered($name)->bytes()));
    }

    public function testOutputIsTheSameOnEveryRenderAndInAnyOrder(): void
    {
        $first = [];
        foreach (array_keys(Fixtures::ALL) as $name) {
            $first[$name] = hash('sha256', self::rendered($name)->bytes());
        }
        foreach (array_reverse(array_keys(Fixtures::ALL)) as $name) {
            $document = Fixtures::document($name);
            self::assertSame($first[$name], hash('sha256', $document->render()->bytes()), "$name, rendered in reverse order");
            self::assertSame($first[$name], hash('sha256', $document->render()->bytes()), "$name, same Document again");
        }
    }

    private static function rendered(string $name): PdfResult
    {
        return self::$results[$name] ??= Fixtures::document($name)->render();
    }

    /** The text a reader sees. data-expect gives it where CSS changes what the source says. */
    private static function text(Node $node): string
    {
        if ($node instanceof Text) {
            return $node->data;
        }
        if (! $node instanceof Element) {
            return '';
        }
        $expected = $node->getAttribute('data-expect');
        if ($expected !== null) {
            return " $expected ";
        }
        $text = '';
        foreach ($node->childNodes as $child) {
            $text .= self::text($child);
        }
        $inline = in_array($node->localName, ['a', 'b', 'em', 'i', 'span', 'strong'], true);

        return $inline ? $text : " $text ";
    }

    /** @return list<string> split after hyphens too, where a line may break */
    private static function words(string $text, bool $hyphens = true): array
    {
        return preg_split($hyphens ? '/\s+|(?<=-)/u' : '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private static function sorted(array $values): array
    {
        $values = array_values(array_unique($values));
        sort($values);

        return $values;
    }
}
