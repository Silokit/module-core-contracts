<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Idempotency;

use SiloKit\Contracts\Error\ErrorCode;
use SiloKit\Contracts\Error\SiloKitException;

/**
 * Decision for an incoming mutation given any existing record for its key and scope
 * (contracts `conformance/vectors/idempotency.json`). Storage and atomic claiming are module-core's job.
 */
final class IdempotencyRule
{
    /** @throws SiloKitException IDEMPOTENCY_CONFLICT or IDEMPOTENCY_IN_PROGRESS */
    public static function decide(?IdempotencyStatus $existingStatus, ?string $existingHash, string $incomingHash): IdempotencyOutcome
    {
        if ($existingStatus === null) {
            return IdempotencyOutcome::Execute;
        }
        if (!hash_equals((string) $existingHash, $incomingHash)) {
            throw new SiloKitException(ErrorCode::IdempotencyConflict, 'Key reused with a different request.');
        }

        return match ($existingStatus) {
            IdempotencyStatus::Completed, IdempotencyStatus::FailedFinal => IdempotencyOutcome::ReturnStoredResult,
            // An interrupted request is never re-executed: its outcome must be reconciled first.
            IdempotencyStatus::InProgress, IdempotencyStatus::NeedsReconciliation => throw new SiloKitException(
                ErrorCode::IdempotencyInProgress,
                'Original request is still in progress or awaiting reconciliation.',
            ),
        };
    }

    /**
     * One attempt of an atomic idempotent unit of work (D55; reference `atomic_attempt`): what it returns, whether
     * the work runs, and the record it leaves. A committed record replays or conflicts without running the work;
     * none runs it, storing `completed` when it succeeds and nothing when it fails.
     *
     * @return array{outcome: IdempotencyOutcome, work_runs: bool, record_after: ?IdempotencyStatus}
     * @throws SiloKitException IDEMPOTENCY_CONFLICT or IDEMPOTENCY_IN_PROGRESS, as decide()
     */
    public static function atomicAttempt(?IdempotencyStatus $existingStatus, ?string $existingHash, string $incomingHash, bool $workSucceeds): array
    {
        if ($existingStatus !== null) {
            return ['outcome' => self::decide($existingStatus, $existingHash, $incomingHash), 'work_runs' => false, 'record_after' => $existingStatus];
        }

        return ['outcome' => IdempotencyOutcome::Execute, 'work_runs' => true, 'record_after' => $workSucceeds ? IdempotencyStatus::Completed : null];
    }
}
