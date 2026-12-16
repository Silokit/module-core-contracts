<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Communications;

use SiloKit\Contracts\Channels\WhatsAppConnection;

/**
 * One WhatsApp provider (D60 W6). The worker calls it outside any unit of work. It never logs a recipient,
 * content or secret; its failures carry only the masked recipient and the provider's error code.
 */
interface WhatsAppTransport
{
    /** meta or twilio */
    public function provider(): string;

    /**
     * @throws TransportFailure the provider refused it or the answer is unclear: the worker retries, unless
     *         `$e->permanent` says retrying cannot help
     */
    public function send(OutboundMessage $message, WhatsAppConnection $connection): WhatsAppSent;
}
