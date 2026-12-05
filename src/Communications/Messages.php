<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Communications;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Idempotency\IdempotencyKey;

/**
 * A Silo's outbound email and SMS (adoption track D38 T3.2, D46; rules communications.*; lifecycle
 * `message`; operations sendMessage, getMessage, setCommunicationSettings). module-communications
 * implements it; applications reach it through Core (`$kit->extension('communications')`).
 *
 * Policy on `message`: SEND (attributes channel, category, purpose) and READ; on
 * `communication_settings`: CONFIGURE. Arrays are contracts documents: communications/message,
 * communications/settings.
 */
interface Messages
{
    /**
     * Checks, seals and queues a message, then returns it `queued`. Never calls a provider, so nothing a
     * provider does, and no cap, reaches the caller.
     *
     * @param array<string, mixed> $request contracts communications/send-request
     * @throws \SiloKit\Contracts\Error\SiloKitException VALIDATION_FAILED (marketing too), POLICY_DENIED
     */
    public function send(SiloContext $context, #[\SensitiveParameter] array $request, IdempotencyKey $key): array;

    /** @throws \SiloKit\Contracts\Error\SiloKitException RESOURCE_NOT_FOUND */
    public function message(SiloContext $context, Id $messageId): array;

    /** @param array{daily_cap: int, retention_days: int, reason: string} $settings */
    public function setSettings(SiloContext $context, array $settings, IdempotencyKey $key): array;

    /**
     * The worker: delivers up to $limit due messages of the context Silo (expiry, cap, transport,
     * retries) and erases the sealed part of each one that closes. Returns how many it handled. Run by
     * the operator or the framework integration until `module-workflow` schedules it.
     */
    public function deliverDue(SiloContext $context, int $limit = 50): int;

    /** Removes closed records older than the Silo's retention. Returns how many. */
    public function purgeClosed(SiloContext $context, int $limit = 500): int;
}
