<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Layout\Footnote;
use Papyrus\Layout\Fragment;

/** What one page holds between its margins. */
final readonly class PageContent
{
    /**
     * @param  Fragment|null  $notes  The footnotes, in a box as high as the page's content area
     * @param  list<Footnote>  $called  Notes whose call is on this page and on none before, in the order of the document
     */
    public function __construct(public Fragment $flow, public ?Fragment $notes = null, public array $called = [])
    {
    }
}
