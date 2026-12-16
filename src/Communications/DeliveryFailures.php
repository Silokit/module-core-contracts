<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Communications;

use SiloKit\Contracts\Context\SiloContext;

/**
 * Rule communications.whatsapp-failure: module-channels reports a failure a provider posted after accepting
 * a message. module-communications records it once on the sent message; an unknown id is ignored.
 */
interface DeliveryFailures
{
    public function recordDeliveryFailure(SiloContext $context, string $provider, string $providerMessageId, string $code, string $failedAt): void;
}
