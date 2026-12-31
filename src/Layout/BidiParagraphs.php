<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\PapyrusException;
use Papyrus\Style\ComputedStyle;
use Papyrus\Text\Bidi\Bidi;
use Papyrus\Text\Bidi\Unicode;
use Papyrus\Text\GlyphRun;

/**
 * Finds the embedding level of a block's inline content, before it is broken into lines. Text
 * pieces are cut where the level changes; LineComposer puts each line's pieces in visual order.
 * A forced break ends a paragraph. Content that all runs from left to right is left as it is.
 */
final class BidiParagraphs
{
    /** Characters of one paragraph at most, as resolving takes memory for each */
    private const int MAX_CHARACTERS = 200_000;

    /** Changes of direction in one block at most, as each makes a piece */
    private const int MAX_CUTS = 20_000;

    /** Characters that may make text run from right to left */
    private const string RIGHT_TO_LEFT = '/[\x{0590}-\x{08FF}\x{200F}\x{202B}\x{202E}\x{2067}\x{2068}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFF}\x{10800}-\x{10FFF}\x{1E800}-\x{1EFFF}]/u';

    /** Invisible characters that only steer the algorithm, and are not drawn once it has run */
    private const string CONTROLS = '/[\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

    /** Code point of the character each control stands for */
    private const array CODES = ['1' => 0x202A, '2' => 0x202B, '3' => 0x202D, '4' => 0x202E, '5' => 0x202C, '6' => 0x2066, '7' => 0x2067, '8' => 0x2068, '9' => 0x2069];

    private int $cuts = 0;

    /** @var list<InlinePiece> */
    private array $result = [];

    private function __construct(private readonly ComputedStyle $block) {}

    /**
     * @param list<InlinePiece> $pieces
     *
     * @return list<InlinePiece>
     */
    public static function apply(array $pieces, Box $block): array
    {
        if (! self::needed($pieces, $block->style)) {
            return $pieces;
        }
        $resolver = new self($block->style);
        $paragraph = $open = [];
        foreach ($pieces as $piece) {
            $paragraph[] = $piece;
            if ($piece->kind === InlinePieceKind::Open) {
                $open[] = $piece->box->style;
            } elseif ($piece->kind === InlinePieceKind::Close) {
                array_pop($open);
            } elseif ($piece->kind === InlinePieceKind::Break) {
                $resolver->paragraph($paragraph, array_slice($open, 0, count($open)));
                $paragraph = [];
            }
        }
        $resolver->paragraph($paragraph, $open);

        return $resolver->result;
    }

    /** @param list<InlinePiece> $pieces */
    private static function needed(array $pieces, ComputedStyle $style): bool
    {
        if ($style->direction === 'rtl') {
            return true;
        }
        foreach ($pieces as $piece) {
            if ($piece->kind === InlinePieceKind::Text) {
                if (preg_match(self::RIGHT_TO_LEFT, $piece->text) === 1) {
                    return true;
                }
            } elseif ($piece->kind === InlinePieceKind::Open && $piece->box->style->direction === 'rtl' && $piece->box->style->unicodeBidi !== 'normal') {
                return true;
            }
        }

        return false;
    }

    /**
     * The controls that open and close an element's direction, as CSS Writing Modes gives them.
     *
     * @return array{string, string}
     */
    private static function controls(ComputedStyle $style): array
    {
        $rtl = $style->direction === 'rtl';

        return match ($style->unicodeBidi) {
            'embed' => [$rtl ? '2' : '1', '5'],
            'bidi-override' => [$rtl ? '4' : '3', '5'],
            'isolate' => [$rtl ? '7' : '6', '9'],
            'isolate-override' => [($rtl ? '7' : '6').($rtl ? '4' : '3'), '59'],
            'plaintext' => ['8', '9'],
            default => ['', ''],
        };
    }

