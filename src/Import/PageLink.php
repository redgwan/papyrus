<?php

declare(strict_types=1);

namespace Papyrus\Import;

/** A link of an imported page, in the coordinates of the upright page. @internal */
final readonly class PageLink
{
    /**
     * @param  array{float, float, float, float}  $rect  left, bottom, width, height
     * @param  array{int, float, float}|null  $target  page number, x and y, when the link stays in the file
     */
    public function __construct(public array $rect, public ?string $uri, public ?array $target)
    {
    }
}
