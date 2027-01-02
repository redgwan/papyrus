<?php

declare(strict_types=1);

namespace Papyrus\Tests\Wpt;

final readonly class Result
{
    public function __construct(public Outcome $outcome, public string $detail = '')
    {
    }
}
