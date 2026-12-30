<?php

declare(strict_types=1);

namespace Papyrus\Svg;

use Papyrus\Budget;
use Papyrus\Css\Parser;
use Papyrus\Css\Tokenizer;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Paint\BeginGroup;
use Papyrus\Paint\BeginPathClip;
use Papyrus\Paint\BeginTransform;
use Papyrus\Paint\Command;
use Papyrus\Paint\DrawImage;
use Papyrus\Paint\Drawing;
use Papyrus\Paint\DrawPath;
use Papyrus\Paint\DrawText;
use Papyrus\Paint\EndClip;
use Papyrus\Paint\EndGroup;
use Papyrus\Paint\EndTransform;
use Papyrus\Paint\Image;
use Papyrus\Paint\Matrix;
use Papyrus\Paint\PathGradient;
use Papyrus\Style\Color;
use Papyrus\Text\FontProvider;

/**
 * Turns the tree of one SVG into a drawing. One instance serves one drawing.
 *
 * A walk returns the bounding box of what it went over, which gradients and clip paths are
 * measured by.
 *
 * @internal
 */
final class Builder
{
    private const array SHAPES = ['path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon'];

    /** Read where they are referred to, or never shown */
    private const array NOT_DRAWN = [
        'title', 'desc', 'metadata', 'defs', 'symbol', 'style', 'clipPath', 'linearGradient', 'radialGradient', 'stop',
        'filter', 'mask', 'pattern', 'marker',
    ];

    private const array UNSUPPORTED = [
        'script' => 'scripts are not run', 'animate' => 'animation is not supported', 'set' => 'animation is not supported',
        'animateTransform' => 'animation is not supported', 'animateMotion' => 'animation is not supported',
        'animateColor' => 'animation is not supported', 'foreignObject' => '<foreignObject> is not supported',
        'textPath' => '<textPath> is not supported',
    ];

    /**
     * How much clips and groups inside one another may add to the graphics states saved, of which
     * PDF/A allows 28 in all; a group saves two.
     */
    private const int MAX_SCOPE = 6;

    /** Transparency groups in one drawing, each an object that a viewer composites */
    private const int MAX_GROUPS = 1000;

    /** Drawings are scaled so that their numbers stay in a range that PDF readers hold well */
    private const float SMALL = 100.0;

    private const float LARGE = 16000.0;

    /** @var list<Command> */
    private array $commands = [];

    /** @var array<string, Node> */
    private array $ids = [];

    /** @var array<int, Node> Of each element of the tree, by its object id */
    private array $parents = [];

    /** @var array<int, SvgStyle> Styles of elements that hold gradients, by object id */
    private array $held = [];

    /** What elements outside the tree inherit from */
    private SvgStyle $outer;

    /** @var array<int, array{Node|null, bool}> Of each <switch> seen: the child drawn, and whether any names a language */
    private array $switches = [];

    /** @var array<int, true> Nodes being walked, which may not be used again inside themselves */
    private array $walking = [];

    /** @var array<string, array{array<string, string>, array<string, string>}> What a style="" says, and what it says as important */
    private array $inline = [];

    /** @var array<int, array{array<string, string>, array<string, string>}> The same of each element with a style="", by object id */
    private array $styled = [];

    private int $elements = 0;

    private int $segments = 0;

    private int $text = 0;

    private int $scopes = 0;

    private int $groups = 0;

    private int $level = 0;

    private readonly PaintServers $paints;

    /**
     * @param  \Closure(string): ?Node|null  $elsewhere  Finds an id outside the tree, for inline SVG
     * @param  \Closure(string): ?Image  $images  Loads the data: URL of an <image>
     * @param  \Closure(int, int, int): void  $spend  Takes elements, segments and text from the document's
     * @param  \Closure(int): bool  $stops
     */
    public function __construct(
        private readonly FontProvider $fonts,
        private readonly \Closure $images,
        private readonly \Closure $spend,
        \Closure $stops,
        private readonly ?\Closure $elsewhere,
        private readonly Warnings $warnings,
        private readonly Limits $limits,
    ) {
        $this->outer = new SvgStyle;
        $this->paints = new PaintServers(
            $this->find(...),
            fn (Node $stop, Node $gradient): SvgStyle => $this->style($stop, $this->styleOf($gradient), [0.0, 0.0]),
            $stops,
            $warnings,
            $limits,
        );
    }

