<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Lifecycle;

final class Transition
{
    /** @param list<string> $guards guard names the implementation must enforce before transitioning */
    public function __construct(
        public readonly string $from,
        public readonly string $to,
        public readonly string $trigger,
        public readonly string $source,
        public readonly array $guards = [],
    ) {
    }

    /** `proposed:F#` transitions are unapproved v12.1.2 proposals and never live by default. */
    public function isProposed(): bool
    {
        return str_starts_with($this->source, 'proposed:');
    }
}
