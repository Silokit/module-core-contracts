<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Policy;

use SiloKit\Contracts\Authentication\AgentClientStatus;
use SiloKit\Contracts\Identifier\Id;

/**
 * Contracts `policy/request.delegation` (D73 AG4–AG6): what Core resolves from the live delegation for a request with
 * `initiated_via: agent`, never from the caller. Policy checks it before any rule (policy.agent-client) and sets
 * attribute `agent.client_status`.
 */
final class PolicyDelegation
{
    /**
     * @param list<string> $scopes
     * @param list<array{action: string, resource_type: string}> $covers what the granted scopes cover
     */
    public function __construct(
        public readonly Id $agentClientId,
        public readonly Id $delegationId,
        public readonly AgentClientStatus $clientStatus,
        public readonly array $scopes,
        public readonly array $covers,
    ) {
    }

    /** @return array<string, mixed> contracts policy/request.delegation */
    public function toContract(): array
    {
        return ['agent_client_id' => (string) $this->agentClientId, 'delegation_id' => (string) $this->delegationId,
            'client_status' => $this->clientStatus->value, 'scopes' => $this->scopes, 'covers' => $this->covers];
    }
}