    /**
     * @param  SvgStyle|null  $context  What the root inherits from the HTML around inline SVG
     * @param  float|null  $hintWidth  The width that CSS gives inline SVG, which a root without a
     *                                viewBox takes as its viewport
     */
    public function build(Node $root, ?SvgStyle $context = null, ?float $hintWidth = null, ?float $hintHeight = null): Drawing
    {
        $percent = $this->index($root);
        $size = function (string $name) use ($root): ?float {
            $text = $root->attributes[$name] ?? null;
            $value = $text === null || str_contains($text, '%') ? null : $this->length($root, $name, 0.0);

            return $value === null || $value < 0 ? null : $value;
        };
        $width = $size('width');
        $height = $size('height');
        $viewBox = $this->viewBox($root);
        [$align, $slice] = self::aspect($root);
        $matrix = new Matrix;
        // As a picture, one that names its size is scaled with the box it is shown in. Inline, the
        // box is its viewport.
        if ($viewBox === null && $context === null && $width > 0 && $height > 0) {
            // The least that a viewBox attribute may have too.
            [$viewBox, $align] = [[0.0, 0.0, max(1e-6, $width), max(1e-6, $height)], null];
        }
        if ($viewBox !== null) {
            $largest = max($viewBox[2], $viewBox[3]);
            $scale = $largest < self::SMALL || $largest > self::LARGE ? 1000.0 / $largest : 1.0;
            // Far from the origin, a scaled-up corner leaves the range of numbers a PDF holds.
            $reach = max(abs($viewBox[0]), abs($viewBox[1]));
            if ($reach * $scale > PathData::LIMIT) {
                $scale = min($scale, 1.0);
            }
            if ($reach * $scale >= PathData::LIMIT) {
                $this->warnings->add('SVG: the viewBox is too far from the origin to be drawn');
            }
            // The form starts at the corner of the viewBox, however far from the origin that is.
            $matrix = new Matrix($scale, 0.0, 0.0, $scale, -$viewBox[0] * $scale, -$viewBox[1] * $scale);
            $viewport = [$viewBox[2], $viewBox[3]];
            $viewBox = [0.0, 0.0, $viewBox[2] * $scale, $viewBox[3] * $scale];
        } else {
            // What CSS says goes before the attributes.
            $viewport = [$hintWidth ?? $width ?? 300.0, $hintHeight ?? $height ?? 150.0];
            // The box in the page is not known yet, and the commands are not resized to it.
            if ($percent && (($hintWidth ?? $width) === null || ($hintHeight ?? $height) === null)) {
                $this->warnings->add('SVG: without a viewBox, width and height, percentages are taken from 300 x 150');
            }
        }

        $initial = $context ?? new SvgStyle;
        $this->outer = $initial;
        $this->enter($root);
        // Of inline SVG, the box in the page has taken its font, opacity and transform already.
        $style = $this->style($root, $initial, $viewport, $context !== null, true);
        $this->held[spl_object_id($root)] = $style;
        $shown = $context !== null || $style->displayed;
        if ($shown) {
            $transform = $context === null ? $style->transform : null;
            $opacity = $context === null ? $style->opacity : 1.0;
            $at = $transform === null ? $matrix : self::aroundCentre($transform, $viewBox, $viewport, $width, $height, $align, $slice)->times($matrix);
            $this->wrapped($opacity, $style->clipPath, $at, fn (Matrix $at): ?array => $this->children($root, $style, $at, $viewport), $viewport);
        }

        return new Drawing($width, $height, $viewBox, $align, $slice, $this->commands);
    }

    /**
     * The transform on the root of a file turns about the centre of the picture, in its pixels.
     * A picture that names no size is taken to have that of its viewBox.
     *
     * @param  array{float, float, float, float}|null  $viewBox  In the form's units, at the origin
     * @param  array{float, float}  $viewport
     * @param  array{float, float}|null  $align
     * @return Matrix In the form's units
     */
    private static function aroundCentre(Matrix $transform, ?array $viewBox, array $viewport, ?float $width, ?float $height, ?array $align, bool $slice): Matrix
    {
        // At least one pixel, as the picture is drawn; a smaller one could leave nothing to divide by.
        $width = max(1.0, $width > 0 ? $width : $viewport[0]);
        $height = max(1.0, $height > 0 ? $height : $viewport[1]);
        $pixels = $viewBox === null ? new Matrix : Drawing::fit($viewBox, 0.0, 0.0, $width, $height, $align, $slice);
        $back = new Matrix(1 / $pixels->a, 0.0, 0.0, 1 / $pixels->d, -$pixels->e / $pixels->a, -$pixels->f / $pixels->d);

        return $back->times(new Matrix(e: $width / 2, f: $height / 2))->times($transform)
            ->times(new Matrix(e: -$width / 2, f: -$height / 2))->times($pixels);
    }

    /** Notes the ids, and says whether a shape is placed or sized in percent. */
    private function index(Node $root): bool
    {
        $percent = false;
        $stack = [$root];
        while (($node = array_pop($stack)) !== null) {
            Budget::check();
            // Wherever these are, in <defs> or in a stop, they are worth a word.
            if (isset(self::UNSUPPORTED[$node->name]) && ! $this->replaced($node)) {
                $this->warnings->add('SVG: '.self::UNSUPPORTED[$node->name]);
            }
            $id = $node->attributes['id'] ?? '';
            if ($id !== '') {
                $this->ids[$id] ??= $node;
            }
            if ($node !== $root && in_array($node->name, self::SHAPES, true)) {
                foreach (['x', 'y', 'width', 'height', 'cx', 'cy', 'r', 'rx', 'ry', 'x1', 'x2', 'y1', 'y2'] as $name) {
                    $percent = $percent || str_contains($node->attributes[$name] ?? '', '%');
                }
            }
            // Backwards, so that the first element with an id comes off the stack first.
            for ($i = count($node->children) - 1; $i >= 0; $i--) {
                if ($node->children[$i] instanceof Node) {
                    $this->parents[spl_object_id($node->children[$i])] = $node;
                    $stack[] = $node->children[$i];
                }
            }
        }

        return $percent;
    }

    /** Whether a <switch> draws something else in place of this <foreignObject>. */
    private function replaced(Node $node): bool
    {
        $switch = $this->parents[spl_object_id($node)] ?? null;

        return $node->name === 'foreignObject' && $switch?->name === 'switch' && $this->chosen($switch)[0] !== null;
    }

