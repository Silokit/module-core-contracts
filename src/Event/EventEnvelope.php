<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Event;

use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Idempotency\Scope;
use SiloKit\Contracts\Time\Timestamp;

/**
 * Shared event envelope (contracts `schemas/event/envelope`). `data` is validated against
 * `events/<type>.v<version>.schema.json`. Ordering holds only per aggregate, via its sequence.
 */
final class EventEnvelope
{
    /** @param array<string, mixed> $data */
    public function __construct(
        public readonly Id $eventId,
        public readonly string $type,
        public readonly int $version,
        public readonly Scope $scope,
        public readonly string $aggregateType,
        public readonly string $aggregateId,
        public readonly int $aggregateSequence,
        public readonly Timestamp $occurredAt,
        public readonly string $producer,
        public readonly Id $correlationId,
        public readonly ?string $causationId,
        public readonly ?Id $requestId,
        public readonly array $data,
    ) {
        if ($version < 1 || $aggregateSequence < 1) {
            throw new \InvalidArgumentException('Event version and aggregate sequence start at 1.');
        }
    }

    /** @return array<string, mixed> */
    public function toContract(): array
    {
        return [
            'event_id' => $this->eventId->value,
            'event_type' => $this->type,
            'event_version' => $this->version,
            'scope' => $this->scope->toContract(),
            'aggregate' => ['type' => $this->aggregateType, 'id' => $this->aggregateId, 'sequence' => $this->aggregateSequence],
            'occurred_at' => $this->occurredAt->toString(),
            'producer' => $this->producer,
            'correlation_id' => $this->correlationId->value,
            'causation_id' => $this->causationId,
            'request_id' => $this->requestId?->value,
            'data' => $this->data,
        ];
    }
}
