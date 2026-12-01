<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Event;

/**
 * Spec 7.1 step 5: a consumer records idempotency atomically with its local effect. run() opens one
 * transaction in the event's scope, records the receipt (contracts event/consumer-receipt, unique on
 * consumer + event_id) and runs $effect; both commit or neither does.
 */
interface EventTransaction
{
    /**
     * @param callable(mixed $connection): void $effect the local effect, given the transaction's connection
     * @return bool false when this consumer already processed this event: the effect did not run
     */
    public function run(string $consumer, string $eventId, callable $effect): bool;
}