    /**
     * The child of a <switch> that is drawn, for a reader of English who has no extensions, and
     * whether any child names a language. Looked for once, however often the <switch> is shown.
     *
     * @return array{Node|null, bool}
     */
    private function chosen(Node $switch): array
    {
        $id = spl_object_id($switch);
        if (isset($this->switches[$id])) {
            return $this->switches[$id];
        }
        $chosen = null;
        $spoken = false;
        foreach ($switch->children as $child) {
            Budget::check();
            if (! $child instanceof Node) {
                continue;
            }
            $languages = $child->attributes['systemLanguage'] ?? null;
            $spoken = $spoken || $languages !== null;
            if ($chosen === null && ! in_array($child->name, ['foreignObject', 'title', 'desc'], true)
                && ! isset($child->attributes['requiredExtensions'])
                && ($languages === null || preg_match('~(?:^|,)\\s*+en(?:-|\\s*+(?:,|$))~i', $languages) === 1)) {
                $chosen = $child;
            }
        }

        return $this->switches[$id] = [$chosen, $spoken];
    }

    private function find(string $id): ?Node
    {
        if (! array_key_exists($id, $this->ids)) {
            $node = $this->elsewhere === null ? null : ($this->elsewhere)($id);
            if ($node === null) {
                return null;
            }
            $this->ids[$id] = $node;
        }

        return $this->ids[$id];
    }

    private function enter(Node $node): void
    {
        Budget::check();
        if (++$this->elements > $this->limits->maxSvgElements) {
            throw new SvgRefused('it has too many elements, counting each use (Limits::$maxSvgElements)');
        }
        ($this->spend)(1, 0, 0);
    }

    /** The style of an element with what it inherits, for what is read where it is not walked. */
    private function styleOf(Node $node): SvgStyle
    {
        $id = spl_object_id($node);
        if (! isset($this->held[$id])) {
            Budget::check();
            $parent = $this->parents[$id] ?? null;
            $this->held[$id] = $this->style($node, $parent === null ? $this->outer : $this->styleOf($parent), [0.0, 0.0]);
        }

        return $this->held[$id];
    }

    /** @param array{float, float} $viewport */
    private function style(Node $node, SvgStyle $parent, array $viewport, bool $inlineRoot = false, bool $root = false): SvgStyle
    {
        $style = $parent->inherit();
        $declared = [];
        foreach (SheetRules::PROPERTIES as $property) {
            if (isset($node->attributes[$property])) {
                $declared[$property] = $node->attributes[$property];
            }
        }
        // Presentation attributes, then the style sheets, then style="", then what is important.
        $declared = array_replace($declared, $node->sheet);
        $important = $node->important;
        $text = $node->attributes['style'] ?? '';
        if ($text !== '') {
            // Kept for the element, which many <use> may show among more styles than are kept by text.
            [$normal, $strong] = $this->styled[spl_object_id($node)] ??= $this->declarations($text);
            $declared = array_replace($declared, $normal);
            $important = array_replace($important, $strong);
        }
        $declared = array_replace($declared, $important);
        if ($root) {
            // The size of the whole picture is the attributes', or of inline SVG the page's.
            if (! $inlineRoot) {
                foreach (['width', 'height'] as $side) {
                    if (in_array($declared[$side] ?? '', ['100%', 'auto'], true)) {
                        unset($declared[$side]);
                    }
                }
            } else {
                $declared = array_diff_key($declared, array_flip(SheetRules::GEOMETRY));
            }
            unset($declared['overflow']);
        }
        if ($inlineRoot) {
            // The page takes these from the attributes and drops what it cannot read, so that is
            // said here. Visibility stays, as what is inside may show itself again.
            $taken = array_intersect_key($node->attributes, ['color' => 0, 'font-size' => 0, 'opacity' => 0, 'transform' => 0]);
            if (in_array($taken['font-size'] ?? '', ['smaller', 'larger'], true)) {
                unset($taken['font-size']);
            }
            (clone $style)->declare($taken, $viewport, $this->warnings);
            unset($declared['color'], $declared['font-size'], $declared['font-family'], $declared['font-weight'],
                $declared['font-style'], $declared['direction'], $declared['opacity'], $declared['display'],
                $declared['transform'], $declared['transform-origin']);
        }
        if ($declared !== []) {
            $style->declare($declared, $viewport, $this->warnings);
        }

        return $style;
    }

    /** @return array{array<string, string>, array<string, string>} What a style="" says, and what it says as important */
    private function declarations(string $text): array
    {
        if (! isset($this->inline[$text])) {
            if (count($this->inline) >= 256) {
                $this->inline = [];
            }
            $normal = $important = [];
            foreach ((new Parser($this->warnings, $this->limits))->parseInline($text) as $declaration) {
                Budget::check();
                foreach (SheetRules::read($declaration, $this->warnings) as $property => $value) {
                    if ($declaration->important) {
                        $important[$property] = $value;
                    } else {
                        $normal[$property] = $value;
                    }
                }
            }
            $this->inline[$text] = [$normal, $important];
        }

        return $this->inline[$text];
    }

    /**
     * @param  array{float, float}  $viewport
     * @return array{float, float, float, float}|null
     */
    private function children(Node $node, SvgStyle $style, Matrix $matrix, array $viewport): ?array
    {
        $box = null;
        foreach ($node->children as $child) {
            if ($child instanceof Node) {
                $box = self::union($box, $this->walk($child, $style, $matrix, $viewport));
            }
        }

        return $box;
    }

