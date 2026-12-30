<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Dom\Element;
use Dom\Text;
use Papyrus\Budget;
use Papyrus\Svg\PathData;
use Papyrus\Svg\Values;
use Papyrus\Text\Bidi\Unicode;

/**
 * The CSS that an element's old presentational attributes stand for, as declarations for
 * Cascade::style, where every author rule beats them.
 */
final class PresentationalHints
{
    private const array FONT_SIZES = [1 => 10, 13, 16, 18, 24, 32, 48];

    private const array ALIGNED = ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th'];

    private const array COLOURED = ['body', 'div', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th'];

    private const array TABLE_PARTS = ['table', 'caption', 'colgroup', 'col', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th'];

    private const array NUMBERINGS = [
        '1' => 'decimal', 'a' => 'lower-alpha', 'A' => 'upper-alpha', 'i' => 'lower-roman', 'I' => 'upper-roman',
    ];

    private const array BULLETS = ['disc', 'circle', 'square'];

    private const array VECTOR = [
        'color' => '~^(?:#[0-9a-f]{3,8}|[a-z]+|(?:rgb|hsl|hwb)a?\([0-9a-z.,%\s/+-]*\))$~Di',
        'font-size' => '~^(?:\d*\.?\d+(?:px|pt|pc|mm|cm|in|q|em|rem|ex|%)?|(?:xx-|x-)?(?:small|large)|medium|smaller|larger)$~Di',
        'font-weight' => '~^(?:normal|bold|bolder|lighter|\d{1,4})$~Di',
        'font-style' => '~^(?:normal|italic|oblique)$~Di',
        'opacity' => '~^\d*\.?\d+%?$~D',
        'visibility' => '~^(?:visible|hidden|collapse)$~Di',
        'display' => '~^(?:none|inline|block|inline-block)$~Di',
        'direction' => '~^(?:ltr|rtl)$~Di',
    ];

    public static function of(Element $element): string
    {
        $name = $element->localName;
        $css = [];
        if ($name === 'noscript' && ! $element->hasAttribute('hidden')) {
            // Scripts never run, so their fallback shows.
            $css[] = 'display:inline';
        }
        if ($name === 'td' || $name === 'th') {
            array_push($css, ...self::cell($element));
        }
        if (! $element->hasAttributes() && $name !== 'bdi') {
            return implode(';', $css);
        }
        $language = $element->getAttribute('lang');
        if ($language !== null) {
            // Anything that is not a language tag leaves the language unknown.
            $language = trim($language);
            $css[] = '-x-lang:"'.(preg_match('/^[a-z0-9]{1,8}(?:-[a-z0-9]{1,8}){0,4}$/iD', $language) === 1 ? strtolower($language) : '').'"';
        }
        $direction = strtolower($element->getAttribute('dir') ?? '');
        if ($direction === 'ltr' || $direction === 'rtl') {
            $css[] = "direction:$direction";
        } elseif ($direction === 'auto' || $name === 'bdi') {
            $css[] = 'direction:'.(self::startsRightToLeft($element) ? 'rtl' : 'ltr');
        }
        if ($name === 'svg') {
            array_push($css, ...self::vectorSize($element, 'width'), ...self::vectorSize($element, 'height'), ...self::vector($element));
        } elseif ($name === 'img') {
            array_push($css, ...self::size($element, 'width'), ...self::size($element, 'height'));
        } elseif (in_array($name, self::TABLE_PARTS, true)) {
            array_push($css, ...self::table($element, $name));
        }
        if ($name === 'ol' || $name === 'ul' || $name === 'li') {
            $type = $element->getAttribute('type') ?? '';
            $bullet = strtolower($type);
            $style = self::NUMBERINGS[$type] ?? (in_array($bullet, self::BULLETS, true) ? $bullet : null);
            if ($style !== null) {
                $css[] = "list-style-type:$style";
            }
        }
        $align = strtolower($element->getAttribute('align') ?? '');
        if (in_array($align, ['left', 'right', 'center', 'justify'], true) && in_array($name, self::ALIGNED, true)) {
            $css[] = 'text-align:'.($align === 'center' ? '-webkit-center' : $align);
        }
        if (in_array($name, self::COLOURED, true) && ($color = self::color($element->getAttribute('bgcolor'))) !== null) {
            $css[] = "background-color:$color";
        }
        if ($name === 'font') {
            array_push($css, ...self::font($element));
        }

        return implode(';', $css);
    }

    /** @return list<string> The width or height of an inline <svg>, which may name a unit */
    private static function vectorSize(Element $element, string $name): array
    {
        $value = trim($element->getAttribute($name) ?? '');
        if (preg_match('/^\+?(\d{1,7}(?:\.\d{0,7})?|\.\d{1,7})(px|pt|pc|mm|cm|in|em|rem|ex|%)?$/iD', $value, $match) !== 1) {
            return [];
        }

        return ["$name:{$match[1]}".($match[2] ?? 'px')];
    }

    /**
     * The presentation attributes of an inline <svg> that the box in the page takes. What they say
     * goes into CSS text, so only values of a known shape pass.
     *
     * @return list<string>
     */
    private static function vector(Element $element): array
    {
        $css = [];
        foreach (self::VECTOR as $name => $pattern) {
            $value = trim($element->getAttribute($name) ?? '');
            if ($value !== '' && strlen($value) <= 200 && preg_match($pattern, $value) === 1) {
                $unit = $name === 'font-size' && is_numeric($value) ? 'px' : '';
                $css[] = "$name:$value$unit";
            }
        }
        $families = [];
        foreach (explode(',', substr($element->getAttribute('font-family') ?? '', 0, 500)) as $family) {
            $family = trim($family, " \t\r\n\f\"'");
            if (preg_match('~^[\p{L}\p{N} _-]{1,100}$~Du', $family) === 1) {
                $families[] = in_array(strtolower($family), ['serif', 'sans-serif', 'monospace'], true) ? $family : "\"$family\"";
            }
        }
        if ($families !== []) {
            $css[] = 'font-family:'.implode(',', $families);
        }
        // The attribute writes transforms its own way; CSS reads them as a matrix.
        $transform = trim($element->getAttribute('transform') ?? '');
        $matrix = $transform === '' ? null : Values::transform($transform);
        if ($matrix !== null) {
            $css[] = 'transform:matrix('.implode(',', array_map(
                static fn (float $v): string => PathData::number($v, 8),
                [$matrix->a, $matrix->b, $matrix->c, $matrix->d, $matrix->e, $matrix->f],
            )).')';
        }

        return $css;
    }

    /**
     * Whether the first letter in the element's text is of a right-to-left script, as dir=auto
     * asks. Elements with a direction of their own are not looked into, so that each text is
     * read for one element only.
     */
    private static function startsRightToLeft(Element $element): bool
    {
        $isolates = 0;
        $node = $element->firstChild;
        while ($node !== null) {
            Budget::check();
            if ($node instanceof Text) {
                $data = mb_scrub($node->data, 'UTF-8');
                // Text before the first letter or control says nothing; skip it in one step.
                for ($offset = 0, $length = strlen($data); preg_match('/[\p{L}\p{Mc}\x{200E}\x{200F}\x{2066}-\x{2069}]/u', $data, $match, PREG_OFFSET_CAPTURE, $offset) === 1; $offset = $match[0][1] + strlen($match[0][0])) {
                    $class = Unicode::bidiClass((int) mb_ord($match[0][0], 'UTF-8'));
                    if ($class === '6' || $class === '7' || $class === '8') {
                        $isolates++;
                    } elseif ($class === '9') {
                        $isolates = max(0, $isolates - 1);
                    } elseif ($isolates === 0 && ($class === 'L' || $class === 'R' || $class === 'A')) {
                        return $class !== 'L';
                    }
                }
            }
            $enter = $node instanceof Element && ! $node->hasAttribute('dir')
                && ! in_array($node->localName, ['bdi', 'script', 'style', 'textarea'], true);
            $next = $enter ? $node->firstChild : null;
            while ($next === null && $node !== null && $node !== $element) {
                $next = $node->nextSibling;
                $node = $node->parentNode;
                if ($next !== null || $node === $element) {
                    break;
                }
            }
            $node = $next;
        }

        return false;
    }

    /** @return list<string> */
    private static function table(Element $element, string $name): array
    {
        $css = [];
        if ($name !== 'tr' && $name !== 'thead' && $name !== 'tbody' && $name !== 'tfoot') {
            // Zero means no width, as in browsers.
            $css = array_filter(self::size($element, 'width'), static fn (string $size): bool => preg_match('/:0+(\.0+)?(px|%)$/D', $size) !== 1);
        }
        if (in_array($name, ['table', 'tr', 'td', 'th'], true)) {
            array_push($css, ...self::size($element, 'height'));
        }
        if ($name === 'table') {
            $border = self::pixels($element, 'border', 1);
            if ($border !== null) {
                $css[] = $border > 0 ? "border:{$border}px outset #808080" : 'border:0';
            }
            $spacing = self::pixels($element, 'cellspacing');
            if ($spacing !== null) {
                $css[] = "border-spacing:{$spacing}px";
            }
            $align = strtolower($element->getAttribute('align') ?? '');
            if ($align === 'center' || $align === 'right') {
                $css[] = 'margin-left:auto';
            }
            // "left" says something only where the containing block runs from right to left.
            if ($align === 'center' || $align === 'left') {
                $css[] = 'margin-right:auto';
            }
        }
        $align = strtolower($element->getAttribute('valign') ?? '');
        if (in_array($align, ['top', 'middle', 'bottom', 'baseline'], true)) {
            $css[] = "vertical-align:$align";
        }
        if (($name === 'td' || $name === 'th') && $element->hasAttribute('nowrap')) {
            $css[] = 'white-space:nowrap';
        }
        if ($name === 'caption' && strtolower($element->getAttribute('align') ?? '') === 'bottom') {
            $css[] = 'caption-side:bottom';
        }

        return array_values($css);
    }

    /**
     * What a table's border and cellpadding attributes say about each of its cells.
     *
     * @return list<string>
     */
    private static function cell(Element $cell): array
    {
        $table = $cell->parentElement?->parentElement?->parentElement;
        if ($table?->localName !== 'table') {
            return [];
        }
        $css = [];
        if ((self::pixels($table, 'border', 1) ?? 0) > 0) {
            $css[] = 'border:1px inset #808080';
        }
        $padding = self::pixels($table, 'cellpadding');
        if ($padding !== null) {
            $css[] = "padding:{$padding}px";
        }

        return $css;
    }

    /** A whole number of pixels, or null without the attribute; $default is for one that is not a number. */
    private static function pixels(Element $element, string $name, ?int $default = null): ?int
    {
        $value = $element->getAttribute($name);
        if ($value === null) {
            return null;
        }

        return preg_match('/^\s*(\d{1,5})/', $value, $match) === 1 ? (int) $match[1] : $default;
    }

    /** @return list<string> */
    private static function size(Element $element, string $side): array
    {
        return preg_match('/^\s*(\d{1,7}(?:\.\d+)?)\s*(%?)/', $element->getAttribute($side) ?? '', $match) === 1
            ? ["$side:$match[1]".($match[2] === '%' ? '%' : 'px')]
            : [];
    }

    /** @return list<string> */
    private static function font(Element $element): array
    {
        $css = [];
        $color = self::color($element->getAttribute('color'));
        if ($color !== null) {
            $css[] = "color:$color";
        }
        if (preg_match('/^\s*([+-]?)(\d{1,3})/', $element->getAttribute('size') ?? '', $match) === 1) {
            $number = (int) $match[2];
            $number = match ($match[1]) {
                '+' => 3 + $number,
                '-' => 3 - $number,
                default => $number,
            };
            $css[] = 'font-size:'.self::FONT_SIZES[max(1, min(7, $number))].'px';
        }
        $families = [];
        foreach (explode(',', substr($element->getAttribute('face') ?? '', 0, 200)) as $family) {
            // Only names that cannot end a string or a declaration are copied into CSS.
            $family = trim($family, " \t\r\n\"'");
            if (preg_match('/^[\p{L}\p{N} _\-]+$/u', $family) === 1) {
                $generic = in_array(strtolower($family), ['serif', 'sans-serif', 'monospace', 'cursive', 'fantasy'], true);
                $families[] = $generic ? $family : "'$family'";
            }
        }
        if ($families !== []) {
            $css[] = 'font-family:'.implode(',', $families);
        }

        return $css;
    }

    private static function color(?string $value): ?string
    {
        $value = trim($value ?? '');
        if (preg_match('/^[0-9a-f]{6}$/iD', $value) === 1) {
            return "#$value";
        }

        return preg_match('/^(#[0-9a-f]{3}|#[0-9a-f]{6}|[a-z]{1,30})$/iD', $value) === 1 ? $value : null;
    }
}
