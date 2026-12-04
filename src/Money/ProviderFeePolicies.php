<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Money;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Idempotency\IdempotencyKey;

/**
 * A Silo's provider fee policy (contracts `fee/provider-fee-policy`; rule provider-fee.bearer; operation
 * setProviderFeePolicy, action class administrative). Versioned and never edited: set() adds the next
 * version, and each escrow stays pinned to the version in force at its creation. The financial engine
 * implements it. Arrays are contracts fee/provider-fee-policy documents.
 */
interface ProviderFeePolicies
{
    public function set(SiloContext $context, ProviderFeeBearer $bearer, string $reason, IdempotencyKey $key): array;

    /** The version in force at $at, or null when the Silo has never set one. */
    public function inForce(SiloContext $context, \DateTimeImmutable $at): ?array;
}