    /**
     * @param  array{float, float}  $viewport
     * @return array{float, float, float, float}|null In the coordinates of the parent
     */
    private function walk(Node $node, SvgStyle $parent, Matrix $matrix, array $viewport): ?array
    {
        $this->enter($node);
        $name = $node->name;
        if (isset(self::UNSUPPORTED[$name]) || in_array($name, self::NOT_DRAWN, true)) {
            return null;
        }
        $style = $this->style($node, $parent, $viewport);
        if (! $style->displayed) {
            return null;
        }
        if (++$this->level > $this->limits->maxSvgDepth) {
            throw new SvgRefused('it is nested too deep, counting each use (Limits::$maxSvgDepth)');
        }
        $this->walking[spl_object_id($node)] = true;
        $transform = $style->transform;
        $at = $transform === null ? $matrix : $matrix->times($transform);
        $box = null;
        // A map that flattens everything, or leaves the range of numbers, shows nothing.
        if (self::usable($at)) {
            if (in_array($name, self::SHAPES, true)) {
                $box = $this->shape($node, $style, $at, $viewport);
            } else {
                // Opacity takes what an element draws as one.
                $box = $this->wrapped(
                    $style->opacity,
                    $style->clipPath,
                    $at,
                    fn (Matrix $at): ?array => $this->content($node, $style, $at, $viewport),
                    $viewport,
                );
            }
        }
        unset($this->walking[spl_object_id($node)]);
        $this->level--;

        return $box === null || $transform === null ? $box : self::mapped($box, $transform);
    }

    /**
     * @param  array{float, float}  $viewport
     * @return array{float, float, float, float}|null
     */
    private function content(Node $node, SvgStyle $style, Matrix $matrix, array $viewport): ?array
    {
        switch ($node->name) {
            case 'g':
                return $this->children($node, $style, $matrix, $viewport);
            case 'a':
                $this->warnings->add('SVG: links inside SVG cannot be clicked');

                return $this->children($node, $style, $matrix, $viewport);
            case 'switch':
                [$child, $spoken] = $this->chosen($node);
                if ($spoken) {
                    $this->warnings->add('SVG: "systemLanguage" is read as for a reader of English');
                }

                return $child === null ? null : $this->walk($child, $style, $matrix, $viewport);
            case 'svg':
                return $this->viewport($node, $node, $style, $matrix, $viewport);
            case 'use':
                return $this->use($node, $style, $matrix, $viewport);
            case 'text':
                return $this->text($node, $style, $matrix, $viewport);
            case 'image':
                return $this->image($node, $style, $matrix, $viewport);
            default:
                $this->warnings->add('SVG: unsupported element <'.mb_strcut($node->name, 0, 40, 'UTF-8').'>');

                return null;
        }
    }

    /**
     * A nested <svg>, or a <symbol> or <svg> shown by <use>.
     *
     * @param  Node  $sizes  Whose width and height count: the <use> where there is one
     * @param  array{float, float}  $viewport
     * @return array{float, float, float, float}|null
     */
    private function viewport(Node $node, Node $sizes, SvgStyle $style, Matrix $matrix, array $viewport): ?array
    {
        $em = $style->fontSize;
        $x = $this->length($node, 'x', $viewport[0], $em) ?? 0.0;
        $y = $this->length($node, 'y', $viewport[1], $em) ?? 0.0;
        $width = $this->length($sizes, 'width', $viewport[0], $em) ?? $this->length($node, 'width', $viewport[0], $em) ?? $viewport[0];
        $height = $this->length($sizes, 'height', $viewport[1], $em) ?? $this->length($node, 'height', $viewport[1], $em) ?? $viewport[1];
        if ($width <= 0 || $height <= 0) {
            return null;
        }
        $viewBox = $this->viewBox($node);
        [$align, $slice] = self::aspect($node);
        $map = $viewBox === null ? new Matrix(e: $x, f: $y) : Drawing::fit($viewBox, $x, $y, $width, $height, $align, $slice);
        $inside = $matrix->times($map);
        if (! self::usable($inside)) {
            return null;
        }
        $clip = ! $style->overflowVisible && $this->scopes < self::MAX_SCOPE;
        if (! $style->overflowVisible && ! $clip) {
            $this->warnings->add('SVG: a nested <svg> inside too many groups or clips is not clipped');
        }
        if ($clip) {
            $outline = new PathData($matrix);
            $outline->rect($x, $y, $width, $height, 0, 0);
            $this->commands[] = new BeginPathClip($outline->path);
            $this->scopes++;
        }
        $box = $this->children($node, $style, $inside, $viewBox === null ? [$width, $height] : [$viewBox[2], $viewBox[3]]);
        if ($clip) {
            $this->commands[] = new EndClip;
            $this->scopes--;
        }

        // Clips and gradients are measured by what is in it, not by the viewport.
        return $box === null ? null : self::mapped($box, $map);
    }

