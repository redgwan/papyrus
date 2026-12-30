<?php

declare(strict_types=1);

namespace Papyrus\Svg;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Text;
use Papyrus\Budget;
use Papyrus\Css\MediaContext;
use Papyrus\Css\MediaQuery;
use Papyrus\Css\Parser;
use Papyrus\Css\StyleSheet;
use Papyrus\Css\Tokenizer;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Paint\Drawing;
use Papyrus\Paint\Image;
use Papyrus\Style\BorderStyle;
use Papyrus\Style\ComputedStyle;
use Papyrus\Text\FontProvider;

/**
 * The SVG pictures of one document, from files, data: URLs and inline <svg>. Equal ones are one
 * Image, so that the PDF holds them once, and what they cost is counted against one total.
 */
final class SvgImages
{
    private const string SVG = 'http://www.w3.org/2000/svg';

    /** Bytes of a <style media="">: reading a query takes many times its size */
    private const int MAX_MEDIA = 1000;

    /** Elements whose text is drawn or read */
    private const array WITH_TEXT = ['text', 'tspan', 'style', 'a', 'textPath'];

    private int $elements = 0;

    private int $segments = 0;

    private int $text = 0;

    private int $stops = 0;

    /** Style rules tried on elements */
    private int $matches = 0;

    /** Set while a drawing is being made, inside which there can be no other */
    private bool $building = false;

    /**
     * For each HTML document: its style rules for SVG, the drawings of its inline SVG by what
     * they are made of, and the elements that one of them refers to in another.
     *
     * @var \WeakMap<HTMLDocument, array{rules: SheetRules, drawn: \ArrayObject<string, Image|false>, shared: \ArrayObject<string, Node|false>}>
     */
    private \WeakMap $documents;

    /** @param \Closure(string): ?Image $images Loads the data: URL of an <image> */
    public function __construct(
        private readonly FontProvider $fonts,
        private readonly \Closure $images,
        private readonly Warnings $warnings,
        private readonly Limits $limits = new Limits(),
        private readonly MediaContext $media = new MediaContext(),
    ) {
        $this->documents = new \WeakMap();
    }

    /** Whether the bytes look like an SVG file. */
    public static function is(string $bytes): bool
    {
        $head = substr($bytes, 0, 4096);
        if (str_starts_with($head, "\xFF\xFE") || str_starts_with($head, "\xFE\xFF")) {
            $head = str_replace("\0", '', substr($head, 2));
        }
        $head = ltrim($head, "\xEF\xBB\xBF \t\r\n\f");

        return str_starts_with($head, '<') && preg_match('~<(?:[\w.-]+:)?svg[\s/>]~i', $head) === 1;
    }

    /**
     * The picture of an SVG file, or null after a warning.
     *
     * @param  \Closure(string): void  $refuse  Says why the picture is not shown
     */
    public function file(string $bytes, \Closure $refuse): ?Image
    {
        if ($this->building) {
            $refuse('an SVG inside an SVG <image> is not supported');

            return null;
        }
        if (strlen($bytes) > $this->limits->maxSvgBytes) {
            $refuse('SVG is too large (over Limits::maxSvgBytes)');

            return null;
        }
        $this->building = true;
        try {
            $this->checkTotals();
            Budget::need(4 * strlen($bytes));
            $count = 0;
            $root = (new XmlReader($this->warnings))->read(
                $bytes,
                min($this->limits->maxSvgElements, $this->limits->maxTotalSvgElements - $this->elements),
                $this->limits->maxSvgDepth,
                $count,
            );
            $this->spend($count, 0, 0);
            $rules = $this->rulesIn($root);

            return self::image($this->builder(null, $rules)->build($root));
        } catch (SvgRefused $e) {
            $refuse($e->getMessage());

            return null;
        } finally {
            $this->building = false;
        }
    }

    /** Notes the style sheets of an HTML document, which apply to its inline SVG. */
    public function page(HTMLDocument $document, StyleSheet $styles): void
    {
        if (isset($this->documents[$document]) || $document->getElementsByTagNameNS(self::SVG, 'svg')->length === 0) {
            return;
        }
        $rules = new SheetRules($this->warnings, $this->tried(...));
        $rules->add($styles, $document);
        $this->documents[$document] = ['rules' => $rules, 'drawn' => new \ArrayObject(), 'shared' => new \ArrayObject()];
    }

