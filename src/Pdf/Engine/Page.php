<?php

declare(strict_types=1);

namespace Papyrus\Pdf\Engine;

use Papyrus\Pdf\Engine\Image\PdfImage;
use Papyrus\Pdf\Engine\Style\Orientation;
use Papyrus\Pdf\Engine\Style\PaperSize;
use Papyrus\Text\GlyphRun;

/**
 * Single PDF page with accumulated draw commands.
 *
 * Scope: text + simple shapes + images, all on absolute-positioned
 * coordinates. No layout / wrapping / line-breaking — that is handled by
 * the Layout Engine.
 *
 * Coordinate system: PDF origin = lower-left corner. X grows rightward,
 * Y grows upward. Unit is 1 pt (1/72 inch).
 *
 * Used via Document::addPage():
 *
 *   $doc = Document::new(PaperSize::A4);
 *   $page = $doc->addPage();
 *   $page->showEmbeddedText('Hello', 72, 720, $font, 12);
 */
final class Page
{
    /** In 1000/em; a reader takes a gap of about 100 for a space */
    private const EDGE_TOLERANCE = 30;

    /** Accumulates content stream commands — deferred render on toBytes(). */
    private ContentStream $stream;

    /** @var array<string, PdfFont> name → embedded font */
    private array $embeddedFonts = [];

    /** @var array<string, PdfImage> name → image */
    private array $images = [];

    /** @var array<string, PdfExtGState> name → extGState */
    private array $extGStates = [];

    private int $extGStateCounter = 0;

    /** Per-page MCID counter (monotone increment). */
    private int $mcidCounter = 0;

    /** @var array<string, PdfPattern> name → pattern */
    private array $patterns = [];

    private int $patternCounter = 0;

    /** @var array<string, PdfTilingPattern> name → tiling pattern */
    private array $tilingPatterns = [];

    private int $tilingPatternCounter = 0;

    /** @var list<array{FormXObject, array{float, float, float, float, float, float}, float, bool}> */
    private array $forms = [];

    /** Page rotation in degrees (0, 90, 180, 270). */
    private int $rotation = 0;

    /** @var array{0:float,1:float,2:float,3:float}|null /CropBox [llx lly urx ury]. */
    private ?array $cropBox = null;

    /** @var array{0:float,1:float,2:float,3:float}|null /BleedBox. */
    private ?array $bleedBox = null;

    /** @var array{0:float,1:float,2:float,3:float}|null /TrimBox. */
    private ?array $trimBox = null;

    /** @var array{0:float,1:float,2:float,3:float}|null /ArtBox. */
    private ?array $artBox = null;

    /**
     * Set page rotation. Multiple of 90.
     */
    public function setRotation(int $degrees): self
    {
        $normalized = (($degrees % 360) + 360) % 360;
        if ($normalized % 90 !== 0) {
            throw new \InvalidArgumentException('Page rotation must be multiple of 90');
        }
        $this->rotation = $normalized;

        return $this;
    }

    public function rotation(): int
    {
        return $this->rotation;
    }

    /**
     * Set /CropBox (visible/printable area). All values in PDF
     * points in bottom-left origin coordinate system. Spec: §14.11.2.
     */
    public function setCropBox(float $llx, float $lly, float $urx, float $ury): self
    {
        $this->cropBox = [$llx, $lly, $urx, $ury];

        return $this;
    }

    /**
     * Set /BleedBox (printed area incl. bleed past trim).
     */
    public function setBleedBox(float $llx, float $lly, float $urx, float $ury): self
    {
        $this->bleedBox = [$llx, $lly, $urx, $ury];

        return $this;
    }

    /**
     * Set /TrimBox (final trimmed page after print finishing).
     */
    public function setTrimBox(float $llx, float $lly, float $urx, float $ury): self
    {
        $this->trimBox = [$llx, $lly, $urx, $ury];

        return $this;
    }

    /**
     * Set /ArtBox (extent of meaningful artistic content).
     */
    public function setArtBox(float $llx, float $lly, float $urx, float $ury): self
    {
        $this->artBox = [$llx, $lly, $urx, $ury];

        return $this;
    }

    /** @return array{0:float,1:float,2:float,3:float}|null */
    public function cropBox(): ?array
    {
        return $this->cropBox;
    }

    /** @return array{0:float,1:float,2:float,3:float}|null */
    public function bleedBox(): ?array
    {
        return $this->bleedBox;
    }

    /** @return array{0:float,1:float,2:float,3:float}|null */
    public function trimBox(): ?array
    {
        return $this->trimBox;
    }

    /** @return array{0:float,1:float,2:float,3:float}|null */
    public function artBox(): ?array
    {
        return $this->artBox;
    }