    /**
     * @param  array{float, float}  $viewport
     * @return array{float, float, float, float}|null
     */
    private function use(Node $node, SvgStyle $style, Matrix $matrix, array $viewport): ?array
    {
        $href = trim($node->attributes['href'] ?? '');
        if (! str_starts_with($href, '#')) {
            if ($href !== '') {
                $this->warnings->add('SVG: <use> can only show a part of the same document; external references are not loaded');
            }

            return null;
        }
        $target = $this->find(substr($href, 1));
        if ($target === null) {
            $this->warnings->add('SVG: <use> refers to a missing element');

            return null;
        }
        if (isset($this->walking[spl_object_id($target)])) {
            $this->warnings->add('SVG: <use> refers to itself, and was left out there');

            return null;
        }
        $x = $this->length($node, 'x', $viewport[0], $style->fontSize) ?? 0.0;
        $y = $this->length($node, 'y', $viewport[1], $style->fontSize) ?? 0.0;
        $shift = new Matrix(e: $x, f: $y);
        $at = $matrix->times($shift);
        if (! self::usable($at)) {
            return null;
        }
        if ($target->name === 'symbol' || $target->name === 'svg') {
            $this->enter($target);
            $inner = $this->style($target, $style, $viewport);
            if (! $inner->displayed) {
                return null;
            }
            $this->walking[spl_object_id($target)] = true;
            $box = $this->wrapped($inner->opacity, $inner->clipPath, $at, fn (Matrix $at): ?array => $this->viewport($target, $node, $inner, $at, $viewport), $viewport);
            unset($this->walking[spl_object_id($target)]);
        } else {
            $box = $this->walk($target, $style, $at, $viewport);
        }

        return $box === null ? null : self::mapped($box, $shift);
    }

    /**
     * Draws through a clip path and as a group of one opacity, where asked.
     *
     * @param  \Closure(Matrix): (array{float, float, float, float}|null)  $draw
     * @param  array{float, float}  $viewport
     * @return array{float, float, float, float}|null
     */
    private function wrapped(float $opacity, ?string $clip, Matrix $matrix, \Closure $draw, array $viewport = [0.0, 0.0]): ?array
    {
        $group = $opacity < 1;
        if ($group && ($this->scopes + 2 > self::MAX_SCOPE || $this->groups >= self::MAX_GROUPS)) {
            $this->warnings->add('SVG: opacity inside too many groups or clips, or on too many of them, was left out');
            $group = false;
        }
        $clipped = $clip !== null && $this->scopes < self::MAX_SCOPE;
        if ($clip !== null && ! $clipped) {
            $this->warnings->add('SVG: a clip path inside too many groups or clips was left out');
        }
        $this->scopes += ($group ? 2 : 0) + ($clipped ? 1 : 0);
        $this->groups += $group ? 1 : 0;
        $start = count($this->commands);
        $box = $draw($matrix);
        $this->scopes -= ($group ? 2 : 0) + ($clipped ? 1 : 0);
        if (count($this->commands) === $start) {
            return $box;
        }
        if ($group) {
            array_splice($this->commands, $start, 0, [new BeginGroup($opacity)]);
            $this->commands[] = new EndGroup;
        }
        if ($clipped) {
            // Only now is the box known that a clip path may be measured by.
            $clips = $this->clip($clip, $matrix, $box, $viewport, []);
            if ($clips !== []) {
                array_splice($this->commands, $start, 0, $clips);
                for ($i = count($clips); $i > 0; $i--) {
                    $this->commands[] = new EndClip;
                }
            }
        }

        return $box;
    }

    /**
     * The clips that a <clipPath> stands for. None when it cannot be followed, so that nothing
     * is hidden for a part that is not supported.
     *
     * @param  array{float, float, float, float}|null  $box  Of what is clipped
     * @param  array{float, float}  $viewport
     * @param  array<int, true>  $seen
     * @return list<BeginPathClip>
     */
    private function clip(string $id, Matrix $matrix, ?array $box, array $viewport, array $seen): array
    {
        $clip = $this->find($id);
        if ($clip === null || $clip->name !== 'clipPath') {
            $this->warnings->add('SVG: "clip-path" names no <clipPath> of this document');

            return [];
        }
        if (isset($seen[spl_object_id($clip)]) || count($seen) >= 4) {
            $this->warnings->add('SVG: clip paths refer to each other in a circle or too long a chain');

            return [];
        }
        $seen[spl_object_id($clip)] = true;
        $this->enter($clip);
        $style = $this->style($clip, new SvgStyle, $viewport);
        $map = $matrix;
        if (($clip->attributes['clipPathUnits'] ?? '') === 'objectBoundingBox') {
            if ($box === null) {
                return [];
            }
            $map = $map->times(new Matrix($box[2], 0.0, 0.0, $box[3], $box[0], $box[1]));
        }
        if ($style->transform !== null) {
            $map = $map->times($style->transform);
        }
        $path = '';
        $evenOdd = null;
        /** @var list<array{float, float, float, float, float}> $shapes Box and direction of each */
        $shapes = [];
        foreach ($clip->children as $child) {
            if (! $child instanceof Node) {
                continue;
            }
            // What is passed over counts too, as the clip path is read again for each use.
            $this->enter($child);
            if ($child->name === 'title' || $child->name === 'desc') {
                continue;
            }
            $inner = $this->style($child, $style, $viewport);
            $at = $inner->transform === null ? $map : $map->times($inner->transform);
            if ($child->name === 'use') {
                $href = $child->attributes['href'] ?? '';
                $at = $at->times(new Matrix(
                    e: $this->length($child, 'x', $viewport[0], $inner->fontSize) ?? 0.0,
                    f: $this->length($child, 'y', $viewport[1], $inner->fontSize) ?? 0.0,
                ));
                $child = str_starts_with($href, '#') ? $this->find(substr($href, 1)) : null;
                if ($child !== null) {
                    $this->enter($child);
                    $inner = $this->style($child, $inner, $viewport);
                    $at = $inner->transform === null ? $at : $at->times($inner->transform);
                }
            }
            if ($child === null || ! in_array($child->name, self::SHAPES, true)) {
                $this->warnings->add('SVG: a clip path with other than shapes in it was left out');

                return [];
            }
            if (! $inner->displayed || ! $inner->visible || ! self::usable($at)) {
                continue;
            }
            if ($inner->clipPath !== null) {
                $this->warnings->add('SVG: "clip-path" on a shape inside a clip path is not supported');
            }
            $outline = $this->outline($child, $inner, $at, $viewport);
            if ($outline === null || $outline->path === '') {
                continue;
            }
            // Growing copies the whole, which may be large.
            Budget::need(2 * (strlen($path) + strlen($outline->path)));
            $path .= $outline->path;
            if ($evenOdd !== null && $evenOdd !== $inner->clipEvenOdd) {
                $this->warnings->add('SVG: different "clip-rule" in one clip path is not supported; the last one is used for all');
            }
            $evenOdd = $inner->clipEvenOdd;
            $bounds = $outline->box();
            if ($bounds !== null && count($shapes) < 64) {
                $corners = self::mapped($bounds, $at);
                $sign = $outline->area * ($at->a * $at->d - $at->b * $at->c);
                foreach ($shapes as $other) {
                    $overlap = $corners[0] < $other[0] + $other[2] && $other[0] < $corners[0] + $corners[2]
                        && $corners[1] < $other[1] + $other[3] && $other[1] < $corners[1] + $corners[3];
                    // The union of shapes is what the nonzero rule gives for outlines that go the same way round.
                    if ($overlap && ($inner->clipEvenOdd || $sign * $other[4] < 0)) {
                        $this->warnings->add('SVG: overlapping shapes in a clip path may leave holes where they overlap');
                        break;
                    }
                }
                $shapes[] = [...$corners, $sign];
            }
        }
        $clips = [new BeginPathClip($path === '' ? "0 0 m\nh\n" : $path, $evenOdd ?? false)];
        if ($style->clipPath !== null) {
            array_push($clips, ...$this->clip($style->clipPath, $matrix, $box, $viewport, $seen));
        }

        return $clips;
    }

