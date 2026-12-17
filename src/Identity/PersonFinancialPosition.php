<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Identity;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Identifier\Id;

/**
 * The money guards of a PERSON's erasure, for that PERSON's PERSONAs in one Silo (D68 E4, rule identity.erasure).
 * Implemented by the financial module's Extension (module-ecommerce); answers come from authoritative records only.
 * The context is Core's erasure context for that Silo.
 */
interface PersonFinancialPosition
{
    /**
     * A non-zero wallet balance, an escrow a PERSONA is party to that is not final, a split share to their payee
     * account not settled, reversed or cancelled, a supplier payout or withdrawal in flight, or an open receivable
     * they owe.
     *
     * @param list<Id> $personaIds
     */
    public function hasUnsettledFundsFor(SiloContext $silo, array $personaIds): bool;

    /** @param list<Id> $personaIds a dispute a PERSONA is party to, not resolved or withdrawn */
    public function hasOpenDisputesFor(SiloContext $silo, array $personaIds): bool;
}
