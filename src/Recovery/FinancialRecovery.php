<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Recovery;

use SiloKit\Contracts\Identifier\SiloId;

/**
 * The financial module's part of recovery (spec 12.2.2): after a restore, payouts and releases stay
 * off until these pass. Core's SiloRestore asks; the financial module answers. Without one, the
 * financial checks stay pending and money stays off. An answer that can't be computed is `false`.
 */
interface FinancialRecovery
{
    /** @return array{ledger_reconciliation: bool, provider_reconciliation: bool, financial_integrity: bool} */
    public function reconcile(SiloId $siloId): array;
}
