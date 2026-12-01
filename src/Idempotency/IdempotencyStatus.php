<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Idempotency;

/** States of contracts `state-machines/idempotency-record.v1.yaml`. */
enum IdempotencyStatus: string
{
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case FailedFinal = 'failed_final';
    case NeedsReconciliation = 'needs_reconciliation';
}
