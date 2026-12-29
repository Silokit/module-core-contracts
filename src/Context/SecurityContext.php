<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Context;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Identifier\IdType;

/** Contracts `common/security-context`. Established server-side; never taken from the caller. */
final class SecurityContext
{
    public function __construct(
        public readonly ?string $ip,
        public readonly ?string $deviceId,
        public readonly AuthenticationAssurance $assurance,
        public readonly RiskLevel $risk,
        /** Set by the application's integration (D64) or Core (D73), never from client input. */
        public readonly InitiatedVia $initiatedVia = InitiatedVia::Direct,
        /** D73 AG6: the agent acting for the person, with `initiated_via: agent` only. */
        public readonly ?Id $agentClientId = null,
        /** D73 AG6: the delegation it acts under, with `initiated_via: agent` only. */
        public readonly ?Id $delegationId = null,
    ) {
        $agent = $initiatedVia === InitiatedVia::Agent;
        if ($agent !== ($agentClientId !== null) || $agent !== ($delegationId !== null)) {
            throw ContractViolation::validation('An agent request names its agent client and delegation; no other request does (D73 AG6).');
        }
        if ($agent !== ($assurance === AuthenticationAssurance::Delegated)) {
            throw ContractViolation::validation('An agent request is `delegated`, and only an agent request is (D73 AG6).');
        }
        if ($agent && ($agentClientId->type !== IdType::AgentClient || $delegationId->type !== IdType::Delegation)) {
            throw ContractViolation::validation('agent_client_id is agc_, delegation_id is dlg_.');
        }
    }

    /** D64: `direct` or `assistant`. An agent request is made with withAgent(). */
    public function withInitiatedVia(InitiatedVia $via): self
    {
        if ($via === InitiatedVia::Agent || $this->initiatedVia === InitiatedVia::Agent) {
            throw ContractViolation::validation('An agent request is made with withAgent(), and stays one (D73).');
        }

        return new self($this->ip, $this->deviceId, $this->assurance, $this->risk, $via);
    }

    /** D73 AG6: the same request, made by an agent for the person under a delegation: assurance `delegated`. */
    public function withAgent(Id $agentClientId, Id $delegationId): self
    {
        return new self($this->ip, $this->deviceId, AuthenticationAssurance::Delegated, $this->risk, InitiatedVia::Agent, $agentClientId, $delegationId);
    }

    /**
     * `initiated_via` is written only when it is not `direct`: absent means `direct`, so records made before D64, and
     * their audit hashes, are unchanged. An agent request adds its client and delegation.
     *
     * @return array{ip: ?string, device_id: ?string, authentication_assurance: string, risk_level: string, initiated_via?: string, agent_client_id?: string, delegation_id?: string}
     */
    public function toContract(): array
    {
        return [
            'ip' => $this->ip,
            'device_id' => $this->deviceId,
            'authentication_assurance' => $this->assurance->value,
            'risk_level' => $this->risk->value,
        ] + ($this->initiatedVia === InitiatedVia::Direct ? [] : ['initiated_via' => $this->initiatedVia->value])
          + ($this->agentClientId === null ? [] : ['agent_client_id' => (string) $this->agentClientId, 'delegation_id' => (string) $this->delegationId]);
    }
}
