<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Style\ComputedStyle;
use Papyrus\Text\Bidi\Bidi;
use Papyrus\Text\Bidi\BidiData;
use Papyrus\Text\Shaping\ArabicJoining;

/**
 * Runs the bidirectional algorithm over a block's paragraphs, before lines are broken: every
 * piece gets its embedding level, and text is cut where the level changes. Elements take part
 * with the controls that `direction` and `unicode-bidi` stand for (CSS Writing Modes 3, 2.4).
 * Forced line breaks end a paragraph.
 */
final class BidiPieces
{
    /** unicode-bidi => the classes that open and close an element, left-to-right and right-to-left */
    private const array CONTROLS = [
        'embed' => ['1', '3', '5'],
        'isolate' => ['6', '7', '9'],
        'bidi-override' => ['2', '4', '5'],
        'isolate-override' => ['62', '74', '59'],
        'plaintext' => ['8', '8', '9'],
    ];

    /**
     * @param  list<InlinePiece>  $pieces  As InlineCollector leaves them
     * @return array{list<InlinePiece>, bool} The pieces, and whether any line may need reordering
     */
    public static function prepare(array $pieces, Box $block): array
    {
        if (! self::isNeeded($pieces, $block->style)) {
            return [$pieces, false];
        }
        $result = [];
        /** @var list<Box> $open */
        $open = [];
        $paragraph = [];
        foreach ($pieces as $piece) {
            $paragraph[] = $piece;
            if ($piece->kind === InlinePieceKind::Break) {
                self::paragraph($paragraph, $open, $block->style, $result);
                $paragraph = [];
            }
        }
        if ($paragraph !== []) {
            self::paragraph($paragraph, $open, $block->style, $result);
        }
        self::join($result);

        return [$result, true];
    }

