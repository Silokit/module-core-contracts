<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Event;

/**
 * An event consumer in a module. Delivery is at least once and may be out of order across
 * aggregates: put the local effect inside $tx->run() so duplicates are skipped atomically.
 */
interface Consumer
{
    /** Stable, unique consumer name, e.g. "ecommerce.release-on-delivery". Part of the receipt key. */
    public function name(): string;

    /** @return list<string> event types handled, e.g. ["OrderDelivered"] */
    public function subscribesTo(): array;

    /** @param array<string, mixed> $envelope contract event envelope */
    public function handle(array $envelope, EventTransaction $tx): void;
}
