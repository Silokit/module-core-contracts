<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Database;

use SiloKit\Contracts\Audit\AuditWriter;
use SiloKit\Contracts\Event\Outbox;

/** What one SiloWork transaction offers. Everything here commits or rolls back together. */
interface WorkTransaction
{
    /** The transaction's connection, already scoped to the Silo by row-level security. */
    public function connection(): \PDO;

    /** Audit records written here commit with the work (unlike Core's standalone AuditWriter). */
    public function audit(): AuditWriter;

    public function outbox(): Outbox;
}