    /**
     * Tab navigation order through the annotations of the page.
     *
     * Values per PDF spec §12.5:
     *  - 'R' (row): top-to-bottom, left-to-right (visual default)
     *  - 'C' (column): left-to-right, top-to-bottom by column
     *  - 'S' (structure): follow Tagged PDF struct tree (PDF/UA recommends)
     */
    private ?string $tabOrder = null;

    public function setTabOrder(string $order): self
    {
        if (! in_array($order, ['R', 'C', 'S'], true)) {
            throw new \InvalidArgumentException("Tab order must be 'R', 'C' or 'S', got '$order'");
        }
        $this->tabOrder = $order;

        return $this;
    }

    public function tabOrder(): ?string
    {
        return $this->tabOrder;
    }

    public function nextMcid(): int
    {
        return $this->mcidCounter++;
    }

    /**
     * Link annotations accumulated on this page.
     *
     * @var list<array{kind: 'uri'|'internal'|'named'|'javascript'|'launch', x1: float, y1: float, x2: float, y2: float, target: string, contents: ?string}>
     */
    private array $linkAnnotations = [];

    private int $fontCounter = 0;

    private int $imageCounter = 0;

    /**
     * @param  array{0: float, 1: float}|null  $customDimensionsPt  [widthPt, heightPt]
     *                                                              in portrait orientation; orientation swap applied automatically.
     */
    public function __construct(
        public readonly PaperSize $paperSize,
        public readonly Orientation $orientation = Orientation::Portrait,
        public readonly ?array $customDimensionsPt = null,
    ) {
        $this->stream = new ContentStream;
    }

    /**
     * Draws a form with this matrix and opacity, beneath or above everything else on the page.
     * Forms on one side are drawn in the order they were placed.
     *
     * @param  array{float, float, float, float, float, float}  $matrix
     */
    public function placeForm(FormXObject $form, array $matrix, float $opacity = 1.0, bool $behind = false): self
    {
        $this->forms[] = [$form, $matrix, $opacity, $behind];

        return $this;
    }

    /** @return list<array{FormXObject, array{float, float, float, float, float, float}, float, bool}> */
    public function forms(): array
    {
        return $this->forms;
    }

    public function widthPt(): float
    {
        if ($this->customDimensionsPt !== null) {
            return $this->orientation === Orientation::Portrait
                ? $this->customDimensionsPt[0]
                : $this->customDimensionsPt[1];
        }

        return $this->orientation->applyTo($this->paperSize)[0];
    }

    public function heightPt(): float
    {
        if ($this->customDimensionsPt !== null) {
            return $this->orientation === Orientation::Portrait
                ? $this->customDimensionsPt[1]
                : $this->customDimensionsPt[0];
        }

        return $this->orientation->applyTo($this->paperSize)[1];
    }

    /**
     * Show text using embedded TTF font (via PdfFont). Supports Unicode
     * (Cyrillic, Greek, etc).
     *
     * Auto-applies kerning when the font has a GPOS table (Liberation,
     * Noto and most modern fonts). Without kerning falls back to the
     * plain Tj operator.
     */
    public function showEmbeddedText(
        string $text, float $x, float $y, PdfFont $font, float $sizePt,
        ?float $r = null, ?float $g = null, ?float $b = null,
        float $letterSpacingPt = 0,
    ): self {
        $resourceName = $this->registerEmbeddedFont($font);
        $tjOps = $font->encodeTextTjArray($text);
        if (count($tjOps) === 1) {
            $this->stream->textHexString($resourceName, $sizePt, $x, $y, $tjOps[0], $r, $g, $b, $letterSpacingPt);
        } else {
            // Kerning through TJ and spacing through Tc do not combine: TJ moves
            // the glyphs itself already. So when spacing is set we take the
            // simple path — a single hex string with Tc.
            if ($letterSpacingPt !== 0.0) {
                $hex = $font->encodeText($text);
                $this->stream->textHexString($resourceName, $sizePt, $x, $y, $hex, $r, $g, $b, $letterSpacingPt);
            } else {
                // Zero is passed explicitly: `Tc` lives until the next `Tc`, and
                // without a reset this fragment would inherit the spacing of the
                // previous one.
                $this->stream->textTjArray($resourceName, $sizePt, $x, $y, $tjOps, $r, $g, $b, $letterSpacingPt);
            }
        }

        return $this;
    }

