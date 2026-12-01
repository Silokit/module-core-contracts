<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Policy;

/**
 * Deny by default: no matching ALLOW, any matching DENY, or a missing policy all mean DENY.
 * Implementations audit every sensitive decision and every denial.
 */
interface PolicyDecisionPoint
{
    public function decide(PolicyRequest $request): PolicyDecision;
}
