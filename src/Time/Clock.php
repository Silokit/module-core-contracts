<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Time;

/** Time source. Implementations must return UTC. Inject it; never call `new DateTime()` in domain code. */
interface Clock
{
    public function now(): Timestamp;
}
