<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Event;

/**
 * Delivers outbox messages to a message broker (rule event.broker-delivery; `docs/framework-integration.md`
 * §5), for example a framework's message bus. Core's outbox relay calls it outside any database
 * transaction, at least once and in `sequence` order per aggregate, and marks a message `published` only
 * after publish() returns. Consumers deduplicate by `event_id` and commit their receipt with their effect.
 */
interface BrokerPublisher
{
    /**
     * Returns only once the broker has acknowledged the message.
     *
     * @param array<string, mixed> $envelope contracts event/envelope
     * @throws \Throwable when the broker did not acknowledge; the relay retries, then dead-letters
     */
    public function publish(array $envelope): void;
}
