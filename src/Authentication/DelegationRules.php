<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Authentication;

use SiloKit\Contracts\Error\ErrorCode;

/**
 * Rules authentication.delegation and policy.agent-client (D73) as pure functions, matching contracts
 * `conformance/reference/rules.py`, `security/never-delegable.json` and vectors `agents.json`.
 */
final class DelegationRules
{
    public const MAX_SECONDS = 30 * 24 * 3600;

    /** contracts `security/never-delegable.json` (AG5), conformance-tested against it. */
    public const NEVER_RESOURCE_TYPES = ['payment_intent', 'payment_transaction', 'payout', 'refund', 'escrow', 'escrow_leg', 'ledger', 'journal', 'wallet',
        'fee_rule', 'fee_entitlement', 'fee_collection', 'receivable', 'reversal_receivable', 'payee_account', 'provider_account',
        'session', 'device', 'passkey', 'phone_binding', 'recovery', 'recovery_email', 'delegation', 'agent_client', 'consent',
        'erasure', 'policy', 'change', 'deployment', 'module', 'freeze', 'silo'];
    public const NEVER_ACTIONS = ['PAY', 'CAPTURE', 'REFUND', 'RELEASE', 'PAYOUT', 'SETTLE', 'CONFIRM_PAYMENT', 'RECORD_CASH', 'ERASE', 'AUTHORIZE',
        'DEPLOY', 'INSTALL_MODULE', 'FREEZE', 'UNFREEZE'];
    public const ALLOWED = [['resource_type' => 'consent', 'action' => 'WITHDRAW']];

    /** Policy decision reasons for an agent request, checked by Core before any rule. */
    public const DELEGATION_MISSING = 'delegation_missing';
    public const AGENT_CLIENT_BLOCKED = 'agent_client_blocked';
    public const NEVER_DELEGABLE = 'never_delegable';
    public const SCOPE_NOT_GRANTED = 'scope_not_granted';

    private function __construct()
    {
    }

    /** AG5: refused to every agent, SiloKit-wide, whatever the application's scopes say. */
    public static function neverDelegable(string $action, string $resourceType): bool
    {
        if (\in_array(['resource_type' => $resourceType, 'action' => $action], self::ALLOWED, true)) {
            return false;
        }

        return \in_array($action, self::NEVER_ACTIONS, true) || \in_array($resourceType, self::NEVER_RESOURCE_TYPES, true);
    }

    /** AG3: at most 30 days, and it ends after it starts. */
    public static function windowValid(\DateTimeImmutable $createdAt, \DateTimeImmutable $expiresAt): bool
    {
        $span = $expiresAt->getTimestamp() - $createdAt->getTimestamp();

        return $span > 0 && $span <= self::MAX_SECONDS;
    }

    /** AG3, AG7: resolved live on every request. */
    public static function active(?\DateTimeImmutable $revokedAt, \DateTimeImmutable $expiresAt, AgentClientStatus $client, \DateTimeImmutable $now): bool
    {
        return $revokedAt === null && $now < $expiresAt && $client !== AgentClientStatus::Blocked;
    }

    /**
     * policy.agent-client: why an agent request is denied before any rule, or null to go on to the rules.
     *
     * @param list<array{action: string, resource_type: string}>|null $covers what the delegation's scopes cover; null: no delegation
     */
    public static function precheck(?AgentClientStatus $client, ?array $covers, string $action, string $resourceType): ?string
    {
        return match (true) {
            $client === null || $covers === null => self::DELEGATION_MISSING,
            $client === AgentClientStatus::Blocked => self::AGENT_CLIENT_BLOCKED,
            self::neverDelegable($action, $resourceType) => self::NEVER_DELEGABLE,
            !\in_array(['action' => $action, 'resource_type' => $resourceType], $covers, true) => self::SCOPE_NOT_GRANTED,
            default => null,
        };
    }

    /** AG4: outside the granted scopes refuses with SCOPE_NOT_GRANTED; every other denial is POLICY_DENIED. */
    public static function refusalCode(string $reason): ErrorCode
    {
        return $reason === self::SCOPE_NOT_GRANTED ? ErrorCode::ScopeNotGranted : ErrorCode::PolicyDenied;
    }
}
