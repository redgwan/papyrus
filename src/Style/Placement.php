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
     * @param  string|null  $footnote  The footnote-policy (auto, line or block) of a note at the bottom of the page
     */
    public function __construct(
        public ?string $running = null,
        public ?Side $float = null,
        public ?Side $clear = null,
        public bool $isContext = false,
        public ?string $footnote = null,
    ) {
    }

    /** One object for all elements alike, or null for the usual case. */
    public static function of(?string $running, ?Side $float, ?Side $clear, bool $isContext, ?string $footnote = null): ?self
    {
        /** @var array<string, self> $known */
        static $known = [];
        if ($running !== null) {
            return new self($running, $float, $clear, $isContext);
        }
        if ($float === null && $clear === null && ! $isContext && $footnote === null) {
            return null;
        }

        return $known[($float->name ?? '').' '.($clear->name ?? '').' '.(int) $isContext.$footnote] ??= new self(null, $float, $clear, $isContext, $footnote);
    }
}
