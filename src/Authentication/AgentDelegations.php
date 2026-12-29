<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Authentication;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Policy\PolicyDelegation;

/**
 * Agents acting for a person (D73 AG1–AG8; contracts `authentication` 0.5.0; rule authentication.delegation).
 * module-auth implements it in the Hub beside sessions (v12.1.38 §7); the bundle's OAuth endpoints and consent page
 * call it, and Core verifies every agent token with it before building the request's context.
 *
 * The application declares its scopes (DelegationScope) to module-auth; nothing here grants a never-delegable
 * action (AG5). Codes, verifiers and tokens are #[\SensitiveParameter] and never logged (rule
 * authentication.code-secrecy). Arrays are contracts documents.
 */
interface AgentDelegations
{
    /**
     * The scopes the application declares, for its consent page (AG2, AG4); empty when agents are not configured.
     *
     * @return list<DelegationScope>
     */
    public function scopes(): array;

    /** AG3: the longest a delegation may last here, in days (at most 30). */
    public function maxDays(): int;

    /**
     * AG1: an agent registers itself (RFC 7591, a public client) and starts `unverified`.
     *
     * @param array<string, mixed> $request contracts authentication/agent-client-registration-request
     * @return array<string, mixed> contracts authentication/agent-client
     * @throws \SiloKit\Contracts\Error\SiloKitException VALIDATION_FAILED, RATE_LIMITED
     */
    public function registerClient(SiloContext $caller, array $request): array;

    /** @return array<string, mixed> contracts authentication/agent-client @throws \SiloKit\Contracts\Error\SiloKitException RESOURCE_NOT_FOUND */
    public function client(SiloContext $caller, Id $agentClientId): array;

    /**
     * AG1, AG7: the installation's Admin verifies or blocks a client; blocking ends every delegation it holds at once.
     *
     * @return array<string, mixed> contracts authentication/agent-client
     * @throws \SiloKit\Contracts\Error\SiloKitException POLICY_DENIED, VALIDATION_FAILED (blocking without a reason)
     */
    public function setClientStatus(SiloContext $admin, Id $agentClientId, AgentClientStatus $status, ?string $reason): array;

    /**
     * AG1, AG7: the installation's agent clients for its Admin, newest first, optionally only those of one status. Each
     * says how many people hold a live delegation to it and when one was last used.
     *
     * @param int $limit 1 to 500
     * @return list<array{client: array<string, mixed>, people: int, last_used_at: string|null}> client: contracts authentication/agent-client
     * @throws \SiloKit\Contracts\Error\SiloKitException POLICY_DENIED, VALIDATION_FAILED (a limit out of range)
     */
    public function clients(SiloContext $admin, ?AgentClientStatus $status = null, int $limit = 100): array;

    /**
     * AG2: the signed-in person, on the application's own consent page, allows the agent the scopes it asked for. The
     * delegation is made now; the authorization code returned is single use, bound to the PKCE challenge and the
     * redirect URI, and short-lived.
     *
     * @param array<string, mixed> $request contracts authentication/authorization-request
     * @return array{code: string, delegation: array<string, mixed>} the code for the redirect, and contracts authentication/delegation
     * @throws \SiloKit\Contracts\Error\SiloKitException VALIDATION_FAILED (unknown client, redirect or scope), POLICY_DENIED (a blocked client, not a person)
     */
    public function authorize(SiloContext $person, array $request, \DateTimeImmutable $expiresAt): array;

    /**
     * The token endpoint: the code and its PKCE verifier for the delegation's tokens (audience and channel `agent`).
     *
     * @return array<string, mixed> contracts authentication/token-pair
     * @throws \SiloKit\Contracts\Error\SiloKitException UNAUTHENTICATED for every mismatch alike
     */
    public function exchange(SiloContext $integration, #[\SensitiveParameter] string $code, #[\SensitiveParameter] string $verifier, Id $agentClientId, string $redirectUri): array;

    /** @return array<string, mixed> contracts authentication/token-pair @throws \SiloKit\Contracts\Error\SiloKitException UNAUTHENTICATED */
    public function refresh(SiloContext $integration, #[\SensitiveParameter] string $refreshToken): array;

    /**
     * An agent token, checked live on every request (AG3): its delegation not revoked or expired, its client not
     * blocked. Core builds the request's context with SiloContext::forAgent() from the delegation returned, so Policy
     * needs no lookup of its own (policy.agent-client).
     *
     * @return array{claims: array<string, mixed>, delegation: PolicyDelegation} contracts authentication/access-claims, with `act` and `scp`
     * @throws \SiloKit\Contracts\Error\SiloKitException UNAUTHENTICATED
     */
    public function verifyAgentAccess(SiloContext $integration, #[\SensitiveParameter] string $accessToken): array;

    /** AG7: a person's delegations, newest first. @return list<array<string, mixed>> contracts authentication/delegation */
    public function delegations(SiloContext $caller, Id $personId): array;

    /** AG7: ends a delegation at once. @return array<string, mixed> contracts authentication/delegation */
    public function revoke(SiloContext $caller, Id $delegationId, DelegationRevokeReason $reason): array;

}
