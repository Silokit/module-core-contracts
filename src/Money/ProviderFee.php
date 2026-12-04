<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Money;

use SiloKit\Contracts\Error\ContractViolation;

/**
 * Rule provider-fee.allocation (D41, contracts v12.1.12): when the payee bears the provider fee, each
 * succeeded release leg carries the fee on the cumulative released share of what was funded, pro rata
 * and half up, minus what earlier legs carried. Split releases never drift and a full release carries
 * exactly the whole fee. Platform fee plus provider fee stays below the leg's gross. Refund legs carry
 * none. The fee itself is what the provider reported (rule provider-fee.reported), never estimated here.
 * Amounts are minor units; bcmath keeps fee × released exact for 18-digit amounts.
 */
final class ProviderFee
{
    /** The provider fee borne by the first $released of $funded: fee × released / funded, half up. */
    public static function cumulative(int $providerFee, int $funded, int $released): int
    {
        if ($funded <= 0 || $providerFee < 0 || $providerFee >= $funded || $released < 0 || $released > $funded) {
            throw ContractViolation::validation('A provider fee is below what was funded, and releases never exceed it.');
        }
        $twice = bcmul('2', bcmul((string) $providerFee, (string) $released, 0), 0);

        return (int) bcdiv(bcadd($twice, (string) $funded, 0), bcmul('2', (string) $funded, 0), 0);
    }

    /**
     * The provider fee for the next release leg.
     *
     * @param int $releasedBefore gross of release legs that already succeeded
     * @param int $allocatedBefore provider fee those legs carried
     * @param int $platformFee the leg's platform fee (Money\FeeRule::legFee)
     */
    public static function legShare(int $providerFee, int $funded, int $releasedBefore, int $allocatedBefore, int $gross, int $platformFee): int
    {
        if ($gross <= 0 || $releasedBefore < 0 || $allocatedBefore < 0 || $platformFee < 0) {
            throw ContractViolation::validation('A release leg has a positive gross.');
        }
        $share = self::cumulative($providerFee, $funded, $releasedBefore + $gross) - $allocatedBefore;
        if ($share < 0) {
            throw ContractViolation::validation('Provider fees already allocated exceed the cumulative share.');
        }
        if ($platformFee + $share >= $gross) {
            throw ContractViolation::validation("A leg's platform and provider fees must be below its gross.");
        }

        return $share;
    }

    /**
     * Shares for a sequence of release legs (conformance `provider_fees` vectors).
     *
     * @param list<int> $releaseGrosses
     * @param list<int> $platformFees
     * @return list<int>
     */
    public static function legShares(int $providerFee, int $funded, array $releaseGrosses, array $platformFees): array
    {
        if (\count($releaseGrosses) !== \count($platformFees)) {
            throw ContractViolation::validation('One platform fee per release leg.');
        }
        [$released, $allocated, $out] = [0, 0, []];
        foreach ($releaseGrosses as $i => $gross) {
            $out[] = $share = self::legShare($providerFee, $funded, $released, $allocated, $gross, $platformFees[$i]);
            [$released, $allocated] = [$released + $gross, $allocated + $share];
        }

        return $out;
    }
}
