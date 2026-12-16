<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Communications;

use SiloKit\Contracts\Identifier\Id;

/**
 * What a transport receives: one opened message. Lives only in the worker, between opening the sealed
 * part and the provider call. Never serialized; dumps show the masked recipient and no content.
 */
final class OutboundMessage
{
    /**
     * @param array<string, mixed> $content contracts communications/email-content, sms-content or whatsapp-content
     * @param Id|null $connectionId WhatsApp only: the connection that sends it (D60 W6)
     */
    public function __construct(
        public readonly Id $messageId,
        public readonly Recipient $recipient,
        public readonly string $purpose,
        #[\SensitiveParameter] public readonly array $content,
        public readonly ?Id $connectionId = null,
    ) {
    }

    public function __debugInfo(): array
    {
        return ['message_id' => $this->messageId->value, 'recipient' => $this->recipient->masked(), 'purpose' => $this->purpose];
    }

    public function __serialize(): array
    {
        throw new \LogicException('An opened message is never serialized.');
    }
}
