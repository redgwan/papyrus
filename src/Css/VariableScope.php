<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Budget;

/**
 * The custom properties in effect on an element: a large base shared down the tree, and the
 * few changes on top of it, so that an element does not copy what it inherits.
 */
final readonly class VariableScope
{
    private const int MAX_OVERLAY = 16;

    /** Memory for one property in an array, with room to grow */
    private const int ENTRY_BYTES = 100;

    /**
     * @param  array<string, list<Token>>  $base
     * @param  array<string, list<Token>|null>  $overlay  null removes an inherited property
     */
    public function __construct(private array $base = [], private array $overlay = [])
    {
    }

    /** @return list<Token>|null */
    public function get(string $name): ?array
    {
        return array_key_exists($name, $this->overlay) ? $this->overlay[$name] : $this->base[$name] ?? null;
    }

    /** @param array<string, list<Token>|null> $changes */
    public function with(array $changes, VariableBudget $budget): self
    {
        foreach ($changes as $name => $value) {
            // Setting what is already inherited, as "*" rules do, costs nothing.
            if ($value === $this->get($name)) {
                unset($changes[$name]);
            }
        }
        if ($changes === []) {
            return $this;
        }
        Budget::need(self::ENTRY_BYTES * (count($this->overlay) + count($changes)));
        $overlay = array_replace($this->overlay, $changes);
        $budget->charge(count($overlay));
        if (count($overlay) <= self::MAX_OVERLAY) {
            return new self($this->base, $overlay);
        }
        $budget->charge(count($this->base));

        return new self(self::merge($this->base, $overlay));
    }

    /**
     * What ComputedStyle::$custom shows: everything when that is cheap, and only the changes
     * on top of a large inherited set.
     *
     * @return array<string, list<Token>>
     */
    public function visible(VariableBudget $budget): array
    {
        if ($this->overlay === []) {
            return $this->base;
        }
        $base = count($this->base) <= self::MAX_OVERLAY ? $this->base : [];
        $result = self::merge($base, $this->overlay);
        $budget->charge(count($result));

        return $result;
    }

    /**
     * @param  array<string, list<Token>>  $base
     * @param  array<string, list<Token>|null>  $overlay
     * @return array<string, list<Token>>
     */
    private static function merge(array $base, array $overlay): array
    {
        // Changing $base copies it, and may double it.
        Budget::need(self::ENTRY_BYTES * (count($base) + count($overlay)));
        foreach ($overlay as $name => $value) {
            if ($value === null) {
                unset($base[$name]);
            } else {
                $base[$name] = $value;
            }
        }

        return $base;
    }
}
