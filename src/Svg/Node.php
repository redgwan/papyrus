<?php

declare(strict_types=1);

namespace Papyrus\Svg;

/** An element of an SVG, read from XML or from the HTML document. @internal */
final class Node
{
    /** @var list<Node|string> Text is kept only where it is drawn or read */
    public array $children = [];

    /** @var array<string, string> What the style sheets declare for this element */
    public array $sheet = [];

    /** @var array<string, string> The same, marked !important */
    public array $important = [];

    /** @param array<string, string> $attributes "xlink:href" is read as "href" */
    public function __construct(public readonly string $name, public array $attributes = [])
    {
    }

    /** Text that only comments divide is one, so that there are no more texts than elements. */
    public function addText(string $text): void
    {
        $last = count($this->children) - 1;
        if ($last >= 0 && is_string($this->children[$last])) {
            $this->children[$last] .= $text;
        } else {
            $this->children[] = $text;
        }
    }
}
