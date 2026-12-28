<?php

declare(strict_types=1);

namespace Papyrus\Css;

final class StyleSheet
{
    /** @var list<StyleRule> */
    public array $rules = [];

    /** @var list<PageRule> */
    public array $pages = [];

    /** @var list<array{declarations: list<Declaration>, directory: string}> */
    public array $fontFaces = [];

    /** @var list<string> Layer names in order of first appearance */
    public array $layers = [];
}
