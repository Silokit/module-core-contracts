<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Database;

use SiloKit\Contracts\Context\SiloContext;

/**
 * Deletes the expired rows of an application's expiring append-only table (D70, amendment v12.1.35; rule
 * application.append-only). A migration marks the table with `silokit_append_only_expires(table, at_column, keep)`.
 * Only this port can then delete its rows older than `keep`; UPDATE and TRUNCATE stay refused.
 *
 * In Core's Silo unit of work for $operator:
 * - Policy `EXPIRE` on resource type `<table>`;
 * - refused with INVALID_TRANSITION (guard `no_legal_holds`) while the Silo has an active legal hold;
 * - at most $limit of the oldest expired rows deleted;
 * - one audit record with the table, the cut-off and the count, never the rows.
 *
 * Call it outside any unit of work. It is safe to repeat.
 */
interface AppendOnlyExpiry
{
    /**
     * @return int the rows deleted
     * @throws \SiloKit\Contracts\Error\SiloKitException POLICY_DENIED, RESOURCE_NOT_FOUND (table not marked), INVALID_TRANSITION (legal hold)
     */
    public function expire(SiloContext $operator, string $table, int $limit = 10000): int;
}