    /**
     * Draws glyphs chosen by the caller. Copying gives the run's text: ToUnicode serves a
     * cluster of one glyph, an ActualText span any cluster it cannot describe.
     *
     * A glyph is drawn at the pen plus its offsets, and only its advance moves the pen.
     *
     * @param  float  $y  Baseline
     * @param  float  $letterSpacingPt  Added after each cluster
     */
    public function showGlyphs(
        GlyphRun $run, float $x, float $y, PdfFont $font, float $sizePt,
        float $r = 0, float $g = 0, float $b = 0,
        float $letterSpacingPt = 0,
        bool $unread = false,
        string $readBefore = '',
        bool $rtl = false,
    ): self {
        if ($sizePt <= 0 || $run->glyphs === []) {
            return $this;
        }
        $resourceName = $this->registerEmbeddedFont($font);
        $unitsPerEm = $font->ttf()->unitsPerEm();
        $scale = 1000 / $unitsPerEm;
        $spacing = $letterSpacingPt * 1000 / $sizePt;

        // In 1000/em: where the pen is, and where the PDF's text position is.
        $pen = 0.0;
        $at = 0.0;
        $rise = 0;
        $operations = [];
        $show = static function (int $gid, float $origin, int $up) use ($font, $sizePt, $unitsPerEm, &$at, &$rise, &$operations): void {
            $adjust = round($at - $origin, 3);
            if ($adjust != 0) {
                $operations[] = ['adjust', $adjust];
                $at -= $adjust;
            }
            if ($up !== $rise) {
                $rise = $up;
                $operations[] = ['rise', $up * $sizePt / $unitsPerEm];
            }
            $operations[] = ['glyph', $font->glyphCode($gid)];
            // What the reader moves by: the width in /W, or its default for .notdef.
            $at += $gid === 0 ? 1000 : $font->widthOfGlyphPdfUnits($gid);
        };
        $clusters = $run->clusters();
        // The cluster that the text begins with, wherever it is drawn.
        $head = $readBefore === '' || $rtl ? null : array_reduce($clusters, static fn (int $min, array $c): int => min($min, $c['glyphs'][0]->cluster), PHP_INT_MAX);
        foreach ($clusters as ['text' => $text, 'glyphs' => $glyphs]) {
            // Where ActualText is empty, PDFium reads the glyph all the same; a line end it takes.
            $read = match (true) {
                $unread => "\n",
                $glyphs[0]->cluster === $head => $readBefore.$text,
                default => $text,
            };
            $plain = $read === $text && count($glyphs) === 1 && $font->claimGlyph($glyphs[0]->gid, $text);
            $end = $pen;
            foreach ($glyphs as $glyph) {
                $end += $glyph->advance * $scale;
            }
            // Readers give a span the box from its first glyph to the end of its last. Where
            // offsets would pull that box off the cluster's, a glyph without ink marks the
            // edge, or words would be split.
            $pad = $plain ? null : $font->blankGlyph();
            // MuPDF takes the first glyph of a span for the first character read.
            $isPrefixed = ! $unread && $read !== $text;
            if (!$plain) {
                $operations[] = ['begin', $read];
                $first = $glyphs[0];
                if ($pad !== null && ($isPrefixed || abs($first->xOffset * $scale) > self::EDGE_TOLERANCE || $first->yOffset !== 0)) {
                    $show($pad, $pen, 0);
                }
            }
            foreach ($glyphs as $glyph) {
                if (!$plain) {
                    $font->useGlyph($glyph->gid, $text);
                }
                $show($glyph->gid, $pen + $glyph->xOffset * $scale, $glyph->yOffset);
                $pen += $glyph->advance * $scale;
            }
            if (!$plain) {
                if ($pad !== null && abs($at - $end) > self::EDGE_TOLERANCE) {
                    $show($pad, $end - $font->widthOfGlyphPdfUnits($pad), 0);
                }
                $operations[] = ['end', ''];
            }
            $pen += $spacing;
        }
        // From right to left, what is read before goes right of the text. Readers turn the letters
        // of one span round there, so each gets a span and a place of its own.
        if ($rtl && $readBefore !== '' && ($pad = $font->blankGlyph()) !== null) {
            $from = $pen + (str_ends_with($readBefore, ' ') ? 300 : 0);
            foreach (array_reverse(mb_str_split(rtrim($readBefore), 1, 'UTF-8')) as $i => $character) {
                $operations[] = ['begin', $character];
                $origin = $from + ($font->widthOfGlyphPdfUnits($pad) + 1) * $i;
                $show($pad, $origin, 0);
                $show($pad, $origin + 1, 0);
                $operations[] = ['end', ''];
            }
        }
        $this->stream->glyphs($resourceName, $sizePt, $x, $y, $operations, $r, $g, $b);

        return $this;
    }

