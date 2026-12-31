<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Dom\Element;
use Papyrus\Css\GeneratedContext;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Layout\FootnoteNumber;
use Papyrus\Style\ComputedStyle;

/** Counters and target references for the content of ::before and ::after. */
final class Generator implements GeneratedContext
{
    /** Depth of the pseudo-element being generated */
    public int $depth = 1;

    /** Whether the number of a footnote is left for the layout into pages */
    public bool $isNumberedByPage = false;

    public function __construct(public readonly Counters $counters, private readonly Warnings $warnings)
    {
    }

    public function begin(ComputedStyle $style): void
    {
        $this->counters->apply($style, $this->depth);
    }

    public function generate(array $part, Element $element): string|object
    {
        if ($part[0] === 'counter') {
            if ($this->isNumberedByPage && $part[1] === Counters::FOOTNOTE) {
                return new FootnoteNumber($part[2]);
            }

            return $this->counter($part[1], $part[2], $part[3]);
        }
        if ($part[0] === 'target-counter' || $part[0] === 'target-text') {
            $href = $part[1][0] === 'string' ? $part[1][1] : $element->getAttribute($part[1][1]) ?? '';

            return $part[0] === 'target-text'
                ? new TargetReference($href, null, $part[2])
                : new TargetReference($href, $part[2], $part[3], $part[4]);
        }

        return '';
    }

    /** @param int|null $state The counters as they were at another element, or null for now */
    public function counter(string $name, string $format, ?string $separator, ?int $state = null): string
    {
        if ($name === 'page' || $name === 'pages') {
            $this->warnings->add("counter($name) works in page margin boxes only; in the text, use target-counter() for a page number");

            return '';
        }

        return $this->counters->text($name, $format, $separator, $state);
    }
}
