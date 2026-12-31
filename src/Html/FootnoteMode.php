<?php

declare(strict_types=1);

namespace Papyrus\Html;

/** Whether a document can have footnotes, and where their numbers come from. */
enum FootnoteMode
{
    /** In headers and footers, which have no room for notes */
    case None;
    /** Numbers follow the "footnote" counter through the document */
    case Counted;
    /** Numbers start again on each page, so only the layout knows them */
    case ByPage;
}
