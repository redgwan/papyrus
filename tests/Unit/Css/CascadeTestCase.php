<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Css;

use Dom\Element;
use Dom\HTMLDocument;
use Papyrus\Css\Cascade;
use Papyrus\Css\Parser;
use Papyrus\Css\StyleSheet;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Style\ComputedStyle;
use PHPUnit\Framework\TestCase;

abstract class CascadeTestCase extends TestCase
{
    final protected Warnings $warnings;

    final protected HTMLDocument $document;

    final protected Cascade $cascade;

    /** PHPUnit keeps test objects alive, so documents must be let go of by hand. */
    protected function tearDown(): void
    {
        unset($this->cascade, $this->document, $this->warnings);
    }

    protected function load(string $body, string $css = '', string $userAgent = ''): void
    {
        $this->warnings = new Warnings();
        $this->document = HTMLDocument::createFromString("<!DOCTYPE html><html><body>$body</body></html>", LIBXML_NOERROR, 'UTF-8');
        $parser = new Parser($this->warnings);
        $agent = new StyleSheet();
        $parser->parse($userAgent, $agent);
        $author = new StyleSheet();
        $parser->parse($css, $author);
        $this->cascade = new Cascade($this->document, $agent, $author, $this->warnings, 600, 800);
    }

    protected function element(string $selector): Element
    {
        $element = $this->document->querySelector($selector);
        self::assertNotNull($element, $selector);

        return $element;
    }

    /** The style of an element, computing its ancestors first. */
    protected function style(string $selector): ComputedStyle
    {
        return $this->styleOf($this->element($selector));
    }

    private function styleOf(Element $element): ComputedStyle
    {
        $parent = $element->parentElement;

        return $this->cascade->style($element, $parent === null ? null : $this->styleOf($parent));
    }
}