    /** See ContentStream::beginActualText(). Added by Papyrus. */
    public function beginActualText(string $text): self
    {
        $this->stream->beginActualText($text);

        return $this;
    }

    public function endActualText(): self
    {
        $this->stream->endActualText();

        return $this;
    }

    public function drawWatermarkEmbedded(
        string $text,
        float $cx,
        float $cy,
        PdfFont $font,
        float $sizePt,
        float $angleRad = -0.7854,
        float $r = 0.88, float $g = 0.88, float $b = 0.88,
        ?float $opacity = null,
    ): self {
        $resourceName = $this->registerEmbeddedFont($font);
        $hex = $font->encodeText($text);
        $gsName = $this->maybeRegisterOpacityGs($opacity);
        if ($gsName !== null) {
            $this->stream->pushGraphicsStateWithGs($gsName);
        }
        $this->stream->rotatedText($resourceName, $sizePt, $cx, $cy, $angleRad, $hex, $r, $g, $b, isHex: true);
        if ($gsName !== null) {
            $this->stream->popGraphicsState();
        }

        return $this;
    }

    /**
     * For opacity ∈ (0, 1) registers an ExtGState and returns its
     * resource name; null/1.0/out-of-range → null (no-op).
     */
    private function maybeRegisterOpacityGs(?float $opacity): ?string
    {
        if ($opacity === null || $opacity >= 1.0) {
            return null;
        }
        $clamped = max(0.0, $opacity);

        return $this->registerExtGState(new PdfExtGState(fillOpacity: $clamped, strokeOpacity: $clamped));
    }

    /** @var array<string, string> name → content of a transparency group, drawn as a form */
    private array $groups = [];

    /** @var list<array{string, array<string, mixed>}> */
    private array $openGroups = [];

    /** Draws what follows, up to endGroup(), into a group of its own; added by Papyrus. */
    public function beginGroup(): void
    {
        $this->openGroups[] = $this->stream->beginCapture();
    }

    /** Paints the group as one object with the given graphics state. */
    public function endGroup(?PdfExtGState $state): void
    {
        $saved = array_pop($this->openGroups) ?? throw new \LogicException('No group is open.');
        $content = $this->stream->endCapture($saved);
        $name = 'Grp'.(count($this->groups) + 1);
        $this->groups[$name] = $content;
        $this->blends = true;
        $gs = $state === null ? '' : '/'.$this->registerExtGState($state)." gs\n";
        // The form starts with what is in force here, and was written for the initial state.
        $this->stream->raw("q\n0 g\n0 G\n0 Tc\n".$gs."/$name Do\nQ\n");
    }

    /**
     * In the order they were closed, so that a group comes after those inside it.
     *
     * @return array<string, string>
     *
     * @internal
     */
    public function groups(): array
    {
        return $this->groups;
    }

    /** @var array<string, PdfShading> name → shading that the sh operator paints */
    private array $shadings = [];

    /** @var array<int, string> spl_object_id of a shading → its name */
    private array $shadingNames = [];

    /** @var array<string, string> hash of key() → name, so that each key is made once */
    private array $extGStateKeys = [];

    /** @var array<int, string> spl_object_id of a state in $extGStates → its name */
    private array $extGStateNames = [];

    /** Set when the page draws with soft masks, blend modes or groups, which need a group colour space */
    private bool $blends = false;

    /** Registers a shading for the sh operator, which follows the matrix in force; added by Papyrus. */
    public function registerShading(PdfShading $shading): string
    {
        // The object is kept in $shadings, so its id stands for it as long as the page lives.
        $id = spl_object_id($shading);
        if (! isset($this->shadingNames[$id])) {
            $name = 'Sh'.(count($this->shadings) + 1);
            $this->shadings[$name] = $shading;
            $this->shadingNames[$id] = $name;
        }

        return $this->shadingNames[$id];
    }

    /**
     * @return array<string, PdfShading>
     *
     * @internal
     */
    public function shadings(): array
    {
        return $this->shadings;
    }

    /** @internal */
    public function blends(): bool
    {
        return $this->blends;
    }

    /**
     * Register shading pattern, return resource name.
     */
    public function registerShadingPattern(PdfPattern $pattern): string
    {
        $name = 'P'.(++$this->patternCounter);
        $this->patterns[$name] = $pattern;

        return $name;
    }

    /**
     * @return array<string, PdfPattern>
     *
     * @internal
     */
    public function patterns(): array
    {
        return $this->patterns;
    }

    /**
     * Fill rectangle with shading pattern.
     */
    public function fillRectWithPattern(float $x, float $y, float $w, float $h, string $patternName): self
    {
        $this->stream->fillRectWithPattern($x, $y, $w, $h, $patternName);

        return $this;
    }

