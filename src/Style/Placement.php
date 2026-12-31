<?php

declare(strict_types=1);

namespace Papyrus\Style;


/**
 * How an element leaves the flow, or stands beside what has left it, and which pages it asks for.
 * It stands aside so that a
 * style stays small: most elements have none.
 */
final readonly class Placement
{
    /**
     * @param  string|null  $running  The name under which position: running() takes the element out of the flow
     * @param  Side|null  $float  Left or Right
     * @param  bool  $isContext  Starts a block formatting context of its own (flow-root, overflow): it
     *                           holds its floats, and keeps beside those of others
     * @param  string|null  $page  The page property; null is auto
     * @param  Side|null  $sideBefore  The page after a break before it must be a Left or Right one
     * @param  Side|null  $sideAfter  Likewise after a break after it
     */
    public function __construct(
        public ?string $running = null,
        public ?Side $float = null,
        public ?Side $clear = null,
        public bool $isContext = false,
        public ?string $page = null,
        public ?Side $sideBefore = null,
        public ?Side $sideAfter = null,
    ) {
    }

    /** One object for all elements alike, or null for the usual case. */
    public static function of(?string $running, ?Side $float, ?Side $clear, bool $isContext, ?string $page = null, ?Side $sideBefore = null, ?Side $sideAfter = null): ?self
    {
        /** @var array<string, self> $known */
        static $known = [];
        if ($running !== null || $page !== null || $sideBefore !== null || $sideAfter !== null) {
            return new self($running, $float, $clear, $isContext, $page, $sideBefore, $sideAfter);
        }
        if ($float === null && $clear === null && ! $isContext) {
            return null;
        }

        return $known[($float->name ?? '').' '.($clear->name ?? '').' '.(int) $isContext] ??= new self(null, $float, $clear, $isContext);
    }
}
