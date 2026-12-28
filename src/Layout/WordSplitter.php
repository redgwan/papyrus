<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Text\LineBreakOpportunities;

/** Cuts pieces into measured words. Generators keep memory flat for very long paragraphs. */
final class WordSplitter
{
    /** Bytes of an overlong word handled at a time */
    private const int CHUNK = 1024;

    /** Ends in a virama of a script whose Indic_Conjunct_Break is Linker */
    private const string LINKED = '/[\x{094D}\x{09CD}\x{0ACD}\x{0B4D}\x{0C4D}\x{0D4D}][\p{M}\x{200D}]*$/u';

    /** Starts with a consonant of one of those scripts */
    private const string CONSONANT = '/^[\x{0915}-\x{0939}\x{0958}-\x{095F}\x{0978}-\x{097F}'
        .'\x{0995}-\x{09A8}\x{09AA}-\x{09B0}\x{09B2}\x{09B6}-\x{09B9}\x{09DC}\x{09DD}\x{09DF}\x{09F0}\x{09F1}'
        .'\x{0A95}-\x{0AA8}\x{0AAA}-\x{0AB0}\x{0AB2}\x{0AB3}\x{0AB5}-\x{0AB9}\x{0AF9}'
        .'\x{0B15}-\x{0B28}\x{0B2A}-\x{0B30}\x{0B32}\x{0B33}\x{0B35}-\x{0B39}\x{0B5C}\x{0B5D}\x{0B5F}\x{0B71}'
        .'\x{0C15}-\x{0C28}\x{0C2A}-\x{0C39}\x{0C58}-\x{0C5A}\x{0D15}-\x{0D3A}]/u';

    public function __construct(private readonly TextMeasurer $measurer)
    {
    }

    /**
     * @param  list<InlinePiece>  $pieces
     * @return \Generator<int, InlineWord>
     */
    public function words(array $pieces, Box $block): \Generator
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
        $space = false;
        // Open inline boxes, and how many of them also hold the previous content: the
        // white-space of that common ancestor governs a break between two elements.
        $boxes = [$block];
        $common = 0;
        foreach ($pieces as $piece) {
            switch ($piece->kind) {
                case InlinePieceKind::Open:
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
                case InlinePieceKind::Break:
                    $at += ($marked[$at] ?? '') === LineBreakOpportunities::MARK ? 2 : 1;
                    $this->attach($word, $pending);
                    $word->forced = true;
                    $word->dropHyphen();
                    yield $word;
                    $word = new InlineWord;
                    $wraps = $space = false;
                    $common = count($boxes) - 1;
                    break;
                default:
                    $length = $piece->kind === InlinePieceKind::Image ? 3 : strlen($piece->text);
                    $first = true;
                    while ($length > 0) {
                        if ($marked[$at] === LineBreakOpportunities::MARK) {
                            $at++;
                            // Spaces decide for themselves whether the line may wrap after them.
                            $allowed = $first && ! $space ? InlinePiece::allowsWrap($boxes[$common]) : $wraps;
                            if ($allowed && $word->pieces !== []) {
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
                        $space = $marked[$at + $size - 1] === ' ';
                        $at += $size;
                        $length -= $size;
                        $wraps = $piece->wraps();
                        $first = false;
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
     * overflow-wrap allows it. Every word returned but the last fills a line.
     *
     * @return \Generator<int, InlineWord>
     */
    public function breakWord(InlineWord $word, float $first, float $width): \Generator
    {
        $limit = $first;
        $part = new InlineWord;
        $filled = false;
        // Text of one box and font, gathered into one piece
        $run = [];
        $size = 0.0;
        foreach ($this->atoms($word) as [$atom, $splittable]) {
            $advance = array_sum(array_column($atom, 'width'));
            if ($splittable && $filled && $part->width + $size + $advance > $limit + 0.01) {
                $this->gather($part, $run, $size);
                yield $part;
                $part = new InlineWord;
                $limit = $width;
                $filled = false;
            }
            foreach ($atom as $piece) {
                $isText = $piece->kind === InlinePieceKind::Text;
                if ($run !== [] && (! $isText || $run[0]->box !== $piece->box || $run[0]->font !== $piece->font)) {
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
        yield $part;
    }

    /** @param list<InlinePiece> $run */
    private function gather(InlineWord $part, array &$run, float &$size): void
    {
        if ($run === []) {
            return;
        }
        $text = implode('', array_column($run, 'text'));
        $part->add(new InlinePiece(InlinePieceKind::Text, $run[0]->box, $text, $size, $run[0]->font));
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
            if ($piece->kind === InlinePieceKind::Close) {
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
        foreach ($this->clusters($piece->text) as $cluster) {
            $width = $this->measurer->width($cluster, $piece->font, $piece->box->style);
            yield new InlinePiece(InlinePieceKind::Text, $piece->box, $cluster, $width, $piece->font);
        }
    }

    /** Whether the start of $next belongs to the last cluster of $previous. */
    private function joins(string $previous, string $next): bool
    {
        preg_match_all('/\X/u', $previous, $matches);
        preg_match('/^\X/u', $next, $start);
        $last = $matches[0] === [] ? '' : $matches[0][count($matches[0]) - 1];

        return preg_match('/^\X$/u', $last.($start[0] ?? '')) === 1
            || (preg_match(self::LINKED, $previous) === 1 && preg_match(self::CONSONANT, $next) === 1);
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
                // Whether a font draws a variation selector is not known here, and each one
                // drawn would be letter-spaced, so spaced text goes without them.
                if ($style->letterSpacing !== 0.0) {
                    $visible = preg_replace('/[\x{FE00}-\x{FE0F}\x{E0100}-\x{E01EF}]/u', '', $visible) ?? $visible;
                }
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
            $clusters = [];
            $previous = null;
            foreach ($matches[0] as $cluster) {
                // PCRE lacks rule GB9c of UAX #29: a virama ties the next consonant to it.
                if ($previous !== null && strlen($previous) < self::CHUNK
                    && preg_match(self::LINKED, $previous) === 1 && preg_match(self::CONSONANT, $cluster) === 1) {
                    $previous .= $cluster;

                    continue;
                }
                if ($previous !== null) {
                    $clusters[] = $previous;
                }
                $previous = $cluster;
            }
            // The last cluster may go on in the next chunk.
            $carry = (string) $previous;
            yield from $clusters;
        }
        if ($carry !== '') {
            yield $carry;
        }
    }
}
