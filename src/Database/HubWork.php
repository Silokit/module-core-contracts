<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Database;

use SiloKit\Contracts\Context\SiloContext;

/**
 * One Hub transaction for a module whose records live in the Hub (D52 A4: module-auth is the first).
 * Inside it, connection() is the Hub's application connection, audit() appends to the Hub audit stream
 * and outbox() takes events of Hub scope, all committed with the module's own writes or not at all.
 * The context is the caller's, already resolved; it is recorded, never used to choose a database.
 */
interface HubWork
{
    /**
     * @template T
     * @param callable(WorkTransaction): T $work
     * @return T
     */
    public function run(SiloContext $context, callable $work): mixed;
}