    /** @param list<InlinePiece> $pieces */
    private static function isNeeded(array $pieces, ComputedStyle $block): bool
    {
        if ($block->direction === 'rtl') {
            return true;
        }
        foreach ($pieces as $piece) {
            if ($piece->kind === InlinePieceKind::Text ? Bidi::needed($piece->text) : $piece->box->style->direction === 'rtl') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<InlinePiece>  $pieces
     * @param  list<Box>  $open  The elements open where the paragraph starts, and then where it ends
     * @param  list<InlinePiece>  $result
     */
    private static function paragraph(array $pieces, array &$open, ComputedStyle $block, array &$result): void
    {
        Budget::check();
        $classes = '';
        $brackets = [];
        // An override on the block holds in all of its paragraphs.
        $outer = self::CONTROLS[$block->unicodeBidi] ?? null;
        $overrides = $block->unicodeBidi === 'bidi-override' || $block->unicodeBidi === 'isolate-override';
        if ($overrides && $outer !== null) {
            $classes = $block->direction === 'rtl' ? '4' : '2';
        }
        foreach ($open as $box) {
            $classes .= self::control($box->style, false);
        }
        // Where the characters of each piece are
        $at = [];
        foreach ($pieces as $piece) {
            $from = strlen($classes);
            switch ($piece->kind) {
                case InlinePieceKind::Text:
                    self::findBrackets($piece->text, $from, $brackets);
                    $classes .= Bidi::classes($piece->text);
                    break;
                case InlinePieceKind::Image:
                    $classes .= 'O';
                    break;
                case InlinePieceKind::Open:
                    $open[] = $piece->box;
                    $classes .= self::control($piece->box->style, false);
                    break;
                case InlinePieceKind::Close:
                    array_pop($open);
                    $classes .= self::control($piece->box->style, true);
                    break;
                default:
                    break;
            }
            $at[] = [$from, strlen($classes) - $from];
        }
        $base = match (true) {
            $block->unicodeBidi === 'plaintext' => Bidi::paragraphLevel($classes),
            $block->direction === 'rtl' => 1,
            default => 0,
        };
        $levels = Bidi::levels($classes, $base, $brackets);

        // Edges stand with the content after an opening one and before a closing one.
        $next = $base;
        $edges = [];
        for ($i = count($pieces) - 1; $i >= 0; $i--) {
            [$from, $length] = $at[$i];
            if ($length > 0 && ($pieces[$i]->kind === InlinePieceKind::Text || $pieces[$i]->kind === InlinePieceKind::Image)) {
                $next = ord($levels[$from]);
            }
            $edges[$i] = $next;
        }
        $previous = $base;
        foreach ($pieces as $i => $piece) {
            [$from, $length] = $at[$i];
            $piece->base = $base;
            if ($piece->kind !== InlinePieceKind::Text) {
                $piece->level = match ($piece->kind) {
                    InlinePieceKind::Image => ord($levels[$from]),
                    InlinePieceKind::Open => $edges[$i],
                    InlinePieceKind::Close => $previous,
                    default => $base,
                };
                $previous = $piece->kind === InlinePieceKind::Image ? $piece->level : $previous;
                $result[] = $piece;

                continue;
            }
            $previous = ord($levels[$from + $length - 1] ?? chr($base & 0xFF));
            $own = substr($levels, $from, $length);
            // The controls have done their work, and fonts need not have glyphs for them.
            if (preg_match('/[\x{61C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $piece->text) === 1) {
                [$piece->text, $own] = self::withoutControls($piece->text, $own);
            }
            self::split($piece, $own, $result);
        }
    }

    /** @return array{string, string} The text and its levels */
    private static function withoutControls(string $text, string $levels): array
    {
        $kept = $of = '';
        foreach (mb_str_split($text, 1, 'UTF-8') as $i => $character) {
            Budget::check();
            if (preg_match('/[\x{61C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $character) !== 1) {
                $kept .= $character;
                $of .= $levels[$i];
            }
        }

        return [$kept, $of];
    }

    /**
     * @param  string  $levels  Of the characters of a text piece
     * @param  list<InlinePiece>  $result
     */
    private static function split(InlinePiece $piece, string $levels, array &$result): void
    {
        $length = strlen($levels);
        if ($length === 0 || strspn($levels, $levels[0]) === $length) {
            $piece->level = $length === 0 ? $piece->base : ord($levels[0]);
            $result[] = $piece;

            return;
        }
        $byte = 0;
        for ($from = 0; $from < $length; $from += $count) {
            Budget::check();
            $count = strspn($levels, $levels[$from], $from);
            // The bytes of the next $count characters
            $end = $byte;
            for ($i = 0; $i < $count; $i++) {
                $lead = ord($piece->text[$end]);
                $end += $lead < 0x80 ? 1 : ($lead < 0xE0 ? 2 : ($lead < 0xF0 ? 3 : 4));
            }
            $part = new InlinePiece(InlinePieceKind::Text, $piece->box, substr($piece->text, $byte, $end - $byte));
            $part->base = $piece->base;
            $part->level = ord($levels[$from]);
            $result[] = $part;
            $byte = $end;
        }
    }

    private static function control(ComputedStyle $style, bool $closing): string
    {
        $controls = self::CONTROLS[$style->unicodeBidi] ?? null;
        if ($controls === null) {
            return '';
        }

        return $controls[$closing ? 2 : ($style->direction === 'rtl' ? 1 : 0)];
    }

    /** @param array<int, int> $brackets */
    private static function findBrackets(string $text, int $offset, array &$brackets): void
    {
        // Every paired bracket is punctuation that opens or closes.
        if (preg_match_all('/[\p{Ps}\p{Pe}]/u', $text, $matches, PREG_OFFSET_CAPTURE) === 0) {
            return;
        }
        $byte = $character = 0;
        foreach ($matches[0] as [$bracket, $at]) {
            $character += mb_strlen(substr($text, $byte, $at - $byte), 'UTF-8');
            $byte = $at;
            $code = mb_ord($bracket, 'UTF-8');
            if (isset(BidiData::OPENING[$code]) || isset(BidiData::CLOSING[$code])) {
                $brackets[$offset + $character] = $code;
            }
        }
    }

    /**
     * Marks where Arabic letters join across the edge of an element, as browsers let them when
     * both sides are in the same font and nothing stands between.
     *
     * @param  list<InlinePiece>  $pieces
     */
    private static function join(array $pieces): void
    {
        $previous = null;
        foreach ($pieces as $piece) {
            if ($piece->kind === InlinePieceKind::Open || $piece->kind === InlinePieceKind::Close) {
                $previous = $piece->width === 0.0 ? $previous : null;

                continue;
            }
            if ($piece->kind !== InlinePieceKind::Text) {
                $previous = null;

                continue;
            }
            if ($previous !== null && $previous->box !== $piece->box && $previous->level === $piece->level
                && self::sameFont($previous->box->style, $piece->box->style)
                && ArabicJoining::joinsForward($previous->text) && ArabicJoining::joinsBackward($piece->text)) {
                $previous->joinsAfter = $piece->joinsBefore = true;
            }
            $previous = $piece;
        }
    }

    private static function sameFont(ComputedStyle $a, ComputedStyle $b): bool
    {
        return $a->fontFamily === $b->fontFamily && $a->fontWeight === $b->fontWeight && $a->italic === $b->italic
            && $a->fontSize === $b->fontSize && $a->letterSpacing === 0.0 && $b->letterSpacing === 0.0;
    }
}