    /** The picture of an inline <svg>, or null after a warning. */
    public function inline(Element $element, ComputedStyle $style): ?Image
    {
        $document = $element->ownerDocument;
        if (! $document instanceof HTMLDocument || ! isset($this->documents[$document])) {
            return null;
        }
        ['rules' => $rules, 'drawn' => $drawn, 'shared' => $shared] = $this->documents[$document];
        $this->building = true;
        try {
            $count = $bytes = 0;
            $hash = hash_init('xxh128');
            $root = $this->convert($element, $rules, $count, $bytes, 1, $hash);
            $context = new SvgStyle();
            $context->color = $style->color;
            $context->fontFamily = $style->fontFamily === [] ? $context->fontFamily : $style->fontFamily;
            $context->fontSize = $style->fontSize;
            $context->fontWeight = $style->fontWeight;
            $context->italic = $style->italic;
            $context->visible = $style->visible;
            $context->rtl = $style->direction === 'rtl';
            $width = $style->width !== null && $style->width->percent === 0.0 ? $style->width->px : null;
            $height = $style->height !== null && $style->height->percent === 0.0 ? $style->height->px : null;
            // The viewport is the content box.
            if ($style->borderBox) {
                if ($width !== null) {
                    $width = max(0.0, $width - $style->paddingLeft->px - $style->paddingRight->px
                        - ($style->borderLeftStyle === BorderStyle::None ? 0.0 : $style->borderLeftWidth)
                        - ($style->borderRightStyle === BorderStyle::None ? 0.0 : $style->borderRightWidth));
                }
                if ($height !== null) {
                    $height = max(0.0, $height - $style->paddingTop->px - $style->paddingBottom->px
                        - ($style->borderTopStyle === BorderStyle::None ? 0.0 : $style->borderTopWidth)
                        - ($style->borderBottomStyle === BorderStyle::None ? 0.0 : $style->borderBottomWidth));
                }
            }
            if ($style->textTransform !== 'none') {
                $this->warnings->add('SVG: "text-transform" is not supported');
            }
            if (isset($root->attributes['viewBox'])) {
                $width = $height = null;
            }
            hash_update($hash, serialize([$context, $width, $height]));
            $key = hash_final($hash);
            if (! isset($drawn[$key])) {
                $drawn[$key] = false;
                $this->checkTotals();
                $elsewhere = function (string $id) use ($document, $rules, $shared): ?Node {
                    if (! isset($shared[$id])) {
                        $target = $document->getElementById($id);
                        $shared[$id] = false;
                        if ($target !== null && $target->namespaceURI === self::SVG) {
                            $count = $bytes = 0;
                            $shared[$id] = $this->convert($target, $rules, $count, $bytes, 1, null);
                            $this->spend($count, 0, 0);
                        }
                    }

                    return $shared[$id] ?: null;
                };
                $this->spend($count, 0, 0);
                $drawn[$key] = self::image($this->builder($elsewhere, $rules)->build($root, $context, $width, $height));
            }

            return $drawn[$key] ?: null;
        } catch (SvgRefused $e) {
            $this->warnings->add('An inline <svg> was left out: '.$e->getMessage());

            return null;
        } finally {
            $this->building = false;
        }
    }

    /** @param (\Closure(string): ?Node)|null $elsewhere */
    private function builder(?\Closure $elsewhere, SheetRules $rules): Builder
    {
        $images = function (string $url): ?Image {
            if (preg_match('~^data:image/(?:png|jpe?g)[;,]~i', $url) !== 1) {
                $this->warnings->add('SVG: <image> shows PNG and JPEG data: URLs only');

                return null;
            }
            $image = ($this->images)($url);

            return $image?->drawing === null ? $image : null;
        };
        $stops = function (int $count): bool {
            if ($this->stops + $count > $this->limits->maxTotalGradientStops) {
                return false;
            }
            $this->stops += $count;

            return true;
        };

        return new Builder($this->fonts, $images, $this->spend(...), $stops, $elsewhere, $this->warnings, $this->limits);
    }

    /** Once a total is passed, nothing more is read, so that refused pictures cost no time. */
    private function checkTotals(): void
    {
        $this->spend(0, 0, 0);
    }

    private function tried(int $count = 1): void
    {
        if (($this->matches += $count) > $this->limits->maxSelectorMatches) {
            throw new SvgRefused('the style rules of its SVG match too often (Limits::$maxSelectorMatches)');
        }
    }

    private function spend(int $elements, int $segments, int $text): void
    {
        $this->elements += $elements;
        $this->segments += $segments;
        $this->text += $text;
        $over = match (true) {
            $this->elements > $this->limits->maxTotalSvgElements => 'maxTotalSvgElements',
            $this->segments > $this->limits->maxTotalSvgSegments => 'maxTotalSvgSegments',
            $this->text > $this->limits->maxTotalSvgText => 'maxTotalSvgText',
            default => null,
        };
        if ($over !== null) {
            throw new SvgRefused("the SVG pictures of the document are too much together (Limits::\$$over)");
        }
    }

