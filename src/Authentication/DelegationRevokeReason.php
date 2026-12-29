<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Authentication;

/** Contracts `authentication/delegation-revoke-reason` (D73 AG7). Expiry is `expires_at`, not a revocation. */
enum DelegationRevokeReason: string
{
    case PersonRevoked = 'person_revoked';
    case ClientBlocked = 'client_blocked';
    case PersonErased = 'person_erased';
}
