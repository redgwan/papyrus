<?php

declare(strict_types=1);

namespace Papyrus\Tests\Wpt;

enum Outcome: string
{
    case Pass = 'pass';
    case Fail = 'fail';
    /** Papyrus said it ignored something, so a match would prove nothing. */
    case Unsupported = 'unsupported';
    /** Nothing was drawn, so a match would prove nothing. */
    case Blank = 'blank';
    /** Papyrus threw. */
    case Error = 'error';
}
