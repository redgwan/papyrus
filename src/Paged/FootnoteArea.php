<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Css\Declaration;
use Papyrus\Css\Parser;
use Papyrus\Css\Values;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\BoxSizes;
use Papyrus\Layout\Fragment;
use Papyrus\Style\ComputedStyle;

/** The box at the bottom of one kind of page that holds the notes: @footnote inside @page. */
final class FootnoteArea
{
    /** A thin rule with a little room on both sides. The text keeps a quarter of the page. */
    private const string DEFAULTS = 'margin-top: 6pt; border-top: 0.5pt solid; padding-top: 4pt; max-height: 75%';

    private const string PROPERTIES = '/^(?:--|margin|border(?!-collapse|-spacing)|padding|background|max-height$)/';

    /** Its edges above and below the notes */
    private float $above;

    private float $below;

    private float $left;

    private float $marginTop;

    /**
     * @param  float  $width  Of the notes
     * @param  float  $pageWidth  Of the page's content area
     */
    private function __construct(private readonly ComputedStyle $style, public readonly float $width, private readonly float $pageWidth)
    {
        $this->marginTop = self::margin($style, 'marginTop', $pageWidth);
        $this->above = $this->marginTop + $style->borderTopWidth + $style->paddingTop->resolve($pageWidth);
        $this->below = $style->paddingBottom->resolve($pageWidth) + $style->borderBottomWidth + self::margin($style, 'marginBottom', $pageWidth);
        $this->left = self::margin($style, 'marginLeft', $pageWidth);
    }

    /**
     * The area on each kind of page. Notes run over pages with their lines kept, so it has one width.
     *
     * @return \WeakMap<PageStyle, self>
     */
    public static function all(PageStyles $styles, Warnings $warnings): \WeakMap
    {
        /** @var \WeakMap<PageStyle, self> $areas */
        $areas = new \WeakMap;
        $defaults = (new Parser($warnings))->parseInline(self::DEFAULTS);
        $width = $styles->contentWidth();
        $common = null;
        foreach ([3, 2, 1] as $number) {
            $page = $styles->page($number);
            if (isset($areas[$page])) {
                continue;
            }
            $declarations = array_values(array_filter($page->marginBoxes['footnote'] ?? [], static fn (Declaration $declaration): bool => self::allows($declaration, $warnings)));
            $style = $styles->styler->compute([...$defaults, ...$declarations], $page->style);
            $area = new self($style, self::inner($style, $width), $width);
            if ($area->width < 1) {
                $warnings->add('Ignored the margins, borders and padding of @footnote: they leave no room for notes');
                $style = self::plain($style, ['Left', 'Right']);
                $area = new self($style, $width, $width);
            }
            if ($common !== null && abs($area->width - $common->width) > 0.01) {
                $warnings->add('@footnote must give the notes the same width on every page; its left and right margins, borders and padding were kept as on other pages');
                $fields = [];
                foreach (['marginLeft', 'marginRight', 'paddingLeft', 'paddingRight', 'borderLeftWidth', 'borderRightWidth'] as $name) {
                    $fields[$name] = $common->style->$name;
                }
                $area = new self(self::with($style, $fields), $common->width, $width);
            }
            $common ??= $area;
            $areas[$page] = $area;
        }

        return $areas;
    }

    /** Without edges on a page that they would fill. */
    public function on(float $height, Warnings $warnings): self
    {
        if ($this->edges() <= $height / 2) {
            return $this;
        }
        $warnings->add('Left out the margins, borders and padding of the footnotes on pages that are too low for them');

        return new self(self::plain($this->style, ['Top', 'Bottom']), $this->width, $this->pageWidth);
    }

    /** What it takes besides the notes themselves. */
    public function edges(): float
    {
        return $this->above + $this->below;
    }

    /** The most that notes may take beside the text. */
    public function limit(float $height): float
    {
        return $this->style->maxHeight === null ? INF : max(0.0, $this->style->maxHeight->resolve($height));
    }

    /**
     * @param  list<array{Fragment, float, float}>  $notes  each with its height and the margin above it
     * @param  float  $height  Of the page's content area, at whose bottom it stands
     */
    public function fragment(array $notes, float $height): Fragment
    {
        $style = $this->style;
        $area = new Fragment(new Box(BoxKind::Block, $style), $this->left);
        $area->width = $this->width + BoxSizes::horizontalEdges($style, $this->pageWidth);
        $x = $style->borderLeftWidth + $style->paddingLeft->resolve($this->pageWidth);
        $y = $this->above - $this->marginTop;
        foreach ($notes as [$note, $used, $margin]) {
            $note->x = $x + BoxSizes::offsetX($note->box->style, $this->width, $note->width, 'start', $note->box->style->direction === 'rtl');
            $note->y = $y + $margin;
            $area->children[] = $note;
            $y += $used;
        }
        $total = $y + $this->below;
        $area->height = $y + $style->paddingBottom->resolve($this->pageWidth) + $style->borderBottomWidth;
        $area->y = max(0.0, $height - $total);
        // The painter takes the background of its first box for that of the page.
        $page = new Fragment(new Box(BoxKind::Block, new ComputedStyle(display: 'block')), width: $this->pageWidth, height: $height);
        $page->children = [$area];

        return $page;
    }

    private static function allows(Declaration $declaration, Warnings $warnings): bool
    {
        if ($declaration->name === 'float' && in_array(Values::keyword($declaration->value), ['bottom', 'none'], true)) {
            return false;
        }
        if (preg_match(self::PROPERTIES, $declaration->name) === 1) {
            return true;
        }
        $warnings->add("Ignored unsupported @footnote property \"{$declaration->name}\"");

        return false;
    }

    private static function margin(ComputedStyle $style, string $name, float $width): float
    {
        return max(0.0, $style->$name?->resolve($width) ?? 0.0);
    }

    private static function inner(ComputedStyle $style, float $width): float
    {
        return $width - self::margin($style, 'marginLeft', $width) - self::margin($style, 'marginRight', $width) - BoxSizes::horizontalEdges($style, $width);
    }

    /** @param list<string> $sides */
    private static function plain(ComputedStyle $style, array $sides): ComputedStyle
    {
        $fields = [];
        $zero = new \Papyrus\Style\Length(0);
        foreach ($sides as $side) {
            $fields += ["margin$side" => $zero, "padding$side" => $zero, "border{$side}Width" => 0.0];
        }

        return self::with($style, $fields);
    }

    /** @param array<string, mixed> $fields */
    private static function with(ComputedStyle $style, array $fields): ComputedStyle
    {
        return new ComputedStyle(...array_replace(get_object_vars($style), $fields));
    }
}
