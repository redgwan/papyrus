<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Dom\Element;
use Dom\HTMLDocument;
use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Limits;

/**
 * Adds a table of contents to a document before its styles are applied, so that the author's
 * CSS styles it like the rest. It is a table with a link per heading; its titles and page
 * numbers are generated content (resources/toc.css).
 */
final class TableOfContents
{
    /** On a heading that cannot be linked by its id attribute: the id to use instead */
    public const string ID = 'data-papyrus-id';

    /**
     * Fills the first <toc> element, or else a new one at the start of the body that is
     * followed by a page break. Headings with data-toc="none" are left out.
     */
    public static function insert(HTMLDocument $document, int $depth, Warnings $warnings, Limits $limits): Contents
    {
        $contents = new Contents;
        $body = $document->body;
        if ($body === null) {
            return $contents;
        }
        $place = $document->querySelector('toc');
        if ($place !== null) {
            // HTML reads "<toc/>" or an unclosed <toc> as holding all that follows. Keep that,
            // and let it follow the contents.
            $after = $place->nextSibling;
            while ($place->firstChild !== null) {
                $place->parentNode?->insertBefore($place->firstChild, $after);
            }
        }
        $names = implode(',', array_map(static fn (int $level): string => "h$level", range(1, $depth)));
        // Collected once: looking each id up in the document would be quadratic.
        $owners = [];
        // An <a name> is a link target too.
        foreach ($document->querySelectorAll('[id], a[name]') as $element) {
            $id = $element->getAttribute('id') ?? '';
            if ($id === '' && $element->localName === 'a') {
                $id = $element->getAttribute('name') ?? '';
            }
            if ($id !== '') {
                $owners[$id] ??= $element;
            }
        }
        $rows = [];
        $number = 0;
        foreach ($body->querySelectorAll($names) as $heading) {
            Budget::check();
            if (strtolower(trim($heading->getAttribute('data-toc') ?? '')) === 'none') {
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
                // The id attribute stays, for the author's selectors.
                $owners[$id] = $heading;
            }
            // Links are trimmed, so blanks and control characters are written as %XX.
            $href = preg_match('/[\x00-\x20\x7f]/', $id) === 1 ? rawurlencode($id) : $id;
            // The box builder notes which headings get their id: a hidden one gets none.
            $contents->ids[$heading] = $id;
            $rows[] = [$id, $href, (int) $heading->localName[1]];
        }

        $container = self::element($document, 'nav', 'papyrus-toc');
        $table = self::element($document, 'table', '');
        $container->appendChild($table);
        foreach ($rows as [$id, $href, $level]) {
            $row = self::element($document, 'tr', "papyrus-toc-level-$level");
            $contents->rows[$row] = $id;
            foreach (['papyrus-toc-title', 'papyrus-toc-page'] as $class) {
                $cell = self::element($document, 'td', $class);
                $link = self::element($document, 'a', '');
                $link->setAttribute('href', "#$href");
                $cell->appendChild($link);
                $row->appendChild($cell);
            }
            $table->appendChild($row);
        }

        if ($place !== null) {
            $place->appendChild($container);
        } elseif ($rows !== []) {
            $container->setAttribute('class', 'papyrus-toc papyrus-toc-first');
            $contents->rows[$container] = '';
            $body->insertBefore($container, $body->firstChild);
        }

        return $contents;
    }

    /**
     * Takes out the rows of headings that have no box, being hidden in one way or another, or
     * no text. Contents on pages of their own that lose every row go as a whole. A row also goes
     * when the id of its heading was taken by another element, whose text it would show.
     *
     * @param  array<int|string, Box>  $aside  headings that are running elements, by id
     * @param  array<int|string, int>  $ids  all ids that some element got
     * @param  array<int|string, true>  $claimed  those that a heading of the contents got
     * @return array<int|string, true> the ids left out, to which references are dropped
     */
    public static function prune(Box $root, array $aside, array $ids, array $claimed): array
    {
        $headings = $aside;
        $stack = [$root];
        while (($box = array_pop($stack)) !== null) {
            if ($box->id !== null) {
                $headings[$box->id] = $box;
            }
            array_push($stack, ...$box->children);
        }
        $left = [];
        // A heading that another element's id shadows is as good as absent.
        $headings = array_intersect_key($headings, $claimed);
        self::rows($root, $headings, $left);

        // References to an element that holds the id itself stay.
        foreach ($left as $id => $_) {
            if (isset($ids[$id]) && ! isset($claimed[$id])) {
                unset($left[$id]);
            }
        }

        return $left;
    }

    /**
     * @param  array<int|string, Box>  $headings
     * @param  array<int|string, true>  $left
     * @return int The rows kept inside this box
     */
    private static function rows(Box $box, array $headings, array &$left): int
    {
        Budget::check();
        $kept = 0;
        $children = [];
        foreach ($box->children as $child) {
            $row = $child->notes?->contentsRow;
            if ($row === null) {
                $kept += self::rows($child, $headings, $left);
                if ($child->kind === BoxKind::Float && $child->children === []) {
                    // The row itself floated.
                    continue;
                }
            } elseif ($row === '') {
                $inside = self::rows($child, $headings, $left);
                if ($inside === 0) {
                    continue;
                }
                $kept += $inside;
            } else {
                $heading = $headings[$row] ?? null;
                if ($heading === null || ($heading->bookmarkTitle === '' && References::text($heading->children, 'content', 100, true) === '')) {
                    $left[$row] = true;

                    continue;
                }
                $kept++;
            }
            $children[] = $child;
        }
        $box->children = $children;

        return $kept;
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
