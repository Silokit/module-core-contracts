<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Database;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Error\SiloKitException;
use SiloKit\Contracts\Idempotency\IdempotencyKey;

/**
 * Atomic work in one Silo database transaction (spec 6.3, 3.3.4): a module's own rows, the required
 * Audit records and the Outbox events commit together or not at all. Core implements it; modules get
 * their database access only through it ("via_core_repositories").
 *
 * The work may be run more than once: Core retries the whole transaction on serialization failures
 * and deadlocks (spec 6.9). It must therefore not call providers or other external systems (commit an
 * intent first, call outside, reconcile after).
 */
interface SiloWork
{
    /**
     * @template T
     * @param callable(WorkTransaction): T $work
     * @return T
     */
    public function run(SiloContext $context, callable $work): mixed;

    /**
     * run(), with the Silo's idempotency record in the same transaction (D55; rule idempotency.atomic-completion;
     * framework-integration §8 point 8). The record, keyed by the context's Silo and principal, $operation and
     * the key's hash, is claimed first; the work runs only for a new key, and its result is stored and committed
     * with its effect. A completed key returns its stored result without running the work; a concurrent
     * duplicate waits for the first to commit, then replays it. A failed or refused attempt rolls back with its
     * claim, so the same key runs again. The first call and every replay return the result decoded the same way
     * from its stored JSON (empty JSON objects as \stdClass, other objects as arrays).
     *
     * Only for work whose every effect is in the Silo's database: no provider calls. The result holds
     * identifiers and statuses, never a grant, token or code.
     *
     * @param string $operation applications: `app:<id>:<name>`
     * @param array<mixed>|\stdClass $request the request the key stands for (its fingerprint detects a changed request)
     * @param callable(WorkTransaction): array<mixed> $work
     * @return array<mixed>
     * @throws SiloKitException IDEMPOTENCY_CONFLICT when the key was used for a different request
     */
    public function runIdempotent(SiloContext $context, string $operation, IdempotencyKey $key, array|\stdClass $request, callable $work): array;
}
