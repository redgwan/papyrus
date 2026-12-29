<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\CounterFormat;

/**
 * The CSS counters of CSS Lists 3, followed through the document in order. Each change is
 * remembered, so that target-counter() can ask what a counter was at an earlier element.
 */
final class Counters
{
    /** Bytes of one counters() text */
    private const int MAX_TEXT = 4096;

    /** @var array<string, CounterNode> the innermost instance of each counter in scope */
    private array $heads = [];

    /** @var array<int, array<string, true>> names with an instance, by the depth that created it */
    private array $created = [];

    /** @var array<string, array{list<int>, list<CounterNode|null>}> the changes of each counter */
    private array $history = [];

    private int $changes = 0;

    public function __construct(private readonly Warnings $warnings, private readonly Limits $limits = new Limits())
    {
    }

    /** Resets, increments and sets for an element or pseudo-element at this depth. */
    public function apply(ComputedStyle $style, int $depth): void
    {
        foreach ($style->counterReset as [$name, $value]) {
            $head = $this->heads[$name] ?? null;
            // A sibling's instance of the same name is replaced, not hidden.
            $this->change($name, new CounterNode($value, $depth, $head?->level === $depth ? $head->outer : $head), $depth);
        }
        foreach ([[$style->counterIncrement, true], [$style->counterSet, false]] as [$list, $adds]) {
            foreach ($list as [$name, $value]) {
                $head = $this->heads[$name] ?? null;
                if ($adds && $head !== null) {
                    $value = max(-2147483648, min(2147483647, $head->value + $value));
                }
                $this->change($name, $head === null
                    ? new CounterNode($value, $depth, null)
                    : new CounterNode($value, $head->level, $head->outer), $head === null ? $depth : null);
            }
        }
    }

    /** Ends the instances created by the children of the element at this depth. */
    public function leave(int $depth): void
    {
        foreach ($this->created[$depth + 1] ?? [] as $name => $_) {
            $name = (string) $name;
            $head = $this->heads[$name] ?? null;
            while ($head !== null && $head->level > $depth) {
                $head = $head->outer;
            }
            $this->record($name, $head);
        }
        unset($this->created[$depth + 1]);
    }

    /** A mark for the present state of all counters. */
    public function now(): int
    {
        return $this->changes;
    }

    /**
     * counter(), or counters() when there is a separator.
     *
     * @param  int|null  $at  A mark from now(); null is the present
     */
    public function text(string $name, string $format, ?string $separator = null, ?int $at = null): string
    {
        $node = $at === null ? $this->heads[$name] ?? null : $this->at($name, $at);
        $text = CounterFormat::format($node->value ?? 0, $format);
        while ($separator !== null && ($node = $node?->outer) !== null) {
            $text = CounterFormat::format($node->value, $format).$separator.$text;
            if (strlen($text) > self::MAX_TEXT) {
                $this->warnings->add('Cut a counters() text that is too long');

                return mb_strcut($text, 0, self::MAX_TEXT, 'UTF-8');
            }
        }

        return $text;
    }

    private function at(string $name, int $mark): ?CounterNode
    {
        [$marks, $nodes] = $this->history[$name] ?? [[], []];
        $low = 0;
        $high = count($marks);
        while ($low < $high) {
            $middle = ($low + $high) >> 1;
            if ($marks[$middle] <= $mark) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }

        return $low === 0 ? null : $nodes[$low - 1];
    }

    /** @param int|null $created The depth, when this is a new instance */
    private function change(string $name, CounterNode $node, ?int $created): void
    {
        if ($this->changes >= $this->limits->maxCounterUpdates) {
            $this->warnings->add('Counters stopped changing: too many updates (Limits::$maxCounterUpdates)');

            return;
        }
        if ($created !== null) {
            $this->created[$created][$name] = true;
        }
        $this->record($name, $node);
    }

    private function record(string $name, ?CounterNode $node): void
    {
        if ($node === null) {
            unset($this->heads[$name]);
        } else {
            $this->heads[$name] = $node;
        }
        $this->history[$name] ??= [[], []];
        $this->history[$name][0][] = ++$this->changes;
        $this->history[$name][1][] = $node;
    }
}
