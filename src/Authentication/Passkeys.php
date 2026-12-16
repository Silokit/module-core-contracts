<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Authentication;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Identifier\Id;

/**
 * A PERSON's passkeys, the second factor for staff (D65, amendment v12.1.28; rules authentication.passkey-*).
 *
 * The ceremonies follow WebAuthn Level 3 with user verification required and attestation `none`. Options and
 * responses are the browser's JSON forms (`PublicKeyCredentialCreationOptionsJSON`, `PublicKeyCredential.toJSON()`).
 * A passkey assertion gives a passkey grant: `startSession` with a `sign_in` code grant and a passkey grant for
 * the same PERSON and binding is `code_and_passkey`, `phishing_resistant` (PhoneAuthentication).
 *
 * Who may add one: the first needs an operator's enrollment grant and a phone sign-in at most 10 minutes old;
 * another, a passkey grant bound `{action: auth.passkey.register, session_id}`. A phone code alone never adds or
 * revokes a passkey. Every add, revoke and suspension tells the PERSON's phone. Credential ids, public keys,
 * counters, user handles and grants never appear in answers other than the one that issues them, nor in events,
 * audit or logs.
 */
interface Passkeys
{
    /**
     * An enrollment grant for a PERSON's first passkey: `ENROLL` on `auth_passkey`, sensitive, audited with the
     * reason. Shown once, here; any earlier unused grant for the PERSON stops working. Not idempotent by key: a
     * repeat issues a new grant, because a replay could not show a secret that is kept only as a hash.
     *
     * @return array<string, mixed> contracts authentication/passkey-enrollment
     */
    public function issueEnrollment(SiloContext $caller, Id $personId, string $reason): array;

    /**
     * Options for `navigator.credentials.create()`, for the PERSON of an active session. Whether they may add
     * the passkey is judged when it is finished.
     *
     * @return array<string, mixed> contracts authentication/passkey-registration-options
     */
    public function beginRegistration(SiloContext $caller, string $sessionId): array;

    /**
     * @param array<string, mixed> $request contracts authentication/passkey-registration-response
     * @return array<string, mixed> contracts authentication/passkey
     * @throws \SiloKit\Contracts\Error\SiloKitException UNAUTHENTICATED for any failed check, all alike
     */
    public function finishRegistration(SiloContext $caller, #[\SensitiveParameter] array $request): array;

    /**
     * Options for `navigator.credentials.get()`: the PERSON's active passkeys. For `sign_in`, the PERSON behind an
     * unconsumed `sign_in` code grant (not consumed here); for `step_up`, the PERSON of an active session.
     *
     * @param array<string, mixed> $request contracts authentication/passkey-assertion-request
     * @return array<string, mixed> contracts authentication/passkey-assertion-options
     */
    public function beginAssertion(SiloContext $caller, #[\SensitiveParameter] array $request): array;

    /**
     * A valid assertion gives a passkey grant for the ceremony's purpose and binding, single-use, 120 seconds. A
     * counter that went back suspends the passkey and refuses.
     *
     * @param array<string, mixed> $request contracts authentication/passkey-assertion-response
     * @return array<string, mixed> contracts authentication/passkey-grant
     */
    public function finishAssertion(SiloContext $caller, #[\SensitiveParameter] array $request): array;

    /** @return list<array<string, mixed>> contracts authentication/passkey, newest first */
    public function passkeys(SiloContext $caller, Id $personId): array;

    /**
     * The holder revokes their own passkey with a passkey grant bound `{action: auth.passkey.revoke, session_id,
     * resource_ref: <passkey_id>}`. Ends the sessions it started.
     *
     * @return array<string, mixed> contracts authentication/passkey
     */
    public function revokeOwn(SiloContext $caller, string $sessionId, string $passkeyId, #[\SensitiveParameter] string $passkeyGrant): array;

    /**
     * An operator revokes any passkey: `REVOKE` on `auth_passkey`, sensitive, with a reason. Ends its sessions.
     *
     * @return array<string, mixed> contracts authentication/passkey
     */
    public function revokePasskey(SiloContext $caller, string $passkeyId, string $reason): array;
}