    /**
     * Register a Type 1 tiling pattern; return resource name.
     */
    public function registerTilingPattern(PdfTilingPattern $pattern): string
    {
        $name = 'TP' . (++$this->tilingPatternCounter);
        $this->tilingPatterns[$name] = $pattern;

        return $name;
    }

    /**
     * @return array<string, PdfTilingPattern>
     *
     * @internal
     */
    public function tilingPatterns(): array
    {
        return $this->tilingPatterns;
    }

    /**
     * Fill rectangle with tiling pattern (same content stream ops
     * as shading pattern fill — Pattern color space via `/Pattern cs`).
     */
    public function fillRectWithTilingPattern(float $x, float $y, float $w, float $h, string $patternName): self
    {
        $this->stream->fillRectWithPattern($x, $y, $w, $h, $patternName);

        return $this;
    }

    /**
     * Set line dash pattern for subsequent stroke ops.
     *
     * @param  list<float>  $pattern  alternating on/off lengths
     */
    public function setLineDashPattern(array $pattern, float $phase = 0.0): self
    {
        $this->stream->setLineDashPattern($pattern, $phase);

        return $this;
    }

    /** Reset to solid line. */
    public function resetLineDashPattern(): self
    {
        $this->stream->resetLineDashPattern();

        return $this;
    }

    /**
     * Runs `$draw` with a dash pattern inside its own graphics state
     * (q … Q), so the pattern ends with it. An empty pattern draws solid
     * and adds nothing to the content stream.
     *
     * @param  list<float>  $pattern  alternating on/off lengths
     * @param  callable(): mixed  $draw
     */
    public function withLineDashPattern(array $pattern, float $phase, callable $draw): self
    {
        if ($pattern === []) {
            $draw();

            return $this;
        }
        $this->stream->pushGraphicsState();
        $this->stream->setLineDashPattern($pattern, $phase);
        try {
            $draw();
        } finally {
            $this->stream->popGraphicsState();
        }

        return $this;
    }

    /** Set line cap (0=butt, 1=round, 2=projecting square). */
    public function setLineCap(int $cap): self
    {
        $this->stream->setLineCap($cap);

        return $this;
    }

    /** Set line join (0=miter, 1=round, 2=bevel). */
    public function setLineJoin(int $join): self
    {
        $this->stream->setLineJoin($join);

        return $this;
    }

    /** Set miter limit. */
    public function setMiterLimit(float $limit): self
    {
        $this->stream->setMiterLimit($limit);

        return $this;
    }

    /**
     * Set text rendering mode (0..7). See
     * ContentStream::setTextRenderingMode for the list of modes.
     */
    public function setTextRenderingMode(int $mode): self
    {
        $this->stream->setTextRenderingMode($mode);

        return $this;
    }

    /**
     * Set DeviceCMYK fill color for subsequent fill ops.
     * Effective until next color change or graphics state restore.
     */
    public function setCmykFillColor(float $c, float $m, float $y, float $k): self
    {
        $this->stream->setCmykFillColor($c, $m, $y, $k);

        return $this;
    }

    /**
     * Set DeviceCMYK stroke color.
     */
    public function setCmykStrokeColor(float $c, float $m, float $y, float $k): self
    {
        $this->stream->setCmykStrokeColor($c, $m, $y, $k);

        return $this;
    }

    /**
     * Clip subsequent drawing to a rectangle. Helper wraps
     * push/clip/draw/pop in one operation.
     */
    public function withClipRect(float $x, float $y, float $w, float $h, callable $draw): self
    {
        $this->stream->clipRect($x, $y, $w, $h);
        $draw($this);
        $this->stream->endClip();

        return $this;
    }

    /**
     * Clip subsequent drawing to an arbitrary polygon.
     *
     * @param  list<array{0: float, 1: float}>  $points
     */
    public function withClipPolygon(array $points, callable $draw): self
    {
        $this->stream->clipPolygon($points);
        $draw($this);
        $this->stream->endClip();

        return $this;
    }

    /**
     * Separate fill/stroke opacity registration. Returns gs
     * resource name or null when both opacity values are >= 1.
     */
    public function maybeRegisterFillStrokeOpacityGs(?float $fillOpacity, ?float $strokeOpacity): ?string
    {
        $fill = ($fillOpacity !== null && $fillOpacity < 1.0) ? max(0.0, $fillOpacity) : null;
        $stroke = ($strokeOpacity !== null && $strokeOpacity < 1.0) ? max(0.0, $strokeOpacity) : null;
        if ($fill === null && $stroke === null) {
            return null;
        }

        return $this->registerExtGState(new PdfExtGState(fillOpacity: $fill, strokeOpacity: $stroke));
    }

