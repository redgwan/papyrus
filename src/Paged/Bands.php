<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Paint\Page;

/**
 * The header and footer of Document::header() and footer(): how much room they take from the
 * content of a page, and where they stand. They are as wide as the content of their page.
 */
final class Bands
{
    /** @var array<int|string, array{float, float}> Their heights by content width, that of the first page first */
    private array $heights = [];

    /** @var array{int, list<string>} What they were measured with last */
    private array $numbers = [0, []];

    /** Whether they are left out of the whole document */
    private bool $isOff = false;

    private readonly ?Box $header;

    private readonly ?Box $footer;

    public function __construct(PageSetup $setup, private readonly PageStyles $styles, private readonly Stamp $stamp, private readonly Warnings $warnings)
    {
        $this->header = $setup->header;
        $this->footer = $setup->footer;
        // With numbers as wide as allowed, so the content area is known before the count.
        $this->measure($setup->limits->maxPages);
    }

    /** Whether one of them has this placeholder: {page} or {pages}. */
    public function show(string $placeholder): bool
    {
        return ! $this->isOff && (self::has($this->header, $placeholder) || self::has($this->footer, $placeholder));
    }

    /**
     * @param  list<string>  $numbers  With formats of its own, what "{page}" writes on different pages
     * @param  bool  $grows  The room only grows, as no further pass comes
     * @return bool Whether a height has changed
     */
    public function measure(int $largest, array $numbers = [], bool $grows = false): bool
    {
        if ($this->isOff) {
            return false;
        }
        $before = $this->heights;
        $this->numbers = [$largest, $numbers];
        $width = $this->styles->contentWidth();
        foreach ([(string) $width => $width] + array_map(floatval(...), array_combine(array_keys($before), array_keys($before))) as $key => $at) {
            [$header, $footer] = $this->at($at);
            $this->heights[$key] = $grows ? [max($header, $before[$key][0] ?? 0.0), max($footer, $before[$key][1] ?? 0.0)] : [$header, $footer];
        }
        foreach ($this->styles->plain() as $style) {
            if ($style->contentWidth() === $width && ! self::leavesRoom($style, $this->heights[(string) $width])) {
                $this->warnings->add('Ignored header and footer: they leave no room for content');
                $this->isOff = true;

                return $before !== [];
            }
        }

        return $this->heights !== $before;
    }

    /** @return array{float, float} Top and height of the content area of a page */
    public function area(PageStyle $style): array
    {
        [$above, $below] = $this->on($style) ?? [0.0, 0.0];
        $top = max($style->marginTop, $above);

        return [$top, $style->height - $top - max($style->marginBottom, $below)];
    }

    /**
     * @param  string  $number  What the page shows
     * @param  int  $total  Pages of the document
     */
    public function paint(PageStyle $style, Page $page, string $number, int $total): void
    {
        $heights = $this->on($style);
        if ($heights === null) {
            return;
        }
        [$above, $below] = $heights;
        $half = $style->marginBottom / 2;
        foreach ([
            [$this->header, $above <= $style->marginTop / 2 ? $style->marginTop / 2 : max(0.0, $style->marginTop - $above)],
            [$this->footer, $below <= $half ? $style->height - $half - $below : $style->height - max($style->marginBottom, $below)],
        ] as [$box, $y]) {
            if ($box !== null) {
                $this->stamp->paint($this->stamp->layout(self::numbered($box, $number, $total), $style->contentWidth()), $page, $style->marginLeft, $y);
            }
        }
    }

    /** @return array{float, float}|null Heights of the header and footer; null when the page has neither */
    private function on(PageStyle $style): ?array
    {
        if ($this->isOff || ($this->header === null && $this->footer === null)) {
            return null;
        }
        $width = $style->contentWidth();
        $heights = $this->heights[(string) $width] ??= $this->at($width);
        if (! self::leavesRoom($style, $heights)) {
            $this->warnings->add('Left out the header and footer on pages where they leave no room for content');

            return null;
        }

        return $heights;
    }

    /** @param array{float, float} $heights */
    private static function leavesRoom(PageStyle $style, array $heights): bool
    {
        return $style->height - max($style->marginTop, $heights[0]) - max($style->marginBottom, $heights[1]) >= 1;
    }

    /** @return array{float, float} */
    private function at(float $width): array
    {
        [$largest, $numbers] = $this->numbers;
        $number = str_repeat('8', min(18, strlen((string) $largest)));
        $heights = [0.0, 0.0];
        foreach ($numbers === [] ? [$number] : $numbers as $page) {
            Budget::check();
            foreach ([$this->header, $this->footer] as $i => $box) {
                if ($box !== null) {
                    $heights[$i] = max($heights[$i], $this->stamp->layout(self::numbered($box, $page, $number), $width)->height);
                }
            }
        }

        return $heights;
    }

    private static function has(?Box $box, string $placeholder): bool
    {
        return $box !== null && (($box->kind === BoxKind::Text && str_contains($box->text, $placeholder))
            || array_any($box->children, static fn (Box $child): bool => self::has($child, $placeholder)));
    }

    /** A copy of the template with the page numbers filled in. */
    private static function numbered(Box $box, string $number, int|string $total): Box
    {
        $copy = clone $box;
        if ($box->kind === BoxKind::Text) {
            $copy->text = strtr($box->text, ['{page}' => $number, '{pages}' => (string) $total]);
        }
        $copy->children = array_map(static fn (Box $child): Box => self::numbered($child, $number, $total), $box->children);

        return $copy;
    }
}
