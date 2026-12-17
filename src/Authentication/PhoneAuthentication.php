<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Authentication;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Idempotency\IdempotencyKey;

/**
 * Phone sign-in, purpose-bound one-time codes, sessions, devices and recovery (D52; contracts domain
 * `authentication`; rules authentication.*; operations under /auth). module-auth implements it in the Hub;
 * applications reach it through Core (`$kit->extension('auth')->phone`).
 *
 * The caller is a resolved Silo context: the application's integration service principal for sign-in and
 * sessions, a PERSONA for attesting or deciding a recovery. Policy decides every call, on resources
 * `auth_challenge` (ISSUE_CHALLENGE, VERIFY_CHALLENGE, READ), `auth_grant` (CONSUME_GRANT), `auth_session`
 * (START_SESSION, REFRESH_SESSION, REVOKE_SESSION, ANSWER_NEW_DEVICE, READ), `auth_recovery_email`
 * (SET_RECOVERY_EMAIL), `auth_phone` (MATCH_PHONE with attributes `purpose` and `candidate_count`, D66) and `auth_recovery` (START_RECOVERY with attribute `path`, PROVE_RECOVERY_EMAIL,
 * RECORD_RECOVERY_PROOF, APPROVE, COMPLETE_RECOVERY, READ). Who may attest and who may approve a recovery
 * are therefore Policy roles the application names.
 *
 * Codes, grants and tokens are #[\SensitiveParameter] and never logged, audited, published or thrown
 * (rule authentication.code-secrecy). Verifying, consuming and refreshing take no idempotency key on
 * purpose: a retry of a used credential is refused, never replayed. Arrays are contracts documents.
 */