    /**
     * The outline of a basic shape or path.
     *
     * @param  array{float, float}  $viewport
     */
    private function outline(Node $node, SvgStyle $style, ?Matrix $map, array $viewport): ?PathData
    {
        $length = fn (string $name, float $base): ?float => $this->length($node, $name, $base, $style->fontSize);
        [$across, $down] = $viewport;
        $diagonal = hypot($across, $down) / M_SQRT2;
        $path = new PathData($map, $this->limits->maxSvgSegments - $this->segments);
        switch ($node->name) {
            case 'path':
                if (! $path->read($node->attributes['d'] ?? '')) {
                    $this->warnings->add('SVG: a path is drawn up to the first mistake in its data');
                }
                break;
            case 'rect':
                $width = $length('width', $across) ?? 0.0;
                $height = $length('height', $down) ?? 0.0;
                if ($width <= 0 || $height <= 0) {
                    return null;
                }
                $rx = $length('rx', $across);
                $ry = $length('ry', $down);
                $rx = max(0.0, $rx ?? $ry ?? 0.0);
                $ry = max(0.0, $ry ?? $rx);
                $path->rect($length('x', $across) ?? 0.0, $length('y', $down) ?? 0.0, $width, $height, min($rx, $width / 2), min($ry, $height / 2));
                break;
            case 'circle':
            case 'ellipse':
                if ($node->name === 'circle') {
                    $rx = $ry = $length('r', $diagonal) ?? 0.0;
                } else {
                    $rx = $length('rx', $across);
                    $ry = $length('ry', $down);
                    $rx ??= $ry ?? 0.0;
                    $ry ??= $rx;
                }
                if ($rx <= 0 || $ry <= 0) {
                    return null;
                }
                $path->ellipse($length('cx', $across) ?? 0.0, $length('cy', $down) ?? 0.0, $rx, $ry);
                break;
            case 'line':
                $path->move($length('x1', $across) ?? 0.0, $length('y1', $down) ?? 0.0);
                $path->line($length('x2', $across) ?? 0.0, $length('y2', $down) ?? 0.0);
                break;
            default:
                $points = Values::numbers($node->attributes['points'] ?? '', 2 * ($this->limits->maxSvgSegments - $this->segments) + 2);
                for ($i = 0; $i + 1 < count($points); $i += 2) {
                    Budget::check();
                    if ($i === 0) {
                        $path->move($points[0], $points[1]);
                    } else {
                        $path->line($points[$i], $points[$i + 1]);
                    }
                }
                if ($node->name === 'polygon' && $path->segments > 0) {
                    $path->close();
                }
        }
        $this->segments += $path->segments;
        ($this->spend)(0, $path->segments, 0);

        return $path;
    }

