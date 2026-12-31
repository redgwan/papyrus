<?php

declare(strict_types=1);

namespace Papyrus\Pdf;

use Papyrus\Budget;
use Papyrus\PapyrusException;
use Papyrus\Pdf\Engine\Font\Ttf\TtfFile;
use Papyrus\Pdf\Engine\PdfFont;
use Papyrus\Text\Clusters;
use Papyrus\Text\Font;
use Papyrus\Text\FontBudget;
use Papyrus\Text\GlyphRun;
use Papyrus\Text\Shaping\ShapedGlyph;
use Papyrus\Text\Shaping\Shaper;

/** A TrueType or OpenType face, measured exactly as php-pdf draws it. */
final class PhpPdfFont implements Font
{
    /** Enough for the different words of a long table, which is laid out twice to count its pages */
    private const CACHE_MAX = 16_384;

    /** Longer strings rarely repeat, and as cache keys they would add up. */
    private const CACHEABLE = 48;

    /** Only used to measure: measuring marks glyphs as used, so documents get their own instance. */
    private readonly PdfFont $measurer;

    /** @var array<string, float|int> Advance in 1000/em units */
    private array $widths = [];

    private ?Shaper $shaper = null;

    /** Metrics beyond this many em are taken as damage, not design. */
    private const MAX_METRIC_EM = 4;

    /** @var array{int, int, int}|null Ascent, descent and line gap in font units */
    private ?array $vertical = null;

    /** Printable ASCII characters the font has glyphs for */
    private ?string $plain = null;

    /** The characters of $plain that may begin a ligature */
    private string $joining = '';

    /** @var array<string, int> Advances of the characters of $plain in 1000/em units */
    private array $advances = [];

    /** @var array<string, int> Kerning to subtract between two characters of $plain, as far as met */
    private array $kerning = [];

    public function __construct(private readonly TtfFile $ttf, private readonly ?FontBudget $budget = null)
    {
        $this->measurer = $this->createPdfFont();
    }

    private const MAX_CHECKED = 256;

    /** @var array<string, int> Files that passed FontGuard, with what it estimated */
    private static array $checked = [];

    /**
     * @param string     $source A file path, or the font file itself when $isBytes is true
     * @param FontBudget $budget Shared by the fonts of one document
     *
     * @throws PapyrusException when the font is unreadable, damaged or out of proportion
     */
    public static function load(string $source, bool $isBytes = false, ?FontBudget $budget = null): self
    {
        return self::guarded(static function () use ($source, $isBytes, $budget): self {
            if ($isBytes) {
                self::charge($budget, FontGuard::check($source));
                $ttf = new TtfFile($source);
            } else {
                $key = $source.'@'.filemtime($source).':'.filesize($source);
                if (!isset(self::$checked[$key])) {
                    if (count(self::$checked) >= self::MAX_CHECKED) {
                        self::$checked = [];
                    }
                    self::$checked[$key] = FontGuard::check((string) file_get_contents($source));
                }
                // The bundled fonts are always there to fall back on.
                if (!str_starts_with($source, dirname(__DIR__, 2).'/resources/fonts/')) {
                    self::charge($budget, self::$checked[$key]);
                }
                $ttf = TtfFile::fromFile($source);
            }
            // php-pdf parses these on first use; do it while the font can still be refused.
            $ttf->kerningTable();
            $ttf->ligatures();
            $ttf->singleSubstitutionsForFeature('rphf');

            return new self($ttf, $budget);
        });
    }

    private static function charge(?FontBudget $budget, int $memory): void
    {
        if ($budget === null) {
            return;
        }
        if ($memory > $budget->memory) {
            throw new \RuntimeException('the fonts of this document would take too much memory');
        }
        $budget->memory -= $memory;
    }

