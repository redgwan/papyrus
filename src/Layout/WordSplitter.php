<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Text\Clusters;
use Papyrus\Text\LineBreakOpportunities;

/** Cuts pieces into measured words. Generators keep memory flat for very long paragraphs. */
final class WordSplitter
{
    public function __construct(private readonly TextMeasurer $measurer)
    {
    }

    /**
     * The text of the pieces with a mark wherever a line may wrap.
     *
     * @param  list<InlinePiece>  $pieces
     */
    public static function marked(array $pieces): string
    {
        $size = 0;
        foreach ($pieces as $piece) {
            $size += strlen($piece->text);
        }
        // The text is put together, marked and cut again.
        Budget::need(6 * $size);
        $flat = '';
        foreach ($pieces as $piece) {
            $flat .= match ($piece->kind) {
                InlinePieceKind::Text => $piece->text,
                InlinePieceKind::Image => "\u{FFFC}",
                InlinePieceKind::Break => "\n",
                default => '',
            };
        }

        return LineBreakStyles::mark($flat, $pieces);
    }

    /**
     * @param  list<InlinePiece>  $pieces
     * @return \Generator<int, InlineWord>
     */
    public function words(array $pieces, Box $block): \Generator
    {
        return $this->wordsFrom($pieces, self::marked($pieces), $block, null);
    }

    /**
     * @param  list<InlinePiece>  $pieces
     * @param  InlinePosition|null  $from  With one, the words start there and each knows its own position
     * @return \Generator<int, InlineWord>
     */
    public function wordsFrom(array $pieces, string $marked, Box $block, ?InlinePosition $from): \Generator
    {
        $at = $from->at ?? 0;
        $offset = $from->offset ?? 0;
        $word = new InlineWord;
        $word->start = $from;
        // Opening edges wait for what follows them, so they move to the next line with it.
        $pending = [];
        // Whether the content before the current position allows a break after it
        $wraps = false;
        $space = false;
        // Open inline boxes, and how many of them also hold the previous content: the
        // white-space of that common ancestor governs a break between two elements.
        $boxes = $from === null || $from->boxes === [] ? [$block] : $from->boxes;
        $common = count($boxes) - 1;
        // The first of the pending pieces, and the boxes around it
        $first = [0, $boxes];
        for ($i = $from->piece ?? 0, $count = count($pieces); $i < $count; $i++) {
            $piece = $pieces[$i];
            Budget::check();
            switch ($piece->kind) {
                case InlinePieceKind::Open:
                    if ($pending === []) {
                        $first = [$i, $boxes];
                    }
                    $pending[] = $piece;
                    $boxes[] = $piece->box;
                    break;
                case InlinePieceKind::Close:
                    array_pop($boxes);
                    $common = min($common, count($boxes) - 1);
                    if ($pending === []) {
                        $word->add($piece);
                    } else {
                        $pending[] = $piece;
                    }
                    break;
                case InlinePieceKind::Float:
                    if ($pending === []) {
                        $word->add($piece);
                    } else {
                        $pending[] = $piece;
                    }
                    break;
                case InlinePieceKind::Break:
                    $at += ($marked[$at] ?? '') === LineBreakOpportunities::MARK ? 2 : 1;
                    $this->attach($word, $pending);
                    $word->forced = true;
                    $word->dropHyphen();
                    yield $word;
                    $word = new InlineWord;
                    if ($from !== null) {
                        $word->start = new InlinePosition($i + 1, 0, $at, $boxes, $this->measurer->indicLetter());
                    }
                    $wraps = $space = false;
                    $common = count($boxes) - 1;
                    break;
                default:
                    $whole = $piece->kind === InlinePieceKind::Image ? 3 : strlen($piece->text);
                    $length = $whole - $offset;
                    $isFirst = $offset === 0;
                    $offset = 0;
                    while ($length > 0) {
                        if ($marked[$at] === LineBreakOpportunities::MARK) {
                            $at++;
                            // Spaces decide for themselves whether the line may wrap after them.
                            $allowed = $isFirst && ! $space ? InlinePiece::allowsWrap($boxes[$common]) : $wraps;
                            if ($allowed && $word->pieces !== []) {
                                yield $word;
                                $word = new InlineWord;
                                if ($from !== null) {
                                    [$start, $around] = $pending === [] ? [$i, $boxes] : $first;
                                    $word->start = new InlinePosition($start, $whole - $length, $at - 1, $around, $this->measurer->indicLetter());
                                }
                            } else {
                                // A line that may not wrap is one word of any length.
                                Budget::check();
                            }
                        }
                        $size = strcspn($marked, LineBreakOpportunities::MARK, $at, $length);
                        if ($size > 10_000) {
                            // The word is taken out, cleaned and measured.
                            Budget::need(4 * $size);
                        }
                        $this->attach($word, $pending);
                        if ($piece->kind === InlinePieceKind::Image) {
                            $word->add($piece);
                        } else {
                            $this->addText($word, $piece, substr($marked, $at, $size));
                        }
                        $space = $marked[$at + $size - 1] === ' ';
                        $at += $size;
                        $length -= $size;
                        $wraps = $piece->wraps();
                        $isFirst = false;
                    }
                    $common = count($boxes) - 1;
            }
        }
        $this->attach($word, $pending);
        $word->dropHyphen();
        if ($word->pieces !== []) {
            yield $word;
        }
    }

