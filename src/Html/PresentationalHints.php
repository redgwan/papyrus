<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Dom\Element;
use Dom\Text;
use Papyrus\Budget;
use Papyrus\Text\Bidi\Bidi;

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
        if ($name === 'bdi' || $name === 'bdo' || $element->hasAttribute('dir')) {
            array_push($css, ...self::direction($element, $name));
        }
        if (! $element->hasAttributes()) {
            return implode(';', $css);
        }
        if ($name === 'img') {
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

    /**
     * The dir attribute and the elements bdi and bdo, as HTML renders them.
     *
     * @return list<string>
     */
    private static function direction(Element $element, string $name): array
    {
        $dir = strtolower($element->getAttribute('dir') ?? '');
        $valid = in_array($dir, ['ltr', 'rtl', 'auto'], true);
        $css = [];
        if ($dir === 'auto' || ($name === 'bdi' && ! $valid)) {
            $css[] = 'direction:'.self::firstStrong($element);
        } elseif ($valid) {
            $css[] = "direction:$dir";
        }
        if ($name === 'bdo') {
            $css[] = 'unicode-bidi:'.($valid ? 'isolate-override' : 'bidi-override');
        } elseif ($dir === 'auto' && ($name === 'pre' || $name === 'textarea')) {
            $css[] = 'unicode-bidi:plaintext';
        } elseif ($valid || $name === 'bdi') {
            $css[] = 'unicode-bidi:isolate';
        }

        return $css;
    }

    /**
     * The direction of the first strong character in an element, as dir=auto reads it. Parts with
     * a direction of their own are passed over, so that each text is read once in a document.
     */
    private static function firstStrong(Element $element): string
    {
        $node = $element->firstChild;
        while ($node !== null) {
            Budget::check();
            $inner = null;
            if ($node instanceof Text) {
                $data = mb_scrub($node->data, 'UTF-8');
                for ($offset = 0, $length = strlen($data); $offset < $length; $offset += strlen($part)) {
                    $part = mb_strcut($data, $offset, 256, 'UTF-8');
                    $classes = Bidi::classes($part);
                    $at = strcspn($classes, 'LRA');
                    if ($at < strlen($classes)) {
                        return $classes[$at] === 'L' ? 'ltr' : 'rtl';
                    }
                }
            } elseif ($node instanceof Element && ! in_array($node->localName, ['bdi', 'script', 'style', 'textarea'], true)
                && ! in_array(strtolower($node->getAttribute('dir') ?? ''), ['ltr', 'rtl', 'auto'], true)) {
                $inner = $node->firstChild;
            }
            if ($inner === null) {
                // The next node in document order, without leaving the element
                while ($node->nextSibling === null && $node->parentNode !== null && $node->parentNode !== $element) {
                    $node = $node->parentNode;
                }
                $inner = $node->nextSibling;
            }
            $node = $inner;
        }

        return 'ltr';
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
            if ($align === 'center') {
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
