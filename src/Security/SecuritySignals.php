<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Security;

use SiloKit\Contracts\Identifier\SiloId;
use SiloKit\Contracts\Money\Money;

/**
 * How Core and modules tell Sniffer Dog what happened, without depending on module-security.
 * Attributes are what rules count by (principal, phone, ip, account, endpoint …); never secrets.
 * Callers decide what an error here means: request rate checks may proceed, money must not.
 */
interface SecuritySignals
{
    /** @param array<string, string> $attributes */
    public function observe(string $type, ?SiloId $siloId, array $attributes, ?Money $amount = null): SignalDecision;
}
