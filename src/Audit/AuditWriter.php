<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Audit;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Error\SiloKitException;
use SiloKit\Contracts\Policy\Effect;

/**
 * Append-only, hash-chained audit (contracts `schemas/audit/record`). Sensitive operations fail closed
 * if the record can't be written. Never pass secrets, tokens or credentials; implementations also
 * redact never-log fields as a backstop.
 */
interface AuditWriter
{
    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     * @return string audit record id (aud_…)
     * @throws SiloKitException AUDIT_UNAVAILABLE
     */
    public function record(
        SiloContext $context,
        string $action,
        string $resourceType,
        ?string $resourceId,
        AuditResult $result,
        ?string $reason = null,
        ?array $before = null,
        ?array $after = null,
        ?Effect $decision = null,
        ?string $policyVersion = null,
    ): string;
}
