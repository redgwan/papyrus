<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Layout\Box;
use Papyrus\Layout\BreakToken;
use Papyrus\Layout\PageTurns;
use Papyrus\Layout\TableModels;
use Papyrus\Style\Side;

/**
 * Tells PageStyles what each page of one run is: its name, and whether it stays blank so that the
 * content after it begins on the side it asks for.
 */
final class PageSequence
{
    private readonly PageTurns $turns;

    private string $name = '';

    /** @var array<string, int> Pages by name, since a box with that name last began */
    private array $counts = [];

    /** The side on which the content that comes next must begin */
    private ?Side $side = null;

    /** Where the text of the last page that was not blank ended */
    private ?BreakToken $done = null;

    public function __construct(Box $root, private readonly PageStyles $styles, TableModels $tables)
    {
        $this->turns = new PageTurns($root, $tables);
        [$this->name, $side] = $this->turns->first();
        $styles->begin($side);
    }

    /**
     * @param  BreakToken|null  $token  Where the text goes on
     * @return bool Whether the page stays blank, and the text waits for the one after it
     */
    public function next(int $number, ?BreakToken $token): bool
    {
        if ($token !== null && $token !== $this->done) {
            $this->done = $token;
            [$this->name, $this->side, $begins] = $this->turns->after($token) ?? [$this->name, null, false];
            if ($begins) {
                $this->counts[$this->name] = 0;
            }
        }
        $isBlank = $this->side !== null && $this->styles->side($number) !== $this->side;
        $this->side = null;
        $place = $isBlank ? 0 : $this->counts[$this->name] = ($this->counts[$this->name] ?? 0) + 1;
        $this->styles->assign($number, $this->name, $isBlank, $place);

        return $isBlank;
    }
}
