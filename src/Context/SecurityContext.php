<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Context;

/** Contracts `common/security-context`. Established server-side; never taken from the caller. */
final class SecurityContext
{
    public function __construct(
        public readonly ?string $ip,
        public readonly ?string $deviceId,
        public readonly AuthenticationAssurance $assurance,
        public readonly RiskLevel $risk,
    ) {
    }

    /** @return array{ip: ?string, device_id: ?string, authentication_assurance: string, risk_level: string} */
    public function toContract(): array
    {
        return [
            'ip' => $this->ip,
            'device_id' => $this->deviceId,
            'authentication_assurance' => $this->assurance->value,
            'risk_level' => $this->risk->value,
        ];
    }
}