    /**
     * Runs php-pdf font code, turning its warnings and errors into a PapyrusException.
     *
     * @internal
     *
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    public static function guarded(\Closure $work): mixed
    {
        set_error_handler(
            static fn (int $level, string $message): never => throw new \ErrorException($message, 0, $level),
            E_WARNING | E_NOTICE,
        );
        try {
            return $work();
        } catch (PapyrusException $error) {
            throw $error;
        } catch (\Throwable $error) {
            throw new PapyrusException('The font could not be processed: '.$error->getMessage(), 0, $error);
        } finally {
            restore_error_handler();
        }
    }

    /** A font object for one document, so that its subset holds only that document's glyphs. */
    public function createPdfFont(): PdfFont
    {
        $font = new PdfFont($this->ttf);
        // Layout orders right-to-left text and the shaper forms it, so php-pdf must do neither.
        $font->disableBidi();
        $font->disableArabicShaping();

        return $font;
    }

    /**
     * The glyphs of text in a script that needs shaping, or that is shown from right to left;
     * null for text php-pdf can lay out. Without $rtl the script of the text says which way it
     * runs, which is what measuring needs.
     *
     * @internal
     */
    public function glyphs(string $text, ?bool $rtl = null): ?GlyphRun
    {
        if ($rtl !== true && !Shaper::handles($text)) {
            return null;
        }
        $text = implode('', $this->segments($text));

        return self::guarded(function () use ($text, $rtl): GlyphRun {
            $this->shaper ??= new Shaper($this->ttf->bytes(), $this->budget);
            // Only an override gives a right-to-left script an even level, and then it is obeyed.
            $glyphs = $this->shaper->shape($text, $rtl);

            return $this->withoutEdgeJoiners($text, $glyphs);
        });
    }

    /**
     * A zero width joiner at an end of a run only chooses the form of its neighbour: it is not
     * drawn, and not copied either.
     *
     * @param list<ShapedGlyph> $glyphs
     */
    private function withoutEdgeJoiners(string $text, array $glyphs): GlyphRun
    {
        $joiner = "\u{200D}";
        $space = $this->ttf->glyphIdForChar(0x20);
        $leading = str_starts_with($text, $joiner) && strlen($text) > 3;
        $trailing = str_ends_with($text, $joiner) && strlen($text) > ($leading ? 6 : 3);
        if (!$leading && !$trailing) {
            return new GlyphRun($text, $glyphs);
        }
        $last = $trailing ? max([0, ...array_map(static fn (ShapedGlyph $glyph): int => $glyph->cluster, $glyphs)]) : -1;
        $kept = [];
        $dropped = false;
        foreach ($glyphs as $glyph) {
            if ($leading && $glyph->cluster === 0) {
                continue;
            }
            if ($glyph->cluster === $last && !$dropped && $glyph->gid === $space && $glyph->advance === 0) {
                $dropped = true;

                continue;
            }
            $kept[] = $leading
                ? new ShapedGlyph($glyph->gid, $glyph->advance, $glyph->xOffset, $glyph->yOffset, $glyph->cluster - 3)
                : $glyph;
        }

        return new GlyphRun(substr($text, $leading ? 3 : 0, strlen($text) - ($leading ? 3 : 0) - ($trailing ? 3 : 0)), $kept);
    }

    public function letters(string $text): int
    {
        $letters = 0;
        foreach (Clusters::chunks($text) as $chunk) {
            $letters += $this->chunkLetters($chunk);
        }

        return $letters;
    }

    private function chunkLetters(string $text): int
    {
        $run = $this->glyphs($text);

        return $run === null ? mb_strlen($text, 'UTF-8') : count($run->clusters());
    }

    public function width(string $text, float $size): float
    {
        $units = $this->widths[$text] ?? null;
        if ($units === null) {
            $units = 0;
            foreach (Clusters::chunks($text) as $chunk) {
                $units += $this->units($chunk);
            }
            if (strlen($text) <= self::CACHEABLE) {
                if (count($this->widths) >= self::CACHE_MAX) {
                    // Dropping one at a time would make PHP search past all the dropped ones each time.
                    $this->widths = array_slice($this->widths, intdiv(self::CACHE_MAX, 2), null, true);
                }
                $this->widths[$text] = $units;
            }
        }

        return $units * $size / 1000;
    }

    /** The advance of one chunk in 1000/em units */
    private function units(string $text): float|int
    {
        Budget::check();
        if ($this->isPlain($text) && strcspn($text, $this->joining) === strlen($text)) {
            return $this->plainAdvance($text);
        }
        $run = $this->glyphs($text);
        if ($run !== null) {
            return $run->width($this->ttf->unitsPerEm(), 1000);
        }
        $units = 0;
        foreach ($this->segments($text) as $segment) {
            $units += $this->advance($segment);
        }

        return $units;
    }

