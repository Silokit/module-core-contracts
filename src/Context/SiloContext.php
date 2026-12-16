<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Context;

use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Identifier\SiloId;

/**
 * The immutable, verified context for one request or job (spec 3.3.3). Only a SiloResolver
 * creates it, after authentication, Hub membership and Silo checks. Business code receives it
 * and never builds one from caller input.
 */
final class SiloContext
{
    public function __construct(
        public readonly SiloId $siloId,
        public readonly Principal $principal,
        public readonly Id $requestId,
        public readonly Id $correlationId,
        public readonly SecurityContext $security,
        /** Roles of the active PERSONA in this Silo, or the service principal's granted scopes. */
        public readonly array $roles,
        /** Name of the database connection assigned to this Silo. Never shared across Silos. */
        public readonly string $connection,
        /** When Hub membership was last verified live (money/admin actions need a fresh check, F7). */
        public readonly \DateTimeImmutable $membershipVerifiedAt,
    ) {
    }

    /**
     * The same context for an action the signed-in person confirmed after the application's AI assistant proposed it
     * (D64, rule policy.initiated-via). Policy and audit see `security.initiated_via: assistant`; the actor, roles and
     * Silo are unchanged. Only the application's integration calls this, never on client input.
     */
    public function viaAssistant(): self
    {
        return new self($this->siloId, $this->principal, $this->requestId, $this->correlationId,
            $this->security->withInitiatedVia(InitiatedVia::Assistant), $this->roles, $this->connection, $this->membershipVerifiedAt);
    }
}
