<?php

declare(strict_types=1);

namespace Papyrus\Style;

enum BorderStyle: string
{
    case None = 'none';
    case Hidden = 'hidden';
    case Solid = 'solid';
    case Dashed = 'dashed';
    case Dotted = 'dotted';
    case Double = 'double';
    case Groove = 'groove';
    case Ridge = 'ridge';
    case Inset = 'inset';
    case Outset = 'outset';
}