    /** advance() for plain text without ligatures, where every character is one glyph. */
    private function plainAdvance(string $text): int
    {
        $units = 0;
        $previous = '';
        for ($i = 0, $length = strlen($text); $i < $length; $i++) {
            $char = $text[$i];
            $units += $this->advances[$char];
            if ($previous !== '') {
                $units -= $this->kerning[$previous.$char] ??= self::guarded(fn (): int => $this->measurer->kerningPdfUnits(
                    $this->ttf->glyphIdForChar(ord($previous)),
                    $this->ttf->glyphIdForChar(ord($char)),
                ));
            }
            $previous = $char;
        }

        return $units;
    }

    /** The sum of what clusters() gives, without the source text of each glyph. */
    private function advance(string $segment): int
    {
        return self::guarded(function () use ($segment): int {
            $units = 0;
            $previous = null;
            foreach ($this->measurer->shapedGlyphs($segment) as ['gid' => $gid]) {
                $units += $gid === 0 ? 1000 : $this->measurer->widthOfGlyphPdfUnits($gid);
                $units -= $previous === null ? 0 : $this->measurer->kerningPdfUnits($previous, $gid);
                $previous = $gid;
            }

            return $units;
        });
    }

    public function unitsPerEm(): int
    {
        return $this->ttf->unitsPerEm();
    }

    public function glyphCount(): int
    {
        return $this->ttf->numGlyphs();
    }

    /** The advance width of a glyph in font units, as the font's metrics give it, without kerning. */
    public function glyphAdvance(int $gid): int
    {
        return $this->ttf->advanceWidth($gid);
    }

    public function ascent(float $size): float
    {
        return $this->verticalMetrics()[0] * $size / $this->ttf->unitsPerEm();
    }

    public function descent(float $size): float
    {
        return $this->verticalMetrics()[1] * $size / $this->ttf->unitsPerEm();
    }

    public function lineGap(float $size): float
    {
        return $this->verticalMetrics()[2] * $size / $this->ttf->unitsPerEm();
    }

    /**
     * Chosen as browsers do: OS/2 typo metrics if the font sets USE_TYPO_METRICS, else hhea,
     * and where those are empty the typo and then the Windows metrics.
     *
     * @return array{int, int, int}
     */
    private function verticalMetrics(): array
    {
        if ($this->vertical !== null) {
            return $this->vertical;
        }
        $hhea = [$this->ttf->ascent(), $this->ttf->descent(), $this->signed('hhea', 8)];
        $typo = [$this->signed('OS/2', 68), $this->signed('OS/2', 70), $this->signed('OS/2', 72)];
        $win = [$this->signed('OS/2', 74) & 0xFFFF, $this->signed('OS/2', 76) & 0xFFFF, 0];
        $preferred = ($this->signed('OS/2', 62) & 0x80) !== 0 ? [$typo, $hhea, $win] : [$hhea, $typo, $win];
        $unitsPerEm = $this->ttf->unitsPerEm();
        $limit = self::MAX_METRIC_EM * $unitsPerEm;
        foreach ($preferred as [$ascent, $descent, $gap]) {
            // Some fonts give the descender the wrong sign.
            $ascent = max(0, min($limit, $ascent));
            $descent = min($limit, abs($descent));
            if ($ascent + $descent > 0) {
                return $this->vertical = [$ascent, $descent, max(0, min($limit, $gap))];
            }
        }

        return $this->vertical = [(int) round(0.8 * $unitsPerEm), (int) round(0.2 * $unitsPerEm), 0];
    }

    /** A 16-bit field of a table, or 0 if the font does not reach that far. */
    private function signed(string $table, int $offset): int
    {
        $info = $this->ttf->tableInfo($table);
        if ($info === null || $info['length'] < $offset + 2) {
            return 0;
        }
        $bytes = substr($this->ttf->rawBytes(), $info['offset'] + $offset, 2);
        if (strlen($bytes) < 2) {
            return 0;
        }
        $value = (ord($bytes[0]) << 8) | ord($bytes[1]);

        return $value >= 0x8000 ? $value - 0x10000 : $value;
    }

