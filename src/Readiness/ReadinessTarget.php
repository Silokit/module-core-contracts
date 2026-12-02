<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Readiness;

use SiloKit\Contracts\Deployment\Environment;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Identifier\SiloId;

/** What a readiness report is bound to: one Silo, one environment, one built artifact. */
final class ReadinessTarget
{
    public function __construct(
        public readonly SiloId $siloId,
        public readonly Environment $environment,
        public readonly string $artifactDigest,
    ) {
        if (preg_match('/^sha256:[0-9a-f]{64}$/D', $artifactDigest) !== 1) {
            throw ContractViolation::validation('Artifact digest must be sha256:<64 hex>.');
        }
    }

    public function equals(self $other): bool
    {
        return $this->siloId->value === $other->siloId->value && $this->environment === $other->environment && $this->artifactDigest === $other->artifactDigest;
    }
}
