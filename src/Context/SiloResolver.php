<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Context;

use SiloKit\Contracts\Error\SiloKitException;

/**
 * Spec 3.3 steps 2–5: resolve the principal, verify Hub membership and Silo status, assign the
 * Silo's connection and return an immutable context. Fails closed.
 */
interface SiloResolver
{
    /**
     * @throws SiloKitException SILO_ACCESS_DENIED (never reveals whether the Silo exists),
     *         SILO_SUSPENDED, PERSONA_INVALID, MEMBERSHIP_UNVERIFIABLE, SILO_CONTEXT_UNVERIFIED
     */
    public function resolve(AuthenticatedRequest $request, bool $requireLiveMembership = false): SiloContext;
}