    /**
     * @param  array{float, float}  $viewport
     * @return array{float, float, float, float}|null
     */
    private function shape(Node $node, SvgStyle $style, Matrix $matrix, array $viewport): ?array
    {
        $outline = $this->outline($node, $style, null, $viewport);
        if ($outline === null || $outline->path === '') {
            return null;
        }
        $box = $outline->box();
        if (! $style->visible) {
            return $box;
        }
        // A line has no inside, nor has any outline without width or height; viewers would paint a
        // hairline for one.
        $flat = $node->name === 'line' || $box === null || $box[2] <= 0 || $box[3] <= 0;
        $fill = $flat ? null : $this->paint($style->fill, $style, $style->fillOpacity, $box, $viewport);
        $stroke = $style->strokeWidth > 0 ? $this->paint($style->stroke, $style, $style->strokeOpacity, $box, $viewport) : null;
        if ($fill === null && $stroke === null) {
            return $box;
        }
        $opacity = $style->opacity;
        // With one paint, the shape's opacity is that of the paint; with two, they must not show through each other.
        if ($opacity < 1 && ($fill === null || $stroke === null) && ! ($fill ?? $stroke) instanceof PathGradient) {
            $color = $fill ?? $stroke;
            $faded = new Color($color->red, $color->green, $color->blue, $color->alpha * $opacity);
            $fill = $fill === null ? null : $faded;
            $stroke = $stroke === null ? null : $faded;
            $opacity = 1.0;
        }
        $path = $outline->path;
        $this->wrapped($opacity, $style->clipPath, $matrix, function () use ($path, $matrix, $fill, $stroke, $style, $box): ?array {
            $this->commands[] = new DrawPath(
                $path,
                $matrix,
                $fill,
                $style->evenOdd,
                $stroke,
                $style->strokeWidth,
                $style->cap,
                $style->join,
                $style->miterLimit,
                $stroke === null ? [] : $style->dash,
                $style->dashOffset,
            );

            return $box;
        }, $viewport);

        return $box;
    }

    /**
     * @param  array{string|null, Color|null, bool}  $paint
     * @param  array{float, float, float, float}|null  $box
     * @param  array{float, float}  $viewport
     */
    private function paint(array $paint, SvgStyle $style, float $opacity, ?array $box, array $viewport): Color|PathGradient|null
    {
        [$id, $color, $current] = $paint;
        if ($opacity <= 0) {
            return null;
        }
        if ($id !== null) {
            $found = $this->paints->paint($id, $box, $viewport, $opacity);
            if ($found instanceof PathGradient) {
                return $found;
            }
            if ($found !== false) {
                return $found === null || $found->alpha <= 0 ? null : $found;
            }
            // Only the fallback after url() is left.
            $target = $this->find($id);
            $this->warnings->add($target?->name === 'pattern' ? 'SVG: patterns are not supported' : 'SVG: a fill or stroke refers to something that is no gradient');
        }
        $color = $current ? $style->color : $color;

        return $color === null || $color->alpha * $opacity <= 0 ? null
            : ($opacity >= 1 ? $color : new Color($color->red, $color->green, $color->blue, $color->alpha * $opacity));
    }

    /**
     * @param  array{float, float}  $viewport
     * @return array{float, float, float, float}|null
     */
    private function text(Node $node, SvgStyle $style, Matrix $matrix, array $viewport): ?array
    {
        $layout = new TextLayout(
            $viewport,
            function (Node $span, SvgStyle $parent) use ($viewport): SvgStyle {
                $this->enter($span);
                $style = $this->style($span, $parent, $viewport);
                // A span has no group of its own, so its opacity goes to its paint.
                $style->fillOpacity *= $style->opacity;
                $style->strokeOpacity *= $style->opacity;

                return $style;
            },
            $this->enter(...),
            function (int $length): void {
                $this->text += $length;
                if ($this->text > $this->limits->maxSvgText) {
                    throw new SvgRefused('it has too much text (Limits::$maxSvgText)');
                }
                ($this->spend)(0, 0, $length);
            },
            $this->fonts,
            $this->warnings,
        );
        $box = null;
        $started = false;
        foreach ($layout->place($node, $style) as $piece) {
            $look = $piece['style'];
            $font = $piece['font'];
            $size = $look->fontSize;
            $y = $piece['y'] + match ($look->baseline) {
                'middle' => 0.26 * $size,
                'central' => ($font->ascent($size) - $font->descent($size)) / 2,
                'hanging' => 0.8 * $font->ascent($size),
                'text-before-edge' => $font->ascent($size),
                'text-after-edge' => -$font->descent($size),
                default => 0.0,
            };
            $area = [$piece['x'], $y - $font->ascent($size), $piece['width'], $font->ascent($size) + $font->descent($size)];
            $box = self::union($box, $area);
            if (! $look->visible) {
                continue;
            }
            $fill = $this->paint($look->fill, $look, $look->fillOpacity, $area, $viewport);
            if ($fill instanceof PathGradient) {
                $this->warnings->add('SVG: a gradient on text is shown as one of its colours');
                $segments = $fill->gradient->segments;
                $fill = $segments[intdiv(count($segments), 2)][2];
            }
            if ($look->stroke[1] !== null || $look->stroke[2] || $look->stroke[0] !== null) {
                $this->warnings->add('SVG: strokes on text are not supported');
                $fill ??= $this->paint($look->stroke, $look, $look->strokeOpacity, $area, $viewport);
                $fill = $fill instanceof Color ? $fill : null;
            }
            if ($fill === null) {
                continue;
            }
            if (! $started) {
                $this->commands[] = new BeginTransform($matrix);
                $started = true;
            }
            $this->commands[] = new DrawText($piece['x'], PathData::clamp($y), $piece['text'], $font, $size, $fill, 0.0, $piece['rtl']);
        }
        if ($started) {
            $this->commands[] = new EndTransform;
        }

        return $box;
    }

