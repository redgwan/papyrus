<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\PageNumberRef;
use Papyrus\Limits;
use Papyrus\Text\FirstLetter;

/**
 * Fills in target-counter() and target-text() once the box tree is whole. Page numbers are
 * left for the layout. A reference is read once and never followed further, so references
 * that point at each other end.
 */
final class References
{
    /** Bytes of one target-text() */
    private const int MAX_TEXT = 1000;

    /** Missing targets named in warnings; a document may have very many */
    private const int MAX_MISSING = 20;

    private int $missing = 0;

    /** @var array<string, string> target-text() by part and id */
    private array $texts = [];

    /** @var array<int|string, Box>|null */
    private ?array $boxes = null;

    /** @var array<int|string, Box> */
    private array $aside = [];

    /** Bytes of the text filled in */
    private int $filled = 0;

    public function __construct(
        private readonly Counters $counters,
        private readonly Warnings $warnings,
        private readonly Limits $limits = new Limits(),
    ) {
    }

    /**
     * @param  list<array{Box, list<string|object>}>  $deferred  objects are TargetReference
     * @param  array<int|string, int>  $ids  by id: the state of the counters at that element
     * @param  \Closure(string): ?string  $target  the id an address points to
     * @param  array<int|string, true>  $left  ids of headings left out of the table of contents
     * @param  array<int|string, Box>  $aside  boxes with an id that are not in the tree: running elements
     * @return list<array{Box, list<string|PageNumberRef>}> the boxes that still wait for page numbers
     */
    public function resolve(Box $root, array $deferred, array $ids, \Closure $target, array $left = [], array $aside = []): array
    {
        $this->boxes = null;
        $this->aside = $aside;
        $pages = [];
        foreach ($deferred as [$box, $parts]) {
            Budget::check();
            $result = [];
            $text = '';
            foreach ($parts as $part) {
                if (is_string($part)) {
                    $text .= $part;

                    continue;
                }
                if (! $part instanceof TargetReference) {
                    continue;
                }
                $id = $target($part->href);
                if ($id === null) {
                    $this->warnings->add('target-counter() and target-text() work only for addresses inside the document, such as "#id"');
                } elseif (isset($left[$id])) {
                    // The row that asked is gone.
                    continue;
                } elseif ($id !== '' && ! isset($ids[$id])) {
                    $this->warnings->add(++$this->missing > self::MAX_MISSING
                        ? 'More targets of target-counter() or target-text() were not found'
                        : 'Target of target-counter() or target-text() not found: #'.$id);
                } elseif ($part->counter === 'page') {
                    array_push($result, $text, new PageNumberRef($id, $part->format));
                    $text = '';
                } else {
                    $piece = match (true) {
                        $part->counter !== null => $this->counters->text($part->counter, $part->format, $part->separator, $ids[$id] ?? 0),
                        $id !== '' => $this->textOf($root, $id, $part->format),
                        default => '',
                    };
                    if ($this->filled + strlen($piece) > $this->limits->maxGeneratedContent) {
                        $this->warnings->add('Cut ::before and ::after text that is too long (Limits::$maxGeneratedContent)');
                        $piece = '';
                    }
                    $this->filled += strlen($piece);
                    $text .= $piece;
                }
            }
            if ($result === []) {
                $box->text = $text;
            } else {
                $result[] = $text;
                $pages[] = [$box, array_values(array_filter($result, static fn (string|PageNumberRef $part): bool => $part !== ''))];
            }
        }

        return $pages;
    }

    private function textOf(Box $root, string $id, string $what): string
    {
        if ($this->boxes === null) {
            $this->boxes = $this->aside;
            $stack = [$root];
            while (($box = array_pop($stack)) !== null) {
                if ($box->id !== null) {
                    $this->boxes[$box->id] = $box;
                }
                for ($i = count($box->children) - 1; $i >= 0; $i--) {
                    $stack[] = $box->children[$i];
                }
            }
        }

        return $this->texts["$what $id"] ??= self::text($this->boxes[$id]->children ?? [], $what, self::MAX_TEXT);
    }

    /**
     * The collapsed text of an element's children ("content"), of one of its pseudo-elements
     * ("before", "after"), or its first letter. About $max bytes at most.
     *
     * @param  list<Box>  $children
     */
    public static function text(array $children, string $what, int $max, bool $trim = false): string
    {
        $pseudo = $what === 'before' || $what === 'after' ? $what : null;
        // A stack, not recursion, and a bound on the boxes read, so that many empty ones cost little.
        $stack = array_reverse(array_values(array_filter(
            $children,
            static fn (Box $child): bool => ($child->kind === BoxKind::Float ? $child->children[0] : $child)->notes?->pseudo === $pseudo,
        )));
        $text = '';
        $language = null;
        $read = 0;
        while (($box = array_pop($stack)) !== null && strlen($text) <= $max && $read++ < 4 * $max) {
            Budget::check();
            if ($box->kind === BoxKind::Text) {
                $text .= mb_strcut($box->text, 0, $max + 4, 'UTF-8');
                $language ??= $box->style->language;
            } elseif ($box->kind !== BoxKind::Inline) {
                $text .= ' ';
            }
            for ($i = count($box->children) - 1; $i >= 0; $i--) {
                $stack[] = $box->children[$i];
            }
        }
        $text = str_replace(["\u{00AD}", "\u{200B}"], '', $text);
        $text = (string) preg_replace('/[ \t\r\n\f]+/', ' ', $text);
        $text = $trim || $what === 'first-letter' ? trim($text, ' ') : $text;
        if ($what === 'first-letter') {
            $found = FirstLetter::find($text, false, $language ?? '');
            if ($found === null || $found[1] < 0) {
                return '';
            }

            // Unlike ::first-letter, without the punctuation after it: "A.B." gives "A".
            return (string) preg_replace('/^\p{Zs}+|[\p{P}\p{Zs}]+$/u', '', substr($text, $found[0], $found[1] - $found[0]));
        }

        return mb_strcut($text, 0, $max, 'UTF-8');
    }
}