    /**
     * Splits a word that is wider than a whole line between grapheme clusters, where
     * overflow-wrap allows it. Every word returned but the last fills a line. Its key is the
     * number of atoms up to its end, or -1 for the last. The width of the next line can be sent.
     *
     * @param  int  $skip  Atoms to leave out, as they are on earlier lines
     * @param  list<InlinePiece>  $skipped  Receives the edges among them
     * @return \Generator<int, InlineWord, float|null, void>
     */
    public function breakWord(InlineWord $word, float $first, float $width, int $skip = 0, array &$skipped = []): \Generator
    {
        $limit = $first;
        $part = new InlineWord;
        $filled = false;
        // Text of one box and font, gathered into one piece
        $run = [];
        $size = 0.0;
        $taken = 0;
        foreach ($this->atoms($word) as [$atom, $splittable]) {
            if ($taken < $skip) {
                $taken++;
                foreach ($atom as $piece) {
                    if ($piece->kind === InlinePieceKind::Open || $piece->kind === InlinePieceKind::Close) {
                        $skipped[] = $piece;
                    }
                }

                continue;
            }
            $advance = array_sum(array_column($atom, 'width'));
            if ($splittable && $filled && $part->width + $size + $advance > $limit + 0.01) {
                $this->gather($part, $run, $size);
                $limit = (yield $taken => $part) ?? $width;
                $part = new InlineWord;
                $filled = false;
            }
            $taken++;
            foreach ($atom as $piece) {
                $isText = $piece->kind === InlinePieceKind::Text;
                if ($run !== [] && (! $isText || $run[0]->box !== $piece->box || $run[0]->font !== $piece->font || $run[0]->level !== $piece->level)) {
                    $this->gather($part, $run, $size);
                }
                if ($isText) {
                    $run[] = $piece;
                    $size += $piece->width;
                } else {
                    $part->add($piece);
                }
                $filled = $filled || $isText || $piece->kind === InlinePieceKind::Image;
            }
        }
        $this->gather($part, $run, $size);
        $part->forced = $word->forced;
        if ($word->hyphen !== null) {
            // The piece that takes the hyphen may have been replaced by its last part.
            $texts = array_filter($part->pieces, static fn (InlinePiece $piece): bool => $piece->kind === InlinePieceKind::Text);
            $part->hyphen = $texts === [] ? null : $texts[array_key_last($texts)];
            $part->hyphenWidth = $word->hyphenWidth;
        }
        yield -1 => $part;
    }

    /** @param list<InlinePiece> $run */
    private function gather(InlineWord $part, array &$run, float &$size): void
    {
        if ($run === []) {
            return;
        }
        $text = implode('', array_column($run, 'text'));
        $part->add($this->at($run[0], new InlinePiece(InlinePieceKind::Text, $run[0]->box, $text, $size, $run[0]->font)));
        $run = [];
        $size = 0.0;
    }

