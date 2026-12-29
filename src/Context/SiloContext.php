<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Context;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Identifier\SiloId;
use SiloKit\Contracts\Policy\PolicyDelegation;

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
        /** D73: the live delegation an agent acts under, resolved when its token was verified; null for every other request. */
        public readonly ?PolicyDelegation $delegation = null,
    ) {
        $agent = $security->initiatedVia === InitiatedVia::Agent;
        if ($agent !== ($delegation !== null)
            || ($delegation !== null && (!$delegation->agentClientId->equals($security->agentClientId) || !$delegation->delegationId->equals($security->delegationId)))) {
            throw ContractViolation::validation('An agent context carries the delegation its security context names; no other context does (D73).');
        }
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

    /**
     * The same context for a request an outside agent makes for the person under a delegation (D73 AG6). Only Core
     * calls this, with the live delegation AgentDelegations::verifyAgentAccess() resolved for this request; Policy
     * then checks it before any rule (policy.agent-client) and audit records "by agent X for person Y". The actor
     * stays the person.
     */
    public function forAgent(PolicyDelegation $delegation): self
    {
        return new self($this->siloId, $this->principal, $this->requestId, $this->correlationId,
            $this->security->withAgent($delegation->agentClientId, $delegation->delegationId), $this->roles, $this->connection,
            $this->membershipVerifiedAt, $delegation);
    }
}
