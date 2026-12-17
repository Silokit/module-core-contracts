<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Channels;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Idempotency\IdempotencyKey;

/**
 * Inbound WhatsApp (adoption track, D60; rules channels.*; lifecycle `inbound-message`; operations
 * createConnection, getConnection, pauseConnection, resumeConnection, registerWhatsAppTemplate,
 * getInboundMessage, setChannelSettings, verifyChannelSubscription, receiveChannelWebhook; fetchMedia, D67). module-channels
 * implements it; applications reach it through Core (`$kit->extension('channels')`).
 *
 * Policy on `channel_connection`: CONFIGURE, READ; on `inbound_message`: READ, FETCH_MEDIA; on `channel_settings`:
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

    /** @param array{flood_cap_per_minute: int, retention_days: int, max_image_bytes?: int, reason: string} $settings */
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

    /**
     * The image of an inbound message (D67, rules channels.media-fetch and channels.media-sniff), for the inbound
     * handler while the message is being handed on, by the handler's principal (Policy FETCH_MEDIA on
     * `inbound_message`). Fetched from the provider with the connection's credentials, only from the provider's
     * hosts, read in full up to the Silo's `max_image_bytes`, and returned unchanged with its sniffed type and
     * SHA-256. Audited without bytes, caption or reference.
     *
     * @throws \SiloKit\Contracts\Error\SiloKitException POLICY_DENIED; VALIDATION_FAILED (not an image);
     *         MEDIA_UNAVAILABLE (not being handed on, closed, or gone at the provider); MEDIA_REFUSED (a check
     *         failed); a retryable error when the provider times out or fails
     */
    public function fetchMedia(SiloContext $context, Id $inboundId): InboundMedia;

    /**
     * Removes closed records older than the Silo's retention, and asks Twilio again to delete closed messages'
     * images still `media_cleanup: pending` (D67 I7). Returns how many records it removed.
     */
    public function purgeClosed(SiloContext $context, int $limit = 500): int;
}
