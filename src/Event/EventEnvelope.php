<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Event;

use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Idempotency\Scope;
use SiloKit\Contracts\Time\Timestamp;

/** Shared event envelope (contracts `schemas/event/envelope`). Payload shapes live in `events/`. */
final class EventEnvelope
{
    /** @param array<string, mixed> $data */
    public function __construct(
        public readonly Id $eventId,
        public readonly string $type,
        public readonly int $version,
        public readonly Scope $scope,
        public readonly Timestamp $occurredAt,
        public readonly Id $correlationId,
        public readonly array $data,
    ) {
    }
}
