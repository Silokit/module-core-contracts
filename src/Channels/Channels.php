<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Channels;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Idempotency\IdempotencyKey;

/**
 * Inbound WhatsApp (adoption track, D60; rules channels.*; lifecycle `inbound-message`; operations
 * createConnection, getConnection, pauseConnection, resumeConnection, registerWhatsAppTemplate,
 * getInboundMessage, setChannelSettings, verifyChannelSubscription, receiveChannelWebhook). module-channels
 * implements it; applications reach it through Core (`$kit->extension('channels')`).
 *
 * Policy on `channel_connection`: CONFIGURE, READ; on `inbound_message`: READ; on `channel_settings`:
 * CONFIGURE. Arrays are contracts documents: channels/connection, channels/inbound-message,
 * channels/settings, communications/whatsapp-template.
 */
interface Channels
{
    /** @param array<string, mixed> $request contracts channels/create-connection-request */
    public function createConnection(SiloContext $context, array $request, IdempotencyKey $key): array;

    /** @throws \SiloKit\Contracts\Error\SiloKitException RESOURCE_NOT_FOUND */
    public function connection(SiloContext $context, Id $connectionId): array;

    public function pause(SiloContext $context, Id $connectionId, string $reason, IdempotencyKey $key): array;

    public function resume(SiloContext $context, Id $connectionId, string $reason, IdempotencyKey $key): array;

    /** @param array<string, mixed> $template contracts communications/whatsapp-template */
    public function registerTemplate(SiloContext $context, array $template, IdempotencyKey $key): array;

    /** @param array{flood_cap_per_minute: int, retention_days: int, reason: string} $settings */
    public function setSettings(SiloContext $context, array $settings, IdempotencyKey $key): array;

    /** @throws \SiloKit\Contracts\Error\SiloKitException RESOURCE_NOT_FOUND */
    public function inboundMessage(SiloContext $context, Id $inboundId): array;

    /**
     * The provider webhook (GET handshake or POST), unauthenticated. The integration resolves the connection's
     * Silo and calls with that Silo's operator context, as for payment webhooks (spec 3.4.1). Verifies
     * the signature before reading anything, stores each message sealed and once, records delivery failures,
     * and answers. Never runs application code (rule channels.intake). Every refusal is WEBHOOK_REJECTED with
     * no detail.
     */
    public function receive(SiloContext $system, Id $connectionId, WebhookRequest $request): WebhookAnswer;

    /**
     * The worker: hands up to $limit due messages of the context Silo to $handler, one per sender at a time
     * (rules channels.sender-order, channels.flood-cap, channels.handler-retry), and erases each sealed part
     * that closes. Returns how many it handed on. Run until `module-workflow` schedules it.
     */
    public function handOnDue(SiloContext $context, InboundHandler $handler, int $limit = 50): int;

    /** Removes closed records older than the Silo's retention. Returns how many. */
    public function purgeClosed(SiloContext $context, int $limit = 500): int;
}
