<?php

declare(strict_types=1);

namespace Papyrus\Style;


/**
 * How an element leaves the flow, or stands beside what has left it. It stands aside so that a
 * style stays small: most elements have none.
 */
final readonly class Placement
{
    /**
     * @param  string|null  $running  The name under which position: running() takes the element out of the flow
     * @param  Side|null  $float  Left or Right
     * @param  bool  $isContext  Starts a block formatting context of its own (flow-root, overflow): it
     *                           holds its floats, and keeps beside those of others
     * @param  string|null  $position  relative, absolute or fixed
     * @param  array{Length|null, Length|null, Length|null, Length|null}  $offsets  top, right, bottom, left; null is auto
     * @param  int|null  $zIndex  null is auto
     * @param  bool  $inline  An absolute or fixed box that would have been inline
     */
    public function __construct(
        public ?string $running = null,
        public ?Side $float = null,
        public ?Side $clear = null,
        public bool $isContext = false,
        public ?string $position = null,
        public array $offsets = [null, null, null, null],
        public ?int $zIndex = null,
        public bool $inline = false,
    ) {
    }

    /** Out of the flow: absolute or fixed */
    public function isAbsolute(): bool
    {
        return $this->position === 'absolute' || $this->position === 'fixed';
    }

    /**
     * One object for all elements alike, or null for the usual case.
     *
     * @param  array{Length|null, Length|null, Length|null, Length|null}  $offsets
     */
    public static function of(?string $running, ?Side $float, ?Side $clear, bool $isContext, ?string $position = null, array $offsets = [null, null, null, null], ?int $zIndex = null, bool $inline = false): ?self
    {
        if ($position !== null) {
            return new self($running, $float, $clear, $isContext, $position, $offsets, $zIndex, $inline);
        }
        /** @var array<string, self> $known */
        static $known = [];
        if ($running !== null) {
            return new self($running, $float, $clear, $isContext);
        }
        if ($float === null && $clear === null && ! $isContext) {
            return null;
        }

        return $known[($float->name ?? '').' '.($clear->name ?? '').' '.(int) $isContext] ??= new self(null, $float, $clear, $isContext);
    }
}