    public function supports(string $text): bool
    {
        if ($this->isPlain($text)) {
            return true;
        }
        // Controls are drawn as spaces; soft hyphens and variation selectors may be left out.
        $visible = preg_replace('/[\p{Cc}\x{AD}\x{FE00}-\x{FE0F}\x{E0100}-\x{E01EF}]+/u', '', mb_scrub($text, 'UTF-8')) ?? '';
        for ($offset = 0, $length = strlen($visible); $offset < $length; $offset += strlen($part)) {
            $part = mb_strcut($visible, $offset, 4096, 'UTF-8');
            foreach (mb_str_split($part, 1, 'UTF-8') as $char) {
                if ($this->ttf->glyphIdForChar((int) mb_ord($char, 'UTF-8')) === 0) {
                    return false;
                }
            }
        }

        return true;
    }

    /** Finds the printable ASCII characters the font has, with what is needed to measure them. */
    private function readPlain(): string
    {
        $plain = '';
        $ligatures = $this->ttf->ligatures();
        for ($code = 0x20; $code < 0x7F; $code++) {
            $glyph = $this->ttf->glyphIdForChar($code);
            if ($glyph !== 0) {
                $plain .= chr($code);
                $this->joining .= $ligatures !== null && $ligatures->startsWith($glyph) ? chr($code) : '';
                $this->advances[chr($code)] = $this->measurer->widthOfGlyphPdfUnits($glyph);
            }
        }

        return $plain;
    }

    /** Whether the text is printable ASCII the font has glyphs for, which needs no preparation. */
    private function isPlain(string $text): bool
    {
        $this->plain ??= self::guarded($this->readPlain(...));

        return strspn($text, $this->plain) === strlen($text);
    }

    /**
     * The text as it must be drawn, in pieces that are shaped separately: valid UTF-8 with
     * no control characters or soft hyphens, and nothing missing that can be left out.
     *
     * @internal
     *
     * @return list<string>
     */
    public function segments(string $text): array
    {
        if ($this->isPlain($text)) {
            return $text === '' ? [] : [$text];
        }
        // A soft hyphen is invisible; the line builder adds a real one where it breaks.
        $clean = preg_replace(['/\p{Cc}/u', '/\x{AD}/u'], [' ', ''], mb_scrub($text, 'UTF-8')) ?? '';
        // A space the font lacks becomes a plain one, a variation selector it lacks is dropped.
        $clean = preg_replace_callback(
            '/[\p{Z}\x{FE00}-\x{FE0F}\x{E0100}-\x{E01EF}]/u',
            fn (array $m): string => $this->ttf->glyphIdForChar((int) mb_ord($m[0], 'UTF-8')) !== 0
                ? $m[0]
                : (preg_match('/\p{Z}/u', $m[0]) === 1 ? ' ' : ''),
            $clean,
        ) ?? '';

        // php-pdf miscounts a ligature glyph typed directly in a string that also forms it.
        return preg_split('/([\x{FB00}-\x{FB06}])/u', $clean, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * One entry per glyph: its source text, advance, and the kerning to subtract before it.
     *
     * @internal
     *
     * @return list<array{text: string, length: int, advance: int, kern: int}>
     */
    public function clusters(string $segment): array
    {
        return self::guarded(function () use ($segment): array {
            $clusters = [];
            $previous = null;
            foreach ($this->measurer->shapedGlyphs($segment) as ['gid' => $gid, 'sourceCps' => $codepoints]) {
                $clusters[] = [
                    'text' => implode('', array_map(static fn (int $cp): string => (string) mb_chr($cp, 'UTF-8'), $codepoints)),
                    'length' => count($codepoints),
                    // php-pdf writes no width for .notdef, so readers use the default of 1000.
                    'advance' => $gid === 0 ? 1000 : $this->measurer->widthOfGlyphPdfUnits($gid),
                    'kern' => $previous === null ? 0 : $this->measurer->kerningPdfUnits($previous, $gid),
                ];
                $previous = $gid;
            }

            return $clusters;
        });
    }
}
