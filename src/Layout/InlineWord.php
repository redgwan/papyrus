<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** Content that cannot be broken, with the spaces that follow it. */
final class InlineWord
{
    /** @var list<InlinePiece> */
    public array $pieces = [];

    /** Advance of all pieces */
    public float $width = 0.0;

    /** Advance of the spaces at the end, which may hang past the line */
    public float $trailing = 0.0;

    /** Whether this is enough to make a line */
    public bool $hasContent = false;

    /** A forced line break follows */
    public bool $forced = false;

    /** Text that gets a hyphen if the line wraps after this word */
    public ?InlinePiece $hyphen = null;

    public float $hyphenWidth = 0.0;

    /** Where the word starts, if that was asked for */
    public ?InlinePosition $start = null;

    /** At a forced break and at the end, a soft hyphen has nothing to do. */
    public function dropHyphen(): void
    {
        $this->hyphen = null;
        $this->hyphenWidth = 0.0;
    }

    public function add(InlinePiece $piece): void
    {
        $this->pieces[] = $piece;
        $this->width += $piece->width;
        if ($piece->kind === InlinePieceKind::Space) {
            $this->trailing += $piece->width;
            $this->dropHyphen();
        } elseif ($piece->kind === InlinePieceKind::Text || $piece->kind === InlinePieceKind::Image) {
            $this->trailing = 0.0;
            $this->dropHyphen();
        }
        $this->hasContent = $this->hasContent || match ($piece->kind) {
            InlinePieceKind::Text, InlinePieceKind::Space, InlinePieceKind::Image => true,
            InlinePieceKind::Open, InlinePieceKind::Close => $piece->width !== 0.0,
            InlinePieceKind::Break, InlinePieceKind::Float, InlinePieceKind::Place => false,
        };
    }

    /** The width this word needs on a line that ends with it. */
    public function fit(): float
    {
        return $this->width - $this->trailing + $this->hyphenWidth;
    }
}
