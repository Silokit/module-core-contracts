<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Channels;

use SiloKit\Contracts\Communications\Recipient;
use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Identifier\Id;

/**
 * What module-communications asks module-channels before and while sending on WhatsApp (D60 W6, W7). Both
 * modules are SiloKit's; an application never calls it.
 */
interface Conversations
{
    /** The last inbound time from this WhatsApp recipient on the connection, or null (contracts channels/window). */
    public function lastInboundAt(SiloContext $context, Id $connectionId, Recipient $recipient): ?string;

    /** @return list<array{name: string, language: string, category: string, parameter_count: int, provider_template_ref: ?string}> */
    public function templates(SiloContext $context, Id $connectionId): array;

    /**
     * The active connection with its secrets opened, for the transport.
     *
     * @throws \SiloKit\Contracts\Error\SiloKitException RESOURCE_NOT_FOUND, or VALIDATION_FAILED when paused
     */
    public function sendingConnection(SiloContext $context, Id $connectionId): WhatsAppConnection;
}
