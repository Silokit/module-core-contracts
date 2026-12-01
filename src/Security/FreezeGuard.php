<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Security;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Error\ErrorCode;
use SiloKit\Contracts\Error\SiloKitException;

final class FreezeGuard
{
    /** @throws SiloKitException FROZEN when a freeze applies */
    public static function assertNotFrozen(FreezeCheck $check, SiloContext $context, FreezeScope $scope, string $targetRef): void
    {
        $freeze = $check->blockingFreeze($context, $scope, $targetRef);
        if ($freeze !== null) {
            throw new SiloKitException(ErrorCode::Frozen, "An active freeze applies ({$freeze}).");
        }
    }
}
