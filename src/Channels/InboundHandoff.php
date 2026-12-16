<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Channels;

use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Identifier\SiloId;

/**
 * Contracts channels/handoff: one opened inbound message. Lives only in the worker, between opening the
 * sealed part and the handler's return. Never serialized; dumps show ids and type only.
 */
final class InboundHandoff
{
    /**
     * @param array<string, mixed> $content contracts channels/inbound-content
     * @param array{channel: string, phone: string, asserted_at: string, provider_message_ref: string} $assertion contracts authentication/channel-assertion
     */
    public function __construct(
        public readonly Id $inboundId,
        public readonly Id $connectionId,
        public readonly SiloId $siloId,
        public readonly string $mode,
        #[\SensitiveParameter] public readonly array $content,
        #[\SensitiveParameter] public readonly array $assertion,
        public readonly string $providerSentAt,
        public readonly int $attempt,
    ) {
    }

    /** The sender, E.164: the asserted phone. */
    public function sender(): string
    {
        return $this->assertion['phone'];
    }

    public function __debugInfo(): array
    {
        return ['inbound_id' => $this->inboundId->value, 'connection_id' => $this->connectionId->value, 'type' => $this->content['type'] ?? null, 'attempt' => $this->attempt];
    }

    public function __serialize(): array
    {
        throw new \LogicException('An opened inbound message is never serialized.');
    }
}
