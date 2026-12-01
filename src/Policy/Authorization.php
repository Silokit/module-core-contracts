<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Policy;

use SiloKit\Contracts\Error\SiloKitException;

/**
 * Policy enforcement with Audit, as modules see it (Core's Authorizer implements it): denials are
 * audited and throw POLICY_DENIED; allowed sensitive actions are audited or refused with
 * AUDIT_UNAVAILABLE. Modules call this, never the policy engine directly.
 */
interface Authorization
{
    /** @throws SiloKitException POLICY_DENIED or AUDIT_UNAVAILABLE */
    public function authorize(PolicyRequest $request, bool $sensitive = false): PolicyDecision;
}