    /**
     * @param list<InlinePiece>   $pieces
     * @param list<ComputedStyle> $open   Elements still open where the paragraph ends
     */
    private function paragraph(array $pieces, array $open): void
    {
        Budget::check();
        // Elements opened before this paragraph are opened again for it.
        $depth = 0;
        foreach ($pieces as $piece) {
            $depth += $piece->kind === InlinePieceKind::Open ? 1 : ($piece->kind === InlinePieceKind::Close ? -1 : 0);
        }
        $carried = array_slice($open, 0, max(0, count($open) - max(0, $depth)));

        $classes = '';
        $codes = [];
        $add = static function (string $controls) use (&$classes, &$codes): void {
            foreach ($controls === '' ? [] : str_split($controls) as $control) {
                $classes .= $control;
                $codes[] = self::CODES[$control];
            }
        };
        if ($this->block->unicodeBidi === 'bidi-override' || $this->block->unicodeBidi === 'isolate-override') {
            $add($this->block->direction === 'rtl' ? '4' : '3');
        }
        foreach ($carried as $style) {
            $add(self::controls($style)[0]);
        }
        /** @var list<int> $starts Where each piece's characters begin */
        $starts = [];
        foreach ($pieces as $piece) {
            if ($piece->kind === InlinePieceKind::Close) {
                $add(self::controls($piece->box->style)[1]);
            }
            $starts[] = strlen($classes);
            if ($piece->kind === InlinePieceKind::Open) {
                $add(self::controls($piece->box->style)[0]);
            } elseif ($piece->kind === InlinePieceKind::Image) {
                $classes .= 'o';
                $codes[] = 0xFFFC;
            } elseif ($piece->kind === InlinePieceKind::Text) {
                if (strlen($classes) + strlen($piece->text) > self::MAX_CHARACTERS && strlen($classes) + mb_strlen($piece->text, 'UTF-8') > self::MAX_CHARACTERS) {
                    throw new PapyrusException('A paragraph with right-to-left text is longer than '.self::MAX_CHARACTERS.' characters.');
                }
                foreach (mb_str_split($piece->text, 1, 'UTF-8') as $character) {
                    $code = mb_ord($character, 'UTF-8');
                    $codes[] = $code;
                    // The joiner beside a first letter belongs to the run of its letters.
                    $classes .= $character === GlyphRun::JOINER ? 'b' : Unicode::bidiClass($code);
                }
            }
        }

        $base = $this->block->unicodeBidi === 'plaintext' ? Bidi::paragraphLevel($classes) : ($this->block->direction === 'rtl' ? 1 : 0);
        $levels = Bidi::levels($codes, $classes, $base);
        // Removed characters go with the one before.
        $previous = $base;
        $highest = $base;
        foreach ($levels as $i => $level) {
            if ($level === Bidi::REMOVED) {
                $levels[$i] = $previous;
            } else {
                $previous = $level;
                $highest = max($highest, $level);
            }
        }
        // A joiner before its word goes with what follows it.
        foreach ($pieces as $i => $piece) {
            $at = $starts[$i];
            if ($piece->kind === InlinePieceKind::Text && str_starts_with($piece->text, GlyphRun::JOINER) && $at + 1 < strlen($classes)) {
                array_splice($levels, $at, 1, [$levels[$at + 1]]);
            }
        }
        // A plain text paragraph says where its lines start, even when nothing is reordered.
        if ($highest === 0 && $this->block->unicodeBidi !== 'plaintext') {
            array_push($this->result, ...$pieces);

            return;
        }

        $length = count($levels);
        foreach ($pieces as $i => $piece) {
            $at = $starts[$i];
            $piece->base = $base;
            $piece->level = $at < $length ? $levels[$at] : $base;
            if ($piece->kind === InlinePieceKind::Close) {
                $piece->level = $at > 0 ? $levels[$at - 1] : $base;
            } elseif ($piece->kind === InlinePieceKind::Text) {
                $this->cut($piece, $levels, $at);

                continue;
            } elseif ($piece->kind === InlinePieceKind::Break) {
                $piece->level = $base;
            }
            $this->result[] = $piece;
        }
    }

    /** @param list<int> $levels */
    private function cut(InlinePiece $piece, array $levels, int $at): void
    {
        $text = '';
        $level = $levels[$at];
        $emit = function () use (&$text, &$level, $piece): void {
            $shown = preg_replace(self::CONTROLS, '', $text) ?? $text;
            if ($shown !== '') {
                $part = new InlinePiece(InlinePieceKind::Text, $piece->box, $shown);
                $part->level = $level;
                $part->base = $piece->base;
                $this->result[] = $part;
            }
            $text = '';
        };
        foreach (mb_str_split($piece->text, 1, 'UTF-8') as $i => $character) {
            if ($levels[$at + $i] !== $level) {
                if (++$this->cuts > self::MAX_CUTS) {
                    throw new PapyrusException('A block changes text direction more than '.self::MAX_CUTS.' times.');
                }
                $emit();
                $level = $levels[$at + $i];
            }
            $text .= $character;
        }
        $emit();
    }
}
