<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Money;

/** Who bears a payment provider's processing fee in a Silo (contracts `fee/provider-fee-policy.bearer`, D41). */
enum ProviderFeeBearer: string
{
    /** Cleared from the platform's wallet in the Silo when the escrow settles. */
    case Platform = 'platform';
    /** Carried by each release leg pro rata (rule provider-fee.allocation). */
    case Payee = 'payee';
}
