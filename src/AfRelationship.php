<?php

declare(strict_types=1);

namespace Papyrus;

/** What an attached file is to the document: the /AFRelationship of an associated file. */
enum AfRelationship: string
{
    /** The pages were made from it. */
    case Source = 'Source';
    /** It holds data that the pages show, such as the numbers behind a chart. */
    case Data = 'Data';
    /** The same content in another form. */
    case Alternative = 'Alternative';
    /** Extra information. */
    case Supplement = 'Supplement';
    case Unspecified = 'Unspecified';
}
