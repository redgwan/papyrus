<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Html;

use Papyrus\Asset\AssetLoader;
use Papyrus\Css\StyleRule;
use Papyrus\Html\HtmlLoader;
use Papyrus\Html\LoadedDocument;
use Papyrus\Limits;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class HtmlLoaderTest extends HtmlTestCase
{
    /** @param list<string> $css */
    private function load(string $html, ?string $baseDir = null, array $css = []): LoadedDocument
    {
        return (new HtmlLoader(new AssetLoader($baseDir, new Limits(), $this->warnings), $this->warnings))->load($html, $css);
    }

    /** @return list<string> selectors of the collected rules, without the built-in ones */
    private static function selectors(LoadedDocument $loaded): array
    {
        $rules = array_filter($loaded->styles->rules, static fn (StyleRule $rule): bool => $rule->layer !== 'papyrus-hints');

        return array_values(array_map(static fn (StyleRule $rule): string => $rule->selector, $rules));
    }

    #[Test]
    public function metadata(): void
    {
        $loaded = $this->load('<html lang="el"><head><title> A  title </title><meta name="Author" content="Me">'
            .'<meta name=description content=D><meta name=keywords content="a, b"></head></html>');

        self::assertSame(['A title', 'el', 'Me', 'D', 'a, b'], [$loaded->title, $loaded->language, $loaded->author, $loaded->description, $loaded->keywords]);
    }

    #[Test]
    #[DataProvider('encodings')]
    public function encodings_are_read(string $html): void
    {
        self::assertSame('é', $this->load($html)->document->body?->textContent);
    }

    /** @return iterable<string, array{string}> */
    public static function encodings(): iterable
    {
        yield 'plain' => ['é'];
        yield 'UTF-8 mark' => ["\xEF\xBB\xBFé"];
        yield 'UTF-16LE' => ["\xFF\xFE".mb_convert_encoding('<p>é', 'UTF-16LE', 'UTF-8')];
        yield 'UTF-16BE' => ["\xFE\xFF".mb_convert_encoding('é', 'UTF-16BE', 'UTF-8')];
        yield 'declared otherwise' => ['<meta charset="iso-8859-1">é'];
    }

    #[Test]
    public function invalid_bytes_are_replaced_and_empty_input_works(): void
    {
        self::assertSame("a\u{FFFD}b", $this->load("a\xFFb")->document->body?->textContent);
        self::assertNotNull($this->load('')->document->body);
        self::assertSame([], $this->warnings->all());
    }

    #[Test]
    public function stylesheets_are_collected_in_document_order(): void
    {
        $directory = sys_get_temp_dir().'/papyrus-html-'.bin2hex(random_bytes(6));
        mkdir($directory.'/css', 0o700, true);
        file_put_contents($directory.'/css/a.css', 'linked {color:red} @font-face {font-family:x; src:url(x.ttf)}');
        try {
            $loaded = $this->load(
                '<style>first {color:red}</style><link rel="Stylesheet" href="css/a.css?v=1">'
                .'<link rel="alternate stylesheet" href="css/a.css"><link rel=stylesheet href="css/a.css" media=screen>'
                .'<link rel=stylesheet href="https://x.test/a.css"><style media="screen">screen {color:red}</style>'
                .'<style type="text/less">less {color:red}</style><body><style media="print, screen">last {color:red}</style>',
                $directory,
                ['extra {color:red}'],
            );
        } finally {
            unlink($directory.'/css/a.css');
            rmdir($directory.'/css');
            rmdir($directory);
        }

        self::assertSame(['first', 'linked', 'last', 'extra'], self::selectors($loaded));
        self::assertSame('css', $loaded->styles->fontFaces[0]['directory']);
        self::assertCount(1, $this->warnings->all());
    }
}
