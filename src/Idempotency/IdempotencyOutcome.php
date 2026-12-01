<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Idempotency;

enum IdempotencyOutcome: string
{
    /** No record for this key: run the operation (after atomically claiming the key). */
    case Execute = 'execute';
    /** Same request already finished: return the stored result without re-running. */
    case ReturnStoredResult = 'return_stored_result';
}