interface PhoneAuthentication
{
    /**
     * Issues a challenge and queues its code through module-communications in the caller's Silo.
     *
     * @param array<string, mixed> $request contracts authentication/challenge-request
     * @return array<string, mixed> contracts authentication/challenge
     * @throws \SiloKit\Contracts\Error\SiloKitException VALIDATION_FAILED, RATE_LIMITED (blocked, locked or over a limit)
     */
    public function issueChallenge(SiloContext $caller, #[\SensitiveParameter] array $request, IdempotencyKey $key): array;

    /** @return array<string, mixed> contracts authentication/challenge */
    public function challenge(SiloContext $caller, string $challengeId): array;

    /**
     * @return array<string, mixed> contracts authentication/grant
     * @throws \SiloKit\Contracts\Error\SiloKitException UNAUTHENTICATED (wrong, expired, used), RATE_LIMITED
     */
    public function verify(SiloContext $caller, string $challengeId, #[\SensitiveParameter] string $code): array;

    /**
     * Consumes a grant for the action about to be performed, atomically and once (D52 A5).
     *
     * @param array<string, mixed> $binding contracts authentication/binding
     * @return array<string, mixed> contracts authentication/consumed-grant
     * @throws \SiloKit\Contracts\Error\SiloKitException UNAUTHENTICATED for every mismatch alike
     */
    public function consume(SiloContext $caller, #[\SensitiveParameter] string $grant, string $purpose, array $binding): array;

    /**
     * Signs in with a `sign_in` grant. The first sign-in with a phone creates the PERSON (auth_ref
     * `silokit.phone`) and binds the phone. With a `passkey_grant` for the same PERSON and binding (D65, Passkeys)
     * the session is `code_and_passkey`, `phishing_resistant`. An audience and channel that require more than the
     * session would have is `ASSURANCE_REQUIRED`, before any grant is consumed.
     *
     * @param array<string, mixed> $request contracts authentication/session-request
     * @return array<string, mixed> contracts authentication/sign-in
     */
    public function startSession(SiloContext $caller, #[\SensitiveParameter] array $request): array;

    /**
     * @param array<string, mixed> $request contracts authentication/assertion-session-request
     * @return array<string, mixed> contracts authentication/sign-in
     */
    public function startSessionByAssertion(SiloContext $caller, #[\SensitiveParameter] array $request): array;

    /** @return array<string, mixed> contracts authentication/token-pair */
    public function refresh(SiloContext $caller, #[\SensitiveParameter] string $refreshToken): array;

    /** @return array<string, mixed> contracts authentication/session */
    public function revoke(SiloContext $caller, string $sessionId, string $reason): array;

    /** "Was it you?" (rule authentication.new-device). @return array<string, mixed> contracts authentication/session */
    public function answer(SiloContext $caller, string $sessionId, bool $wasMe, string $answeredFromSessionId): array;

    /** @return list<array<string, mixed>> contracts authentication/session */
    public function sessions(SiloContext $caller, Id $personId): array;

    /** @return list<array<string, mixed>> contracts authentication/device */
    public function devices(SiloContext $caller, Id $personId): array;

    /**
     * Sets the recovery email from a `recovery` grant for it. Replacing an existing one also needs
     * $stepUpGrant, a `step_up` grant with the same binding, and tells the old email (D54).
     *
     * @return array<string, mixed> contracts authentication/recovery-email
     */
    public function setRecoveryEmail(SiloContext $caller, #[\SensitiveParameter] string $grant, string $sessionId,
        #[\SensitiveParameter] ?string $stepUpGrant = null): array;

    /**
     * The PERSON's recovery email, masked (operation getRecoveryEmail; Policy READ on auth_recovery_email).
     *
     * @return array<string, mixed> contracts authentication/recovery-email
     * @throws \SiloKit\Contracts\Error\SiloKitException RESOURCE_NOT_FOUND when none is set
     */
    public function recoveryEmail(SiloContext $caller, Id $personId): array;

    /**
     * Removes the recovery email with a `step_up` grant bound {action: auth.recovery_email.remove, session_id};
     * tells the email, then deletes it (operation removeRecoveryEmail, D54).
     *
     * @return array{removed_at: string} contracts authentication/recovery-email-removed
     */
    public function removeRecoveryEmail(SiloContext $caller, #[\SensitiveParameter] string $grant, string $sessionId): array;

    /**
     * @param array<string, mixed> $request contracts authentication/recovery-request
     * @return array<string, mixed> contracts authentication/recovery
     */
    public function startRecovery(SiloContext $caller, #[\SensitiveParameter] array $request, IdempotencyKey $key): array;

    /** @return array<string, mixed> contracts authentication/recovery */
    public function recovery(SiloContext $caller, string $recoveryId): array;

    /** @return array<string, mixed> contracts authentication/recovery */
    public function proveRecoveryEmail(SiloContext $caller, string $recoveryId, #[\SensitiveParameter] string $grant): array;

    /** @return array<string, mixed> contracts authentication/recovery */
    public function recordRecoveryProof(SiloContext $caller, string $recoveryId, bool $accepted, string $proofKind): array;

    /** @return array<string, mixed> contracts authentication/recovery */
    public function decideRecovery(SiloContext $caller, string $recoveryId, string $decision, string $reason): array;

    /** @return array<string, mixed> contracts authentication/recovery */
    public function completeRecovery(SiloContext $caller, string $recoveryId, #[\SensitiveParameter] string $grant): array;

    /**
     * Which of the caller's candidates holds this phone (D66, rule authentication.phone-match): only an active binding,
     * only a candidate holding a PERSONA in the caller's Silo. A phone held by anyone else, pending, retired or unknown
     * answers null alike. The phone is never returned, stored, logged or audited (its fingerprint is). Policy
     * MATCH_PHONE on `auth_phone`; limits per asker, phone and Silo (`auth.limits.phone_match_*`).
     *
     * @param array<string, mixed> $request contracts authentication/phone-match-request
     * @return array{matched_person_id: ?string} contracts authentication/phone-match
     * @throws \SiloKit\Contracts\Error\SiloKitException VALIDATION_FAILED, POLICY_DENIED, RATE_LIMITED
     */
    public function matchPhone(SiloContext $caller, #[\SensitiveParameter] array $request): array;

    /**
     * Verifies an access token for an audience (rule authentication.session-rotation): signature, issuer,
     * audience, expiry and an active session. No caller: the integration authenticates requests with it.
     *
     * @return array<string, mixed> contracts authentication/access-claims
     * @throws \SiloKit\Contracts\Error\SiloKitException UNAUTHENTICATED
     */
    public function verifyAccess(#[\SensitiveParameter] string $accessToken, string $audience): array;
}
