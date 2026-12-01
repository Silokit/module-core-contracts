<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Audit;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Error\SiloKitException;

/**
 * Append-only, hash-chained audit. Sensitive operations fail closed if the record cannot be written.
 * Never pass secrets, tokens or credentials.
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
        string $result,
        ?string $reason = null,
        ?array $before = null,
        ?array $after = null,
        ?string $decisionId = null,
    ): string;
}
