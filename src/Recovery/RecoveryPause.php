<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Recovery;

use SiloKit\Contracts\Identifier\SiloId;

/**
 * The `not_in_recovery_pause` guard (spec 12.2.2; payout and refund machines): after a restore, an
 * operation stays off until the recovery checks it needs have passed. Core answers from its recovery
 * reports. Implementations fail closed: if they can't tell, the operation is paused.
 */
interface RecoveryPause
{
    /** @param string $operation contracts recovery-report operation, e.g. "payout", "withdrawal", "escrow_release" */
    public function paused(SiloId $siloId, string $operation): bool;
}
