<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Dom\Element;
use Dom\HTMLDocument;
use Papyrus\Asset\AssetLoader;
use Papyrus\Css\MediaContext;
use Papyrus\Css\MediaQuery;
use Papyrus\Css\Parser;
use Papyrus\Css\StyleSheet;
use Papyrus\Css\Tokenizer;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\PapyrusException;

/** Parses an HTML string and gathers its author CSS. Nothing is ever fetched from the network. */
final class HtmlLoader
{
    private const int MAX_HINT_RULES = 500;

    private const array FONT_SIZES = [1 => 10, 13, 16, 18, 24, 32, 48];

    public function __construct(
        private readonly AssetLoader $assets,
        private readonly Warnings $warnings,
        private readonly Limits $limits = new Limits(),
        private readonly MediaContext $media = new MediaContext(),
    ) {
    }

    /**
     * @param  string  $html  UTF-8, or UTF-16 with a byte order mark
     * @param  list<string>  $css  applied after the document's own stylesheets
     */
    public function load(string $html, array $css = []): LoadedDocument
    {
        $html = $this->decode($html);
        MarkupGuard::check($html, $this->limits);
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $this->checkLimits($document);

        $parser = new Parser($this->warnings, $this->limits, $this->media);
        $sheet = new StyleSheet();
        // Presentational attributes go in the first layer, which every other author rule beats.
        $parser->parse("@layer papyrus-hints {\n".$this->hints($document).'}', $sheet);
        foreach ($document->querySelectorAll('style, link') as $element) {
            $this->stylesheet($element, $parser, $sheet);
        }
        foreach ($css as $extra) {
            $parser->parse($this->decode($extra), $sheet);
        }

        $meta = [];
        foreach ($document->querySelectorAll('meta[name][content]') as $element) {
            $value = trim((string) $element->getAttribute('content'));
            if ($value !== '') {
                $meta[strtolower((string) $element->getAttribute('name'))] ??= $value;
            }
        }

        return new LoadedDocument(
            $document,
            $sheet,
            $document->title,
            trim($document->documentElement?->getAttribute('lang') ?? ''),
            $meta['author'] ?? '',
            $meta['description'] ?? '',
            $meta['keywords'] ?? '',
        );
    }

    /** Honours a byte order mark. Invalid UTF-8 is left for the parsers to replace. */
    private function decode(string $text): string
    {
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            return substr($text, 3);
        }
        $encoding = match (substr($text, 0, 2)) {
            "\xFF\xFE" => 'UTF-16LE',
            "\xFE\xFF" => 'UTF-16BE',
            default => null,
        };

        return $encoding === null ? $text : mb_convert_encoding(substr($text, 2), 'UTF-8', $encoding);
    }

    private function checkLimits(HTMLDocument $document): void
    {
        $count = 0;
        $depth = 1;
        $element = $document->documentElement;
        while ($element !== null) {
            if (++$count > $this->limits->maxElements) {
                throw new PapyrusException("The document has more than {$this->limits->maxElements} elements.");
            }
            if ($depth > $this->limits->maxDepth) {
                throw new PapyrusException("The document is nested more than {$this->limits->maxDepth} elements deep.");
            }
            if ($element->firstElementChild !== null) {
                $element = $element->firstElementChild;
                $depth++;

                continue;
            }
            while ($element !== null && $element->nextElementSibling === null) {
                $element = $element->parentElement;
                $depth--;
            }
            $element = $element?->nextElementSibling;
        }
    }

    private function stylesheet(Element $element, Parser $parser, StyleSheet $sheet): void
    {
        $type = strtolower(trim($element->getAttribute('type') ?? ''));
        if ($type !== '' && $type !== 'text/css') {
            return;
        }
        $isLink = $element->localName === 'link';
        $href = trim($element->getAttribute('href') ?? '');
        if ($isLink) {
            $rel = preg_split('/\s+/', strtolower($element->getAttribute('rel') ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if ($href === '' || $element->hasAttribute('disabled')
                || ! in_array('stylesheet', $rel, true) || in_array('alternate', $rel, true)) {
                return;
            }
        }
        $media = Parser::trim(Tokenizer::tokenize($element->getAttribute('media') ?? ''));
        if (! MediaQuery::matches($media, $this->warnings)) {
            return;
        }
        if (! $isLink) {
            $parser->parse($element->textContent ?? '', $sheet);

            return;
        }
        $css = $this->assets->read($href);
        if ($css !== null) {
            $parser->parse($this->decode($css), $sheet, $this->assets->directoryOf($href));
        }
    }

    /** CSS for noscript, which shows because scripts never run, and for old presentational attributes. */
    private function hints(HTMLDocument $document): string
    {
        $rules = ['noscript:not([hidden]) { display: inline }' => true];
        foreach ($document->querySelectorAll('[align], [bgcolor], font') as $element) {
            foreach ($this->rulesFor($element) as $rule) {
                $rules[$rule] = true;
            }
            if (count($rules) > self::MAX_HINT_RULES) {
                $this->warnings->add('Ignored some presentational attributes: too many different values');

                break;
            }
        }

        return implode("\n", array_keys($rules))."\n";
    }

    /** @return list<string> */
    private function rulesFor(Element $element): array
    {
        $rules = [];
        // Only values that cannot end a string or a declaration are copied into CSS.
        $value = static function (string $name) use ($element): ?string {
            $value = $element->getAttribute($name) ?? '';

            return preg_match('/^[A-Za-z0-9#+\-_,\' ]{1,100}$/D', $value) === 1 ? $value : null;
        };
        $align = strtolower($element->getAttribute('align') ?? '');
        if (in_array($align, ['left', 'right', 'center', 'justify'], true)) {
            $rules[] = ":is(p, div, h1, h2, h3, h4, h5, h6, caption, thead, tbody, tfoot, tr, td, th)[align=\"$align\" i] { text-align: $align }";
        }
        $background = $value('bgcolor');
        if ($background !== null && ($color = $this->color($background)) !== null) {
            $rules[] = ":is(body, div, table, thead, tbody, tfoot, tr, td, th)[bgcolor=\"$background\"] { background-color: $color }";
        }
        if ($element->localName !== 'font') {
            return $rules;
        }
        $given = $value('color');
        if ($given !== null && ($color = $this->color($given)) !== null) {
            $rules[] = "font[color=\"$given\"] { color: $color }";
        }
        $size = $value('size');
        if ($size !== null && preg_match('/^ *([+-]?)(\d+)/', $size, $match) === 1) {
            $number = (int) $match[2];
            $number = match ($match[1]) {
                '+' => 3 + $number,
                '-' => 3 - $number,
                default => $number,
            };
            $px = self::FONT_SIZES[max(1, min(7, $number))];
            $rules[] = "font[size=\"$size\"] { font-size: {$px}px }";
        }
        $face = $value('face');
        if ($face !== null) {
            $families = [];
            foreach (explode(',', $face) as $family) {
                $family = trim($family, " '");
                if ($family !== '' && ! str_contains($family, "'")) {
                    $generic = in_array(strtolower($family), ['serif', 'sans-serif', 'monospace', 'cursive', 'fantasy'], true);
                    $families[] = $generic ? $family : "'$family'";
                }
            }
            if ($families !== []) {
                $rules[] = "font[face=\"$face\"] { font-family: ".implode(', ', $families).' }';
            }
        }

        return $rules;
    }

    private function color(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^[0-9a-f]{6}$/iD', $value) === 1) {
            return "#$value";
        }

        return preg_match('/^(#[0-9a-f]{3}|#[0-9a-f]{6}|[a-z]+)$/iD', $value) === 1 ? $value : null;
    }
}
