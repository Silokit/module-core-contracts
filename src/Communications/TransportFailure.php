<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Communications;

/**
 * A provider did not accept a message, or its answer is unclear. The worker treats both as a failed
 * attempt (rule communications.retry). The message text is safe to log: never a recipient or content.
 */
final class TransportFailure extends \RuntimeException
{
}
