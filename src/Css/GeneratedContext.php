<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Dom\Element;
use Papyrus\Style\ComputedStyle;

/**
 * What the content of ::before and ::after needs of the document around it.
 *
 * @phpstan-import-type Part from Content
 */
interface GeneratedContext
{
    /** A pseudo-element with this style is about to be generated. */
    public function begin(ComputedStyle $style): void;

    /**
     * The text of a function such as counter(), or an object standing for text that is not known yet.
     *
     * @param  Part  $part
     */
    public function generate(array $part, Element $element): string|object;
}