    /** Reads the <style> elements of a file and puts what they say on its elements. */
    private function rulesIn(Node $root): SheetRules
    {
        $rules = new SheetRules($this->warnings, $this->tried(...));
        $css = '';
        $stack = [$root];
        while (($node = array_pop($stack)) !== null) {
            Budget::check();
            $style = $node->name === 'style' && $this->forPrint($node->attributes['media'] ?? '');
            foreach ($node->children as $child) {
                if ($child instanceof Node) {
                    $stack[] = $child;
                } elseif ($style) {
                    $css .= $child;
                }
            }
            if ($style) {
                $css .= "\n";
            }
        }
        if (trim($css) === '') {
            return $rules;
        }
        if (str_contains($css, '@import') || str_contains($css, '@font-face')) {
            $this->warnings->add('SVG: external references are not loaded, and "@import" and "@font-face" in an SVG are ignored');
        }
        $sheet = new StyleSheet();
        (new Parser($this->warnings, $this->limits, $this->media))->parse($css, $sheet);
        $rules->add($sheet);
        if (! $rules->isEmpty()) {
            $this->apply($rules, $root, []);
        }

        return $rules;
    }

    /** As the style sheets of the page are read. */
    private function forPrint(string $media): bool
    {
        if (strlen($media) > self::MAX_MEDIA) {
            $this->warnings->add('SVG: a <style> with a media attribute over '.self::MAX_MEDIA.' bytes is ignored');

            return false;
        }

        return MediaQuery::matches(Parser::trim(Tokenizer::tokenize($media)), $this->warnings, $this->media);
    }

    /** @param list<Node> $ancestors */
    private function apply(SheetRules $rules, Node $node, array $ancestors): void
    {
        Budget::check();
        $rules->apply($node, null, $ancestors);
        $ancestors[] = $node;
        foreach ($node->children as $child) {
            if ($child instanceof Node) {
                $this->apply($rules, $child, $ancestors);
            }
        }
    }

    /** An element of the HTML document and what is in it, as an SVG file would give it. */
    private function convert(Element $element, SheetRules $rules, int &$count, int &$bytes, int $depth, ?\HashContext $hash): Node
    {
        Budget::check();
        if (++$count > $this->limits->maxSvgElements) {
            throw new SvgRefused('it has too many elements (Limits::$maxSvgElements)');
        }
        if ($depth > $this->limits->maxSvgDepth) {
            throw new SvgRefused('it is nested too deep (Limits::$maxSvgDepth)');
        }
        $attributes = [];
        foreach ($element->attributes as $attribute) {
            $name = $attribute->name;
            $this->weigh($bytes, strlen($attribute->value));
            if ($name === 'xlink:href') {
                $attributes['href'] ??= $attribute->value;
            } elseif ($name === 'xml:space' || ! str_contains($name, ':')) {
                $attributes[$name] = $attribute->value;
            }
        }
        $name = (string) $element->localName;
        $node = new Node($name, Node::bounded($name, $attributes, $this->warnings));
        $rules->apply($node, $element);
        if ($hash !== null) {
            // Value by value: serialize() would copy what may be most of the memory.
            self::hashed($hash, $node->name);
            foreach ([$node->attributes, $node->sheet, $node->important] as $values) {
                hash_update($hash, count($values).':');
                foreach ($values as $name => $value) {
                    self::hashed($hash, (string) $name);
                    self::hashed($hash, $value);
                }
            }
        }
        foreach ($element->childNodes as $child) {
            if ($child instanceof Element) {
                if ($child->namespaceURI === self::SVG) {
                    $node->children[] = $this->convert($child, $rules, $count, $bytes, $depth + 1, $hash);
                }
            } elseif ($child instanceof Text && in_array($node->name, self::WITH_TEXT, true)) {
                $this->weigh($bytes, strlen($child->data));
                $node->addText($child->data);
                if ($hash !== null) {
                    hash_update($hash, 't');
                    self::hashed($hash, $child->data);
                }
            }
        }
        if ($hash !== null) {
            hash_update($hash, ')');
        }

        return $node;
    }

    /** An inline <svg> may have no more in its attributes and texts than a file may have at all. */
    private function weigh(int &$bytes, int $more): void
    {
        $bytes += $more;
        if ($bytes > $this->limits->maxSvgBytes) {
            throw new SvgRefused('SVG is too large (over Limits::maxSvgBytes)');
        }
    }

    /** With its length, so that where one value ends is part of what is hashed. */
    private static function hashed(\HashContext $hash, string $value): void
    {
        hash_update($hash, strlen($value).':');
        hash_update($hash, $value);
    }

    private static function image(Drawing $drawing): Image
    {
        $ratio = $drawing->ratio();
        $width = $drawing->width ?? ($drawing->height !== null && $ratio !== null ? $drawing->height / $ratio : 300.0);
        $height = $drawing->height ?? ($ratio !== null ? $width * $ratio : 150.0);
        // Proportions are divided by these, so neither is 0; a picture of no size draws nothing.
        $whole = static fn (float $size): int => (int) round(max(1.0, min(100_000.0, $size)));
        if ($width <= 0 || $height <= 0) {
            $drawing = new Drawing($drawing->width, $drawing->height, null, null, false, []);
        }

        return new Image('', $whole($width), $whole($height), $drawing);
    }
}
