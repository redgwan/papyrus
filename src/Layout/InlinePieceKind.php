<?php

declare(strict_types=1);

namespace Papyrus\Layout;

enum InlinePieceKind
{
    case Text;
    case Space;
    case Open;
    case Close;
    case Image;
    case Break;
}