    /**
     * Wrap arbitrary operations with ExtGState opacity through
     * push/pop graphics state. Use case — apply opacity to multiple draw
     * calls inside callable.
     *
     * @param  callable(): void  $draw
     */
    public function withOpacity(?float $fillOpacity, ?float $strokeOpacity, callable $draw): self
    {
        $gsName = $this->maybeRegisterFillStrokeOpacityGs($fillOpacity, $strokeOpacity);
        if ($gsName !== null) {
            $this->stream->pushGraphicsStateWithGs($gsName);
        }
        $draw();
        if ($gsName !== null) {
            $this->stream->popGraphicsState();
        }

        return $this;
    }

    /**
     * Filled rectangle (RGB 0..1).
     */
    public function fillRect(
        float $x, float $y, float $width, float $height,
        float $r = 0, float $g = 0, float $b = 0,
    ): self {
        $this->stream->fillRectangle($x, $y, $width, $height, $r, $g, $b);

        return $this;
    }

    /** Fills a path of rectangles given in units that the matrix [a 0 0 d e f] maps to pt. */
    public function fillPath(float $a, float $d, float $e, float $f, string $path, float $r, float $g, float $b): self
    {
        $this->stream->fillPath($a, $d, $e, $f, $path, $r, $g, $b);

        return $this;
    }

    /**
     * Filled rounded rectangle. radius=0 falls back to fillRect.
     */
    public function fillRoundedRect(
        float $x, float $y, float $width, float $height, float $radius,
        float $r = 0, float $g = 0, float $b = 0,
    ): self {
        if ($radius <= 0) {
            return $this->fillRect($x, $y, $width, $height, $r, $g, $b);
        }
        $this->stream->fillRoundedRectangle($x, $y, $width, $height, $radius, $r, $g, $b);

        return $this;
    }

    /**
     * Stroked rounded rectangle.
     */
    public function strokeRoundedRect(
        float $x, float $y, float $width, float $height, float $radius,
        float $lineWidthPt = 0.5,
        float $r = 0, float $g = 0, float $b = 0,
    ): self {
        if ($radius <= 0) {
            return $this->strokeRect($x, $y, $width, $height, $lineWidthPt, $r, $g, $b);
        }
        $this->stream->strokeRoundedRectangle($x, $y, $width, $height, $radius, $lineWidthPt, $r, $g, $b);

        return $this;
    }

    /**
     * Outline rectangle (RGB 0..1).
     */
    public function strokeRect(
        float $x, float $y, float $width, float $height,
        float $lineWidthPt = 0.5,
        float $r = 0, float $g = 0, float $b = 0,
    ): self {
        $this->stream->strokeRectangle($x, $y, $width, $height, $lineWidthPt, $r, $g, $b);

        return $this;
    }

    /**
     * Tagged PDF — emit BDC/EMC pair around content.
     */
    public function beginMarkedContent(string $tag, int $mcid): self
    {
        $this->stream->emitBeginMarkedContent($tag, $mcid);

        return $this;
    }

    public function endMarkedContent(): self
    {
        $this->stream->emitEndMarkedContent();

        return $this;
    }

    /**
     * Where the page's content stands. See {@see ContentStream::mark()}.
     *
     * @internal
     *
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function contentMark(): array
    {
        return $this->stream->mark();
    }

    /**
     * The page's properties other than its content stream: fonts, images,
     * annotations, counters and the like. Comparing two snapshots tells
     * whether drawing added anything to the page beyond content.
     *
     * @internal
     *
     * @return array<string, mixed>
     */
    public function stateExceptContent(): array
    {
        $state = get_object_vars($this);
        unset($state['stream']);

        return $state;
    }

    /**
     * Draws the content between two marks again. See
     * {@see ContentStream::rewrite()}.
     *
     * @internal
     *
     * @param  array{0: int, 1: array<string, mixed>}  $from
     * @param  array{0: int, 1: array<string, mixed>}  $to
     * @param  \Closure(): void  $draw
     */
    public function rewriteContent(array $from, array $to, \Closure $draw): bool
    {
        return $this->stream->rewrite($from, $to, $draw);
    }

    /**
     * Begin /Artifact marked content (PDF/UA — content
     * excluded from struct tree).
     */
    public function beginArtifact(string $type = 'Pagination'): self
    {
        $this->stream->emitBeginArtifact($type);

        return $this;
    }

