<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Communications;

/**
 * A provider did not accept a message, or its answer is unclear. The worker treats both as a failed
 * attempt (rule communications.retry), unless `permanent` says retrying cannot help (an invalid number, a
 * template that does not exist): then the message gives up at once with `providerCode` (D60 W6). The
 * message text is safe to log: never a recipient, content or secret.
 */
final class TransportFailure extends \RuntimeException
{
    public function __construct(
        string $message = '',
        public readonly bool $permanent = false,
        public readonly ?string $providerCode = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
