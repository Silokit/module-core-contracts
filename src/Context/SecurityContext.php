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
        /** Set by the application's integration, never from client input (D64). */
        public readonly InitiatedVia $initiatedVia = InitiatedVia::Direct,
    ) {
    }

    public function withInitiatedVia(InitiatedVia $via): self
    {
        return new self($this->ip, $this->deviceId, $this->assurance, $this->risk, $via);
    }

    /**
     * `initiated_via` is written only when it is `assistant`: absent means `direct`, so records made before D64, and
     * their audit hashes, are unchanged.
     *
     * @return array{ip: ?string, device_id: ?string, authentication_assurance: string, risk_level: string, initiated_via?: string}
     */
    public function toContract(): array
    {
        return [
            'ip' => $this->ip,
            'device_id' => $this->deviceId,
            'authentication_assurance' => $this->assurance->value,
            'risk_level' => $this->risk->value,
        ] + ($this->initiatedVia === InitiatedVia::Direct ? [] : ['initiated_via' => $this->initiatedVia->value]);
    }
}