    /**
     * Stroked straight line.
     */
    public function strokeLine(
        float $x1, float $y1, float $x2, float $y2,
        float $lineWidthPt = 0.5,
        float $r = 0, float $g = 0, float $b = 0,
    ): self {
        $this->stream->strokeLine($x1, $y1, $x2, $y2, $lineWidthPt, $r, $g, $b);

        return $this;
    }

    /**
     * Stroked straight line with a dash pattern (alternating on/off lengths)
     * and line cap (0=butt, 1=round, 2=projecting square).
     *
     * @param  list<float>  $pattern
     */
    public function strokeDashedLine(
        float $x1, float $y1, float $x2, float $y2,
        float $lineWidthPt,
        float $r, float $g, float $b,
        array $pattern,
        float $phase = 0.0,
        int $lineCap = 0,
    ): self {
        $this->stream->strokeDashedLine($x1, $y1, $x2, $y2, $lineWidthPt, $r, $g, $b, $pattern, $phase, $lineCap);

        return $this;
    }

    /**
     * Filled polygon (closed path).
     *
     * @param  list<array{0: float, 1: float}>  $points
     */
    public function fillPolygon(array $points, float $r = 0, float $g = 0, float $b = 0): self
    {
        $this->stream->fillPolygon($points, $r, $g, $b);

        return $this;
    }

    /**
     * Stroked polyline (not closed).
     *
     * @param  list<array{0: float, 1: float}>  $points
     */
    public function strokePolyline(
        array $points,
        float $lineWidthPt = 1.0,
        float $r = 0, float $g = 0, float $b = 0,
    ): self {
        $this->stream->strokePolyline($points, $lineWidthPt, $r, $g, $b);

        return $this;
    }

    /**
     * Fills a path with a shading pattern from registerShadingPattern(), by
     * the nonzero or (with $evenOdd) the even-odd rule. The pattern's
     * matrix maps its space onto the page's default coordinates. A
     * generator of commands is consumed once, as in emitPath().
     *
     * @param  iterable<array{0: string, 1: float, 2: float, 3?: float, 4?: float, 5?: float, 6?: float}|string>  $commands  as for emitPath()
     */
    public function fillPathWithPattern(iterable $commands, string $patternName, bool $evenOdd = false): self
    {
        $this->stream->fillPathWithPattern($commands, $patternName, $evenOdd);

        return $this;
    }

    /**
     * Emit generic path (with cubic Bezier curves).
     *
     * `$mode` is one of:
     *  - 'fill', 'stroke', 'fillstroke' — nonzero winding rule (f, S, B);
     *  - 'fill-evenodd', 'fillstroke-evenodd' — even-odd rule (f*, B*): a
     *    subpath inside another is a hole whichever way round it is drawn,
     *    as SVG `fill-rule="evenodd"` asks for.
     * An unknown mode fills by the nonzero rule. `$commands` can be a
     * generator, which is written as it is read and consumed once.
     *
     * @param  iterable<array{0: string, 1: float, 2: float, 3?: float, 4?: float, 5?: float, 6?: float}|string>  $commands
     * @param  array{r: float, g: float, b: float}|null  $fillRgb
     * @param  array{r: float, g: float, b: float}|null  $strokeRgb
     */
    public function emitPath(
        iterable $commands,
        string $mode = 'fill',
        ?array $fillRgb = null,
        ?array $strokeRgb = null,
        float $lineWidthPt = 1.0,
    ): self {
        $this->stream->emitPath($commands, $mode, $fillRgb, $strokeRgb, $lineWidthPt);

        return $this;
    }

    /**
     * Draw image (PNG/JPEG) at (x, y) with scaling to (widthPt, heightPt).
     */
    public function drawImage(PdfImage $image, float $x, float $y, float $widthPt, float $heightPt): self
    {
        $resourceName = $this->registerImage($image);
        $this->stream->drawImage($resourceName, $x, $y, $widthPt, $heightPt);

        return $this;
    }

    /**
     * Draws an image under the matrix [a b c d e f], which maps its unit square. Added by Papyrus.
     */
    public function drawImageMatrix(PdfImage $image, float $a, float $b, float $c, float $d, float $e, float $f): self
    {
        $this->stream->drawImageMatrix($this->registerImage($image), $a, $b, $c, $d, $e, $f);

        return $this;
    }

    /**
     * drawImage with rotation around image center (counter-clockwise radians).
     */
    public function drawImageRotated(
        PdfImage $image, float $x, float $y, float $widthPt, float $heightPt, float $angleRad,
    ): self {
        $resourceName = $this->registerImage($image);
        $this->stream->drawImageRotated($resourceName, $x, $y, $widthPt, $heightPt, $angleRad);

        return $this;
    }