    /**
     * @param  array{float, float}  $viewport
     * @return array{float, float, float, float}|null
     */
    private function image(Node $node, SvgStyle $style, Matrix $matrix, array $viewport): ?array
    {
        $href = trim($node->attributes['href'] ?? '');
        if (strncasecmp($href, 'data:', 5) !== 0) {
            if ($href !== '') {
                $this->warnings->add('SVG: <image> shows data: URLs only; external references are not loaded');
            }

            return null;
        }
        $image = ($this->images)($href);
        if ($image === null) {
            return null;
        }
        $length = fn (string $name, float $base): ?float => $this->length($node, $name, $base, $style->fontSize);
        $width = $length('width', $viewport[0]);
        $height = $length('height', $viewport[1]);
        $width ??= $height === null ? (float) $image->width : $height * $image->width / $image->height;
        $height ??= $width * $image->height / $image->width;
        if ($width <= 0 || $height <= 0) {
            return null;
        }
        $x = $length('x', $viewport[0]) ?? 0.0;
        $y = $length('y', $viewport[1]) ?? 0.0;
        [$align, $slice] = self::aspect($node);
        $map = $matrix->times(Drawing::fit([0.0, 0.0, (float) $image->width, (float) $image->height], $x, $y, $width, $height, $align, $slice));
        if ($style->visible && self::usable($map)) {
            $clip = $slice && $align !== null && $this->scopes < self::MAX_SCOPE;
            if ($slice && $align !== null && ! $clip) {
                $this->warnings->add('SVG: an <image> inside too many groups or clips is not clipped');
            }
            if ($clip) {
                $outline = new PathData($matrix);
                $outline->rect($x, $y, $width, $height, 0, 0);
                $this->commands[] = new BeginPathClip($outline->path);
            }
            array_push($this->commands, new BeginTransform($map), new DrawImage(0.0, 0.0, $image->width, $image->height, $image), new EndTransform);
            if ($clip) {
                $this->commands[] = new EndClip;
            }
        }

        return [$x, $y, $width, $height];
    }

    /** A length of an attribute, or null when the element does not have it or it cannot be read. */
    private function length(Node $node, string $name, float $base, float $em = 16.0): ?float
    {
        $text = $node->attributes[$name] ?? null;
        if ($text === null) {
            return null;
        }
        $value = Values::length($text, $base, $em);
        if ($value === null && ! in_array(strtolower(trim($text)), ['', 'auto'], true)) {
            $this->warnings->add("SVG: ignored invalid value for \"$name\"");
        }

        return $value;
    }

    /** @return array{float, float, float, float}|null */
    private function viewBox(Node $node): ?array
    {
        if (! isset($node->attributes['viewBox'])) {
            return null;
        }
        $v = Values::numbers($node->attributes['viewBox'], 4);
        if (count($v) !== 4 || $v[2] < 1e-6 || $v[3] < 1e-6) {
            $this->warnings->add('SVG: ignored invalid value for "viewBox"');

            return null;
        }

        return [$v[0], $v[1], $v[2], $v[3]];
    }

    /** @return array{array{float, float}|null, bool} preserveAspectRatio: where the free space goes, and slice */
    private static function aspect(Node $node): array
    {
        $text = trim($node->attributes['preserveAspectRatio'] ?? '');
        if (preg_match('~^(?:defer\s+)?(none|x(?:Min|Mid|Max)Y(?:Min|Mid|Max))(?:\s+(meet|slice))?$~D', $text, $match) !== 1) {
            return [[0.5, 0.5], false];
        }
        if ($match[1] === 'none') {
            return [null, false];
        }
        $share = static fn (string $word): float => ['Min' => 0.0, 'Mid' => 0.5, 'Max' => 1.0][$word] ?? 0.5;

        return [[$share(substr($match[1], 1, 3)), $share(substr($match[1], 5, 3))], ($match[2] ?? '') === 'slice'];
    }

    private static function usable(Matrix $m): bool
    {
        foreach ([$m->a, $m->b, $m->c, $m->d, $m->e, $m->f] as $entry) {
            if (! is_finite($entry) || abs($entry) > PathData::LIMIT) {
                return false;
            }
        }

        return abs($m->a * $m->d - $m->b * $m->c) > 1e-12;
    }

    /**
     * @param  array{float, float, float, float}|null  $a
     * @param  array{float, float, float, float}|null  $b
     * @return array{float, float, float, float}|null
     */
    private static function union(?array $a, ?array $b): ?array
    {
        if ($a === null || $b === null) {
            return $a ?? $b;
        }
        $x = min($a[0], $b[0]);
        $y = min($a[1], $b[1]);

        return [$x, $y, max($a[0] + $a[2], $b[0] + $b[2]) - $x, max($a[1] + $a[3], $b[1] + $b[3]) - $y];
    }

    /**
     * @param  array{float, float, float, float}  $box
     * @return array{float, float, float, float}
     */
    private static function mapped(array $box, Matrix $matrix): array
    {
        $across = $down = [];
        foreach ([[0, 0], [1, 0], [0, 1], [1, 1]] as [$right, $lower]) {
            [$across[], $down[]] = $matrix->apply($box[0] + $right * $box[2], $box[1] + $lower * $box[3]);
        }

        return [min($across), min($down), max($across) - min($across), max($down) - min($down)];
    }
}
