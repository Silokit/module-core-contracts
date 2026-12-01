<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Database;

use SiloKit\Contracts\Context\SiloContext;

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
}
