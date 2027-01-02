<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** What a parent tells a child about the space it may use on the current page. */
final readonly class Constraints
{
    /**
     * @param  float  $width  Width of the containing block's content box
     * @param  float  $available  Height left on this page from the child's top edge
     * @param  bool  $atPageTop  Nothing precedes the child on this page, so it must place
     *                           something even if that overflows. This guarantees progress.
     * @param  float  $reserve  Height the ancestors' bottom edges need after the child's last
     *                          content. Only content that ends the child has to leave room for it.
     * @param  FloatSpace|null  $floats  Where the child's border box begins among the floats around it;
     *                                   null where none can be
     */
    public function __construct(
        public float $width,
        public float $available,
        public bool $atPageTop,
        public float $reserve = 0.0,
        public ?FloatSpace $floats = null,
    ) {
    }
}
