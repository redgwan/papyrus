<?php

declare(strict_types=1);

namespace Papyrus\Pdf;

use Papyrus\Style\CounterFormat;
use Papyrus\Style\CounterLetters;

/**
 * The numbers a viewer shows for the pages (/PageLabels). They are written only when some
 * document numbers its pages otherwise than by their place in it.
 *
 * @internal
 */
final class PageLabels
{
    /** @var list<array{int, string}> the number and list style of each page */
    private array $pages = [];

    private bool $needed = false;

    /** The next page of the file, and the number it has unless number() says otherwise. */
    public function add(int $number): void
    {
        $this->pages[] = [$number, 'decimal'];
    }

    /**
     * The number the last page shows.
     *
     * @param  bool  $chosen  Whether the style was chosen by the caller, so that viewers should show it too
     */
    public function number(int $number, string $style, bool $chosen = false): void
    {
        $last = count($this->pages) - 1;
        $this->needed = $this->needed || $number !== $this->pages[$last][0]
            || ($chosen && (preg_match('/-(?:roman|alpha|latin)$/', $style) === 1 || self::isText($style)));
        $this->pages[$last] = [$number, $style];
    }

    /** @return list<array{startPage: int, style?: string, prefix?: string, firstNumber?: int}> none when not needed */
    public function ranges(): array
    {
        if (! $this->needed) {
            return [];
        }
        $ranges = [];
        $next = null;
        foreach ($this->pages as $index => [$number, $style]) {
            // PDF letters go a..z, aa, bb, which is not how CSS continues.
            [$kind, $max] = match ($style) {
                'lower-roman', 'upper-roman' => [$style, 3999],
                'lower-alpha', 'lower-latin' => ['lower-alpha', 26],
                'upper-alpha', 'upper-latin' => ['upper-alpha', 26],
                default => ['decimal', PHP_INT_MAX],
            };
            // A viewer cannot count to such a number, so it is given as text.
            if (self::isText($style) || $number < 1 || ($number > $max && str_ends_with($kind, 'alpha'))) {
                // Zero and below in decimal digits, as for the other numbers a viewer cannot be told the script of.
                $ranges[] = ['startPage' => $index, 'prefix' => $number < 1 ? (string) $number : CounterFormat::format($number, $style)];
                $next = null;

                continue;
            }
            $kind = $number > $max ? 'decimal' : $kind;
            if ($next !== [$kind, $number]) {
                $ranges[] = ['startPage' => $index, 'style' => $kind, 'firstNumber' => $number];
            }
            $next = [$kind, $number + 1];
        }

        return $ranges;
    }

    /** Whether the style counts in letters or signs that PDF has no labels for, so each page gets its text. */
    private static function isText(string $style): bool
    {
        return $style === 'lower-greek' || $style === 'hebrew' || CounterLetters::has($style);
    }
}
