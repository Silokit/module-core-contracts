<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Security;

use SiloKit\Contracts\Context\SiloContext;

/**
 * Answers the `no_active_freeze` guard (escrow release, payout, refund). An active or review-overdue
 * freeze on the platform, on the context's Silo, or on the target itself blocks. Fails closed:
 * implementations throw rather than answer "not frozen" when they can't check.
 */
interface FreezeCheck
{
    /** @return string|null the id of a freeze that blocks this target, or null */
    public function blockingFreeze(SiloContext $context, FreezeScope $scope, string $targetRef): ?string;
}
