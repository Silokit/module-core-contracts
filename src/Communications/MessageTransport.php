<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Communications;

/**
 * One provider for one channel (rule communications.transport). The worker calls it outside any unit
 * of work. A transport never logs a recipient or content; its failures carry only the masked recipient.
 */
interface MessageTransport
{
    /** email or sms */
    public function channel(): string;

    /** The provider's name as recorded on the message (lowercase, e.g. smtp, twilio, log). */
    public function provider(): string;

    /**
     * @return string|null the provider's id for the message, when it gives one
     * @throws TransportFailure the provider refused it or the answer is unclear: the worker retries
     */
    public function send(OutboundMessage $message): ?string;
}
