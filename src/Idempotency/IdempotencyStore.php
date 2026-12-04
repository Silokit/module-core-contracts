<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Idempotency;

use SiloKit\Contracts\Error\SiloKitException;

/**
 * Durable idempotency records keyed by (scope, principal, operation, key), retained ≥ 90 days after
 * completion. claim() must be atomic: two concurrent claims for one key cannot both execute.
 */
interface IdempotencyStore
{
    /**
     * Claim the key for a new execution or return the stored result.
     *
     * @return array{outcome: IdempotencyOutcome, result: mixed}
     * @throws SiloKitException IDEMPOTENCY_CONFLICT, IDEMPOTENCY_IN_PROGRESS
     */
    public function claim(Scope $scope, string $principalId, string $operation, string $key, string $requestHash): array;

    /**
     * Rule idempotency.atomic-completion: call it inside the same database transaction as the operation's
     * business effect, so neither is ever visible without the other.
     */
    public function complete(Scope $scope, string $principalId, string $operation, string $key, mixed $result): void;

    /** Only when the operation provably had no effect. */
    public function failFinal(Scope $scope, string $principalId, string $operation, string $key, mixed $result): void;

    public function markNeedsReconciliation(Scope $scope, string $principalId, string $operation, string $key): void;
}
