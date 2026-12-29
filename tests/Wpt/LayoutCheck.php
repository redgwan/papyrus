<?php

declare(strict_types=1);

namespace Papyrus\Tests\Wpt;

use Dom\Element;
use Dom\HTMLDocument;
use Papyrus\Asset\AssetLoader;
use Papyrus\Css\Cascade;
use Papyrus\Css\MediaContext;
use Papyrus\Css\Parser;
use Papyrus\Css\StyleSheet;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Html\BoxBuilder;
use Papyrus\Html\FontFaces;
use Papyrus\Html\HtmlLoader;
use Papyrus\Layout\BlockLayout;
use Papyrus\Layout\Constraints;
use Papyrus\Layout\Fragment;
use Papyrus\Layout\LineBuilder;
use Papyrus\Layout\TableModels;
use Papyrus\Limits;
use Papyrus\Paged\LineCache;
use Papyrus\Pdf\PhpPdfFont;
use Papyrus\Text\FontBudget;
use Papyrus\Text\FontRegistry;

/**
 * What check-layout-th.js does, without a browser: the elements the test names are laid out
 * and their sizes compared with the data-expected-* attributes. An element is found in the
 * layout by a background colour given to it for the purpose, which moves nothing.
 */
final class LayoutCheck
{
    private const array CHECKED = [
        'data-expected-width', 'data-expected-height', 'data-offset-x', 'data-offset-y',
        'data-expected-client-width', 'data-expected-client-height',
    ];

    private const float TOLERANCE = 0.5;

    public function __construct(private readonly float $width, private readonly float $height)
    {
    }

    /** @param list<string> $selectors */
    public function run(Source $source, array $selectors, ?string $ahem): Result
    {
        $document = HTMLDocument::createFromString($source->document(), LIBXML_NOERROR, 'UTF-8');
        /** @var list<array<string, string>> $expected */
        $expected = [];
        foreach ($selectors as $selector) {
            foreach ($document->querySelectorAll($selector) as $node) {
                foreach ([$node, ...iterator_to_array($node->querySelectorAll('*'), false)] as $element) {
                    $values = $this->expectations($element);
                    if (is_string($values)) {
                        return new Result(Outcome::Unsupported, "cannot check $values");
                    }
                    if ($values === [] || $element->hasAttribute('data-wpt')) {
                        continue;
                    }
                    $element->setAttribute('data-wpt', '');
                    $number = count($expected);
                    $element->setAttribute('style', rtrim((string) $element->getAttribute('style'), "; \n")
                        .sprintf('; background-color: rgb(1, %d, %d) !important', intdiv($number, 256), $number % 256));
                    $expected[] = $values;
                }
            }
        }
        if ($expected === []) {
            return new Result(Outcome::Unsupported, 'states no sizes');
        }

        $warnings = new Warnings();
        $found = $this->layout($document->saveHtml(), $source->root, $ahem, $warnings);
        if ($warnings->all() !== []) {
            return new Result(Outcome::Unsupported, $warnings->all()[0]);
        }
        if ($found === null) {
            return new Result(Outcome::Unsupported, 'does not fit one page');
        }
        foreach ($expected as $number => $values) {
            if (! isset($found[$number])) {
                return new Result(Outcome::Unsupported, 'an element to check has no box of its own');
            }
            foreach ($values as $name => $value) {
                $actual = $found[$number][$name];
                if (abs($actual - (float) $value) > self::TOLERANCE) {
                    return new Result(Outcome::Fail, sprintf('element %d: %s is %.2f, not %s', $number + 1, $name, $actual, $value));
                }
            }
        }

        return new Result(Outcome::Pass);
    }

    /** @return array<string, string>|string The values to check, or the attribute that cannot be */
    private function expectations(Element $element): array|string
    {
        $values = [];
        foreach ($element->attributes as $attribute) {
            $name = $attribute->name;
            if (preg_match('/^data-(expected|offset|total)-/', $name) !== 1) {
                continue;
            }
            if (! in_array($name, self::CHECKED, true) || ! is_numeric($attribute->value)) {
                return $name;
            }
            $values[$name] = $attribute->value;
        }

        return $values;
    }

    /** @return array<int, array<string, float>>|null Sizes by element number; null if it takes pages */
    private function layout(string $html, string $root, ?string $ahem, Warnings $warnings): ?array
    {
        $limits = new Limits(maxSeconds: 20);
        $budget = new FontBudget();
        $fonts = new FontRegistry($warnings, static fn (string $source, bool $isBytes): PhpPdfFont => PhpPdfFont::load($source, $isBytes, $budget));
        if ($ahem !== null) {
            $fonts->addFile('Ahem', $ahem, 400, false);
        }
        $assets = new AssetLoader($root, $limits, $warnings);
        $media = new MediaContext($this->width, $this->height);
        $ua = new StyleSheet();
        (new Parser($warnings, $limits, $media))->parse((string) file_get_contents(dirname(__DIR__, 2).'/resources/ua.css'), $ua);
        $doc = (new HtmlLoader($assets, $warnings, $limits, $media))->load($html);
        (new FontFaces($doc->styles, $assets, $fonts, $warnings, $limits))->register();
        $cascade = new Cascade($doc->document, $ua, $doc->styles, $warnings, $this->width, $this->height, $limits);
        $box = (new BoxBuilder($assets, $warnings, $limits))->build($doc->document, $cascade);

        $lines = new LineCache(new LineBuilder($fonts));
        /** @var \WeakMap<\Papyrus\Layout\Box, array{float, int}> $solid */
        $solid = new \WeakMap();
        $layout = new BlockLayout($lines, $solid, new TableModels($lines, $limits, $warnings));
        $fragment = $layout->layoutRoot($box, new Constraints($this->width, $this->height, true), null);
        if ($fragment->breakToken !== null) {
            return null;
        }

        $found = [];
        $rootLeft = $box->style->marginLeft?->resolve($this->width) ?? 0.0;
        /** @var list<array{Fragment, float, float, float, float, float}> $stack fragment, position, container width, origin of offsets */
        $stack = [[$fragment, $rootLeft, $fragment->y, $this->width, 0.0, 0.0]];
        while (($entry = array_pop($stack)) !== null) {
            [$part, $x, $y, $container, $originX, $originY] = $entry;
            $style = $part->box->style;
            $color = $style->backgroundColor;
            if ($color->alpha >= 1 && (int) round($color->red * 255) === 1) {
                $number = (int) round($color->green * 255) * 256 + (int) round($color->blue * 255);
                $found[$number] ??= [
                    'data-expected-width' => $part->width,
                    'data-expected-height' => $part->height,
                    'data-offset-x' => $x - $originX,
                    'data-offset-y' => $y - $originY,
                    'data-expected-client-width' => $part->width - $style->borderLeftWidth - $style->borderRightWidth,
                    'data-expected-client-height' => $part->height - $style->borderTopWidth - $style->borderBottomWidth,
                ];
            }
            // Inside a table or a cell, offsets count from its padding edge; else from the page.
            if ($style->display === 'table' || $style->display === 'table-cell') {
                [$originX, $originY] = [$x + $style->borderLeftWidth, $y + $style->borderTopWidth];
            }
            $inner = max(0.0, $part->width - $style->borderLeftWidth - $style->borderRightWidth
                - $style->paddingLeft->resolve($container) - $style->paddingRight->resolve($container));
            foreach ($part->children as $child) {
                $stack[] = [$child, $x + $child->x, $y + $child->y, $inner, $originX, $originY];
            }
        }

        return $found;
    }
}