    /**
     * drawImage with opacity. opacity ∈ (0, 1) — fill alpha
     * via ExtGState `/ca`. 1.0 is equivalent to plain drawImage.
     */
    public function drawImageWithOpacity(
        PdfImage $image,
        float $x,
        float $y,
        float $widthPt,
        float $heightPt,
        float $opacity,
    ): self {
        $resourceName = $this->registerImage($image);
        if ($opacity >= 1.0) {
            $this->stream->drawImage($resourceName, $x, $y, $widthPt, $heightPt);

            return $this;
        }
        $gsName = $this->registerExtGState(new PdfExtGState(fillOpacity: max(0.0, $opacity)));
        $this->stream->drawImageWithGs($resourceName, $gsName, $x, $y, $widthPt, $heightPt);

        return $this;
    }

    /**
     * External URL link — click inside Rect opens $uri.
     *
     * $contents is the link's description (/Contents), read by assistive
     * technology. PDF/UA requires one on every link (ISO 14289-1 §7.18.5).
     * The other add*Link() methods take it too.
     */
    public function addExternalLink(float $x, float $y, float $width, float $height, string $uri, ?string $contents = null): self
    {
        $this->linkAnnotations[] = [
            'kind' => 'uri',
            'x1' => $x, 'y1' => $y,
            'x2' => $x + $width, 'y2' => $y + $height,
            'target' => $uri,
            'contents' => $contents,
        ];

        return $this;
    }

    /** @var list<array<string, mixed>> markup annotations (Text/Highlight/Underline/StrikeOut/FreeText). */
    private array $markupAnnotations = [];

    /**
     * Internal link — click inside Rect jumps to named destination $destName.
     */
    public function addInternalLink(float $x, float $y, float $width, float $height, string $destName, ?string $contents = null): self
    {
        $this->linkAnnotations[] = [
            'kind' => 'internal',
            'x1' => $x, 'y1' => $y,
            'x2' => $x + $width, 'y2' => $y + $height,
            'target' => $destName,
            'contents' => $contents,
        ];

        return $this;
    }

    /**
     * @return list<array{kind: 'uri'|'internal'|'named'|'javascript'|'launch', x1: float, y1: float, x2: float, y2: float, target: string, contents: ?string}>
     *
     * @internal
     */
    public function linkAnnotations(): array
    {
        return $this->linkAnnotations;
    }

    /**
     * Low-level escape hatch — append raw content stream commands.
     * Used for unsupported operators (Bezier curves, text matrices,
     * manual graphics state save/restore). Caller is responsible for
     * valid PDF syntax.
     */
    public function rawContentStream(): ContentStream
    {
        return $this->stream;
    }

    /**
     * Build content stream body for emission into the Writer.
     *
     * @internal Used by Document.
     */
    public function buildContentStream(): string
    {
        return $this->stream->toString();
    }

    /**
     * @return array<string, PdfFont>
     *
     * @internal
     */
    public function embeddedFonts(): array
    {
        return $this->embeddedFonts;
    }

    /**
     * @return array<string, PdfImage>
     *
     * @internal
     */
    public function images(): array
    {
        return $this->images;
    }

    private function registerEmbeddedFont(PdfFont $font): string
    {
        foreach ($this->embeddedFonts as $name => $f) {
            if ($f === $font) {
                return $name;
            }
        }
        $name = 'F'.(++$this->fontCounter);
        $this->embeddedFonts[$name] = $font;

        return $name;
    }

    private function registerImage(PdfImage $image): string
    {
        foreach ($this->images as $name => $img) {
            if ($img === $image) {
                return $name;
            }
        }
        $name = 'Im'.(++$this->imageCounter);
        $this->images[$name] = $image;

        return $name;
    }

    /**
     * Register ExtGState (opacity). Dedup by key() —
     * identical opacity tuples reuse the same resource.
     *
     * @return string Resource name (`Gs1`, `Gs2`, ...).
     */
    public function registerExtGState(PdfExtGState $state): string
    {
        $this->blends = $this->blends || $state->mask !== null || $state->blendMode !== null;
        $known = $this->extGStateNames[spl_object_id($state)] ?? null;
        if ($known !== null) {
            return $known;
        }
        $key = hash('xxh128', $state->key());
        if (isset($this->extGStateKeys[$key])) {
            return $this->extGStateKeys[$key];
        }
        $name = 'Gs'.(++$this->extGStateCounter);
        $this->extGStates[$name] = $state;
        $this->extGStateNames[spl_object_id($state)] = $name;

        return $this->extGStateKeys[$key] = $name;
    }

    /**
     * @return array<string, PdfExtGState>
     *
     * @internal
     */
    public function extGStates(): array
    {
        return $this->extGStates;
    }
}
