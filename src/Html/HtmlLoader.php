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
use Papyrus\Budget;
use Papyrus\Limits;
use Papyrus\PapyrusException;

/** Parses an HTML string and gathers its author CSS. Nothing is ever fetched from the network. */
final class HtmlLoader
{
    /** Tokens of a media attribute */
    private const int MAX_MEDIA = 10_000;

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
        // Bytes that are not UTF-8 become three each.
        Budget::need((mb_check_encoding($html, 'UTF-8') ? 3 : 9) * strlen($html));
        $html = $this->decode($html);
        $html = MarkupGuard::check($html, $this->limits);
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $this->checkLimits($document);

        $parser = new Parser($this->warnings, $this->limits, $this->media);
        $sheet = new StyleSheet();
        foreach ($document->querySelectorAll('style, link') as $element) {
            $this->stylesheet($element, $parser, $sheet);
        }
        foreach ($css as $extra) {
            $parser->parse($this->decode($extra), $sheet);
        }

        $meta = [];
        foreach ($document->querySelectorAll('meta[name][content]') as $element) {
            Budget::needValue(2);
            $value = trim((string) $element->getAttribute('content'));
            if ($value !== '') {
                $meta[strtolower((string) $element->getAttribute('name'))] ??= $value;
            }
        }

        Budget::needValue(2);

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
        Budget::needValue(2);
        $isLink = $element->localName === 'link';
        $href = trim($element->getAttribute('href') ?? '');
        if ($isLink) {
            $rel = preg_split('/\s+/', strtolower($element->getAttribute('rel') ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if ($href === '' || $element->hasAttribute('disabled')
                || ! in_array('stylesheet', $rel, true) || in_array('alternate', $rel, true)) {
                return;
            }
        }
        $media = Parser::trim(Tokenizer::tokenize($element->getAttribute('media') ?? '', self::MAX_MEDIA));
        if (! MediaQuery::matches($media, $this->warnings)) {
            return;
        }
        if (! $isLink) {
            $parser->parse($element->textContent ?? '', $sheet);

            return;
        }
        // Only files named .css, so that a link cannot read other files, such as scripts with secrets.
        $data = strncasecmp($href, 'data:', 5) === 0;
        if (! $data && ! str_ends_with(strtolower(rawurldecode(substr($href, 0, strcspn($href, '?#')))), '.css')) {
            $this->warnings->add('Cannot load "'.mb_strcut($href, 0, 100, 'UTF-8').'": a stylesheet file must have a name ending in .css');

            return;
        }
        $css = $this->assets->read($href);
        if ($css !== null) {
            $parser->parse($this->decode($css), $sheet, $this->assets->directoryOf($href), ! $data);
        }
    }
}
