<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Dom\Element;
use Dom\HTMLDocument;
use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;

/**
 * Adds a table of contents to a document before its styles are applied, so that the author's
 * CSS styles it like the rest. It is a table with a link per heading; its titles and page
 * numbers are generated content (resources/toc.css).
 */
final class TableOfContents
{
    /** On a row: the id of its heading */
    public const string TARGET = 'data-papyrus-toc';

    /**
     * Fills the first <toc> element, or else a new one at the start of the body that is
     * followed by a page break. Headings with data-toc="none" are left out.
     */
    public static function insert(HTMLDocument $document, int $depth, Warnings $warnings, Limits $limits): void
    {
        $body = $document->body;
        if ($body === null) {
            return;
        }
        $place = $document->querySelector('toc');
        $names = implode(',', array_map(static fn (int $level): string => "h$level", range(1, $depth)));
        // Collected once: looking each id up in the document would be quadratic.
        $owners = [];
        foreach ($document->querySelectorAll('[id]') as $element) {
            $owners[(string) $element->getAttribute('id')] ??= $element;
        }
        $rows = [];
        $number = 0;
        foreach ($body->querySelectorAll($names) as $heading) {
            Budget::check();
            if (strtolower(trim($heading->getAttribute('data-toc') ?? '')) === 'none' || $heading->closest('toc') !== null) {
                continue;
            }
            if (count($rows) >= $limits->maxTocEntries) {
                $warnings->add('Left headings out of the table of contents: too many (Limits::$maxTocEntries)');
                break;
            }
            $id = $heading->getAttribute('id') ?? '';
            // An id used before leads elsewhere.
            if ($id === '' || ($owners[$id] ?? null) !== $heading) {
                do {
                    $id = 'papyrus-toc-'.++$number;
                } while (isset($owners[$id]));
                $heading->setAttribute('id', $id);
                $owners[$id] = $heading;
            }
            $rows[] = [$id, (int) $heading->localName[1]];
        }

        $container = self::element($document, 'nav', 'papyrus-toc');
        $table = self::element($document, 'table', '');
        $container->appendChild($table);
        foreach ($rows as [$id, $level]) {
            $row = self::element($document, 'tr', "papyrus-toc-level-$level");
            $row->setAttribute(self::TARGET, $id);
            foreach (['papyrus-toc-title', 'papyrus-toc-page'] as $class) {
                $cell = self::element($document, 'td', $class);
                $link = self::element($document, 'a', '');
                $link->setAttribute('href', "#$id");
                $cell->appendChild($link);
                $row->appendChild($cell);
            }
            $table->appendChild($row);
        }

        if ($place !== null) {
            $place->textContent = '';
            $place->appendChild($container);
        } elseif ($rows !== []) {
            $container->setAttribute('class', 'papyrus-toc papyrus-toc-first');
            $body->insertBefore($container, $body->firstChild);
        }
    }

    private static function element(HTMLDocument $document, string $name, string $class): Element
    {
        $element = $document->createElement($name);
        if ($class !== '') {
            $element->setAttribute('class', $class);
        }

        return $element;
    }
}
