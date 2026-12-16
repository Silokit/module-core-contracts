<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Channels;

use SiloKit\Contracts\Identifier\Id;

/**
 * What a WhatsApp transport needs to send on a connection: the provider's number id and the secrets opened
 * from the vault. Lives only in the worker. Never serialized; dumps show no secret.
 */
final class WhatsAppConnection
{
    /** @param array<string, string> $secrets Meta: access_token. Twilio: account_sid, auth_token. */
    public function __construct(
        public readonly Id $connectionId,
        public readonly string $provider,
        public readonly string $providerNumberRef,
        public readonly ?string $graphApiVersion,
        public readonly string $mode,
        #[\SensitiveParameter] public readonly array $secrets,
    ) {
    }

    public function secret(string $name): string
    {
        return $this->secrets[$name] ?? throw new \LogicException("The connection has no {$name}.");
    }

    public function __debugInfo(): array
    {
        return ['connection_id' => $this->connectionId->value, 'provider' => $this->provider, 'mode' => $this->mode];
    }

    public function __serialize(): array
    {
        throw new \LogicException('A connection with its secrets is never serialized.');
    }
}
