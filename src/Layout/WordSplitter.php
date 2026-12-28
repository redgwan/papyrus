<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Text\LineBreakOpportunities;

/** Cuts pieces into measured words. Generators keep memory flat for very long paragraphs. */
final class WordSplitter
{
    /** Bytes of an overlong word handled at a time */
    private const int CHUNK = 1024;

    public function __construct(private readonly TextMeasurer $measurer)
    {
    }

    /**
     * @param  list<InlinePiece>  $pieces
     * @return \Generator<int, InlineWord>
     */
    public function words(array $pieces): \Generator
    {
        $flat = '';
        foreach ($pieces as $piece) {
            $flat .= match ($piece->kind) {
                InlinePieceKind::Text => $piece->text,
                InlinePieceKind::Image => "\u{FFFC}",
                InlinePieceKind::Break => "\n",
                default => '',
            };
        }
        $marked = LineBreakOpportunities::mark($flat);
        unset($flat);

        $at = 0;
        $word = new InlineWord;
        // Opening edges wait for what follows them, so they move to the next line with it.
        $pending = [];
        // Whether the content before the current position allows a break after it
        $wraps = false;
        foreach ($pieces as $piece) {
            switch ($piece->kind) {
                case InlinePieceKind::Open:
                    $pending[] = $piece;
                    break;
                case InlinePieceKind::Close:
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
                    yield $word;
                    $word = new InlineWord;
                    $wraps = false;
                    break;
                default:
                    $length = $piece->kind === InlinePieceKind::Image ? 3 : strlen($piece->text);
                    while ($length > 0) {
                        if ($marked[$at] === LineBreakOpportunities::MARK) {
                            $at++;
                            if ($wraps && $word->pieces !== []) {
                                yield $word;
                                $word = new InlineWord;
                            }
                        }
                        $size = strcspn($marked, LineBreakOpportunities::MARK, $at, $length);
                        $this->attach($word, $pending);
                        if ($piece->kind === InlinePieceKind::Image) {
                            $word->add($piece);
                        } else {
                            $this->addText($word, $piece->box, substr($marked, $at, $size));
                        }
                        $at += $size;
                        $length -= $size;
                        $wraps = $piece->wraps();
                    }
            }
        }
        $this->attach($word, $pending);
        if ($word->pieces !== []) {
            yield $word;
        }
    }

    /**
     * Splits a word that is wider than a whole line between grapheme clusters, where
     * overflow-wrap allows it. Every word returned but the last fills a line.
     *
     * @return \Generator<int, InlineWord>
     */
    public function breakWord(InlineWord $word, float $first, float $width): \Generator
    {
        $limit = $first;
        $part = new InlineWord;
        $pending = [];
        $filled = false;
        foreach ($word->pieces as $piece) {
            $style = $piece->box->style;
            if ($piece->kind === InlinePieceKind::Open) {
                $pending[] = $piece;
                continue;
            }
            if ($piece->kind !== InlinePieceKind::Text || ! $style->breakWords || ! $piece->wraps() || $piece->font === null) {
                $this->attach($part, $pending);
                $part->add($piece);
                $filled = $filled || $piece->kind === InlinePieceKind::Text || $piece->kind === InlinePieceKind::Image;
                continue;
            }
            $text = '';
            $size = 0.0;
            foreach ($this->clusters($piece->text) as $cluster) {
                $advance = $this->measurer->width($cluster, $piece->font, $style);
                $edges = array_sum(array_column($pending, 'width'));
                if ($filled && $part->width + $size + $edges + $advance > $limit + 0.01) {
                    if ($text !== '') {
                        $part->add(new InlinePiece(InlinePieceKind::Text, $piece->box, $text, $size, $piece->font));
                    }
                    yield $part;
                    $part = new InlineWord;
                    $limit = $width;
                    $text = '';
                    $size = 0.0;
                }
                if ($pending !== []) {
                    $this->attach($part, $pending);
                }
                $text .= $cluster;
                $size += $advance;
                $filled = true;
            }
            $part->add(new InlinePiece(InlinePieceKind::Text, $piece->box, $text, $size, $piece->font));
        }
        $this->attach($part, $pending);
        $part->forced = $word->forced;
        if ($word->hyphen !== null) {
            // The piece that takes the hyphen may have been replaced by its last part.
            $texts = array_filter($part->pieces, static fn (InlinePiece $piece): bool => $piece->kind === InlinePieceKind::Text);
            $part->hyphen = $texts === [] ? null : $texts[array_key_last($texts)];
            $part->hyphenWidth = $word->hyphenWidth;
        }
        yield $part;
    }

    /** @param list<InlinePiece> $pending */
    private function attach(InlineWord $word, array &$pending): void
    {
        foreach ($pending as $piece) {
            $word->add($piece);
        }
        $pending = [];
    }

    /** Adds text that has no break opportunity inside: characters, then possibly spaces. */
    private function addText(InlineWord $word, Box $box, string $text): void
    {
        $style = $box->style;
        $body = rtrim($text, ' ');
        if ($body !== '') {
            $last = null;
            foreach ($this->measurer->runs($body, $style) as $run) {
                $visible = str_replace(["\u{00AD}", "\u{200B}"], '', $run['text']);
                $width = $visible === '' ? 0.0 : $this->measurer->width($visible, $run['font'], $style);
                $last = new InlinePiece(InlinePieceKind::Text, $box, $visible, $width, $run['font']);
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
                $word->add(new InlinePiece(InlinePieceKind::Space, $box, $run['text'], $width, $run['font']));
            }
        }
    }

    /** @return \Generator<int, string> Grapheme clusters */
    private function clusters(string $text): \Generator
    {
        $length = strlen($text);
        $carry = '';
        for ($offset = 0; $offset < $length; $offset += strlen($chunk)) {
            $chunk = mb_strcut($text, $offset, self::CHUNK, 'UTF-8');
            preg_match_all('/\X/u', $carry.$chunk, $matches);
            $clusters = $matches[0];
            // The last cluster may go on in the next chunk.
            $carry = (string) array_pop($clusters);
            yield from $clusters;
        }
        if ($carry !== '') {
            yield $carry;
        }
    }
}