    /**
     * The parts of an overlong word that must stay together, in order, each with whether
     * a line may be broken before it. An atom is a grapheme cluster, which may continue
     * into the next element, or a piece that cannot be split.
     *
     * @return \Generator<int, array{list<InlinePiece>, bool}>
     */
    private function atoms(InlineWord $word): \Generator
    {
        $atom = [];
        $pending = [];
        $splittable = false;
        $filled = false;
        // The end of the text so far, to see whether what follows belongs to it
        $previous = '';
        foreach ($word->pieces as $piece) {
            if ($piece->kind === InlinePieceKind::Open) {
                $pending[] = $piece;
                continue;
            }
            if ($piece->kind === InlinePieceKind::Close || $piece->kind === InlinePieceKind::Float) {
                if ($pending === []) {
                    $atom[] = $piece;
                } else {
                    $pending[] = $piece;
                }
                continue;
            }
            $split = $piece->kind === InlinePieceKind::Text && $piece->box->style->breakWords && $piece->wraps() && $piece->font !== null;
            foreach ($split ? $this->split($piece) : [$piece] as $fragment) {
                $isText = $fragment->kind === InlinePieceKind::Text;
                if ($isText && $fragment->text === '') {
                    $atom[] = $fragment;
                    continue;
                }
                $joins = $isText && $previous !== '' && $this->joins($previous, $fragment->text);
                if (! $joins && $filled) {
                    yield [$atom, $splittable];
                    $atom = [];
                    $filled = false;
                }
                if (! $filled) {
                    $splittable = $split;
                }
                array_push($atom, ...$pending);
                $atom[] = $fragment;
                $pending = [];
                $filled = $isText || $fragment->kind === InlinePieceKind::Image;
                $previous = match (true) {
                    ! $isText => '',
                    $joins => mb_substr($previous.$fragment->text, -16, null, 'UTF-8'),
                    default => mb_substr($fragment->text, -16, null, 'UTF-8'),
                };
            }
        }
        yield [array_merge($atom, $pending), $splittable];
    }

    /** @return \Generator<int, InlinePiece> One piece per cluster */
    private function split(InlinePiece $piece): \Generator
    {
        assert($piece->font !== null);
        foreach (Clusters::each($piece->text) as $cluster) {
            $width = $this->measurer->width($cluster, $piece->font, $piece->box->style);
            yield $this->at($piece, new InlinePiece(InlinePieceKind::Text, $piece->box, $cluster, $width, $piece->font));
        }
    }

    /** Whether the start of $next belongs to the last cluster of $previous. */
    private function joins(string $previous, string $next): bool
    {
        $end = 0;
        foreach (Clusters::split($previous.(Clusters::split(mb_substr($next, 0, 16, 'UTF-8'))[0] ?? '')) as $cluster) {
            $end += strlen($cluster);
            if ($end >= strlen($previous)) {
                break;
            }
        }

        return $end > strlen($previous);
    }

    /** @param list<InlinePiece> $pending */
    private function attach(InlineWord $word, array &$pending): void
    {
        foreach ($pending as $piece) {
            $word->add($piece);
        }
        $pending = [];
    }

    /** Gives a part of a piece the level of the whole. */
    private function at(InlinePiece $whole, InlinePiece $part): InlinePiece
    {
        $part->level = $whole->level;
        $part->base = $whole->base;

        return $part;
    }

    /** Adds text that has no break opportunity inside: characters, then possibly spaces. */
    private function addText(InlineWord $word, InlinePiece $whole, string $text): void
    {
        $box = $whole->box;
        $style = $box->style;
        $body = rtrim($text, ' ');
        if ($body !== '') {
            $last = null;
            foreach ($this->measurer->runs($body, $style) as $run) {
                $visible = str_replace(["\u{00AD}", "\u{200B}"], '', $run['text']);
                // Whether a font draws a variation selector is not known here, and each one
                // drawn would be letter-spaced, so spaced text goes without them.
                if ($style->letterSpacing !== 0.0) {
                    $visible = preg_replace('/[\x{FE00}-\x{FE0F}\x{E0100}-\x{E01EF}]/u', '', $visible) ?? $visible;
                }
                $width = $visible === '' ? 0.0 : $this->measurer->width($visible, $run['font'], $style);
                $last = new InlinePiece(InlinePieceKind::Text, $box, $visible, $width, $run['font']);
                if ($whole->level !== null) {
                    $this->at($whole, $last);
                }
                $word->add($last);
            }
            if ($last !== null && $last->font !== null && str_ends_with($body, "\u{00AD}")) {
                $word->hyphen = $last;
                $word->hyphenWidth = $this->measurer->width('-', $last->font, $style);
            }
        }
        $spaces = substr($text, strlen($body));
        if ($spaces !== '') {
            foreach ($this->measurer->runs($spaces, $style) as $run) {
                $width = $this->measurer->width($run['text'], $run['font'], $style);
                $space = new InlinePiece(InlinePieceKind::Space, $box, $run['text'], $width, $run['font']);
                $word->add($whole->level === null ? $space : $this->at($whole, $space));
            }
        }
    }
}
