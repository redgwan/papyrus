<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Html;

use Papyrus\Asset\AssetLoader;
use Papyrus\Css\Cascade;
use Papyrus\Css\Parser;
use Papyrus\Css\StyleSheet;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Html\BoxBuilder;
use Papyrus\Html\HtmlLoader;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Limits;
use PHPUnit\Framework\TestCase;

abstract class HtmlTestCase extends TestCase
{
    /** A 1x1 PNG */
    protected const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    protected Warnings $warnings;

    protected function setUp(): void
    {
        $this->warnings = new Warnings();
    }

    protected function build(string $html, ?string $baseDir = null, ?string $baseUrl = null, Limits $limits = new Limits()): Box
    {
        $assets = new AssetLoader($baseDir, $limits, $this->warnings);
        $loaded = (new HtmlLoader($assets, $this->warnings, $limits))->load($html);
        $agent = new StyleSheet();
        (new Parser($this->warnings))->parse((string) file_get_contents(__DIR__.'/../../../resources/ua.css'), $agent);
        $cascade = new Cascade($loaded->document, $agent, $loaded->styles, $this->warnings, 600, 800);

        return (new BoxBuilder($assets, $this->warnings, $limits, $baseUrl))->build($loaded->document, $cascade);
    }

    protected function body(string $html, ?string $baseDir = null, ?string $baseUrl = null): Box
    {
        $root = $this->build($html, $baseDir, $baseUrl);
        self::assertNotEmpty($root->children);

        return $root->children[0];
    }

    protected static function image(string $attributes = ''): string
    {
        return '<img src="data:image/png;base64,'.self::PNG.'" '.$attributes.'>';
    }

    /** A compact picture of a tree, such as "block[inline['a'] br]" */
    protected static function tree(Box $box): string
    {
        $head = match ($box->kind) {
            BoxKind::Text => "'{$box->text}'",
            BoxKind::Block => 'block',
            BoxKind::Inline => 'inline',
            BoxKind::Image => 'image',
            BoxKind::LineBreak => 'br',
            BoxKind::Float => 'float',
            BoxKind::Atomic => 'atomic',
            BoxKind::Positioned => 'positioned',
        };
        $children = implode(' ', array_map(self::tree(...), $box->children));

        return $head.($children === '' ? '' : "[$children]");
    }

    /** @return list<Box> every box, in document order */
    protected static function all(Box $box): array
    {
        $found = [$box];
        foreach ($box->children as $child) {
            array_push($found, ...self::all($child));
        }

        return $found;
    }

    /** The box holding the text */
    protected static function parentOf(Box $root, string $text): Box
    {
        foreach (self::all($root) as $box) {
            foreach ($box->children as $child) {
                if ($child->text === $text) {
                    return $box;
                }
            }
        }
        self::fail("No text \"$text\"");
    }

    /** @return list<?string> */
    protected static function markers(Box $root): array
    {
        $markers = [];
        foreach (self::all($root) as $box) {
            if ($box->style->display === 'list-item' && $box->kind === BoxKind::Block) {
                $markers[] = $box->marker;
            }
        }

        return $markers;
    }
}
