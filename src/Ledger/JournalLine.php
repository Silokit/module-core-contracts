<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Ledger;

use SiloKit\Contracts\Money\Money;

final class JournalLine
{
    public function __construct(
        public readonly string $accountId,
        public readonly Direction $direction,
        public readonly Money $amount,
    ) {
    }
}
