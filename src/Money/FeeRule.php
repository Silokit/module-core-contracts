<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Money;

use SiloKit\Contracts\Error\ContractViolation;

/**
 * contracts `fee/rule` and rule fee.cumulative (F2, approved 3 Dec 2026). The fee for a release leg is
 * the fee on the cumulative released gross minus the fees already charged, so split releases never
 * drift and the fixed part, minimum and maximum apply once, to the cumulative figure. Half-up rounding.
 * Refunds carry no fee. A leg whose fee is not below its gross is refused. Amounts are minor units.
 */
final class FeeRule
{
    public function __construct(
        public readonly int $basisPoints = 0,
        public readonly int $fixed = 0,
        public readonly ?int $minimum = null,
        public readonly ?int $maximum = null,
        public readonly ?Currency $currency = null,
    ) {
        if ($basisPoints < 0 || $basisPoints > 10_000 || $fixed < 0 || ($minimum ?? 0) < 0 || ($maximum ?? 0) < 0
            || ($minimum !== null && $maximum !== null && $minimum > $maximum)) {
            throw ContractViolation::validation('A fee rule has 0–10000 basis points and non-negative fixed, minimum ≤ maximum.');
        }
    }

    /** @param array<string, mixed> $c contracts fee/rule */
    public static function fromContract(array $c): self
    {
        if (($c['rounding'] ?? null) !== 'half_up') {
            throw ContractViolation::validation('Fees round half up.');
        }
        $type = $c['type'] ?? null;
        $money = array_values(array_filter([$c['fixed'] ?? null, $c['minimum'] ?? null, $c['maximum'] ?? null]));
        $parsed = array_map(static fn (array $m): Money => Money::fromContract($m), $money);
        $currency = $parsed[0]->currency ?? null;
        foreach ($parsed as $m) {
            if ($m->currency->code !== $currency?->code) {
                throw ContractViolation::validation('A fee rule uses one currency.');
            }
        }
        $minor = static fn (?array $m): ?int => $m === null ? null : Money::fromContract($m)->minor;

        return match ($type) {
            'basis_points' => new self((int) $c['basis_points'], 0, $minor($c['minimum'] ?? null), $minor($c['maximum'] ?? null), $currency),
            'fixed' => new self(0, (int) $minor($c['fixed']), $minor($c['minimum'] ?? null), $minor($c['maximum'] ?? null), $currency),
            'basis_points_plus_fixed' => new self((int) $c['basis_points'], (int) $minor($c['fixed']), $minor($c['minimum'] ?? null), $minor($c['maximum'] ?? null), $currency),
            default => throw ContractViolation::validation('Unknown fee rule type.'),
        };
    }

    /** The fee on a cumulative released gross. */
    public function cumulative(int $gross): int
    {
        if ($gross < 0) {
            throw ContractViolation::validation('Gross is never negative.');
        }
        if ($gross === 0) {
            return 0;
        }
        // gross × bp / 10000, half up, split so the product can't overflow for any 18-digit amount.
        $fee = intdiv($gross, 10_000) * $this->basisPoints + intdiv(($gross % 10_000) * $this->basisPoints + 5_000, 10_000) + $this->fixed;
        if ($this->minimum !== null) {
            $fee = max($fee, $this->minimum);
        }

        return $this->maximum === null ? $fee : min($fee, $this->maximum);
    }

    /**
     * The fee for the next release leg.
     *
     * @param int $releasedBefore gross of release legs that already succeeded
     * @param int $chargedBefore fees those legs carried
     */
    public function legFee(int $releasedBefore, int $chargedBefore, int $gross): int
    {
        if ($gross <= 0 || $releasedBefore < 0 || $chargedBefore < 0) {
            throw ContractViolation::validation('A release leg has a positive gross.');
        }
        $fee = $this->cumulative($releasedBefore + $gross) - $chargedBefore;
        if ($fee < 0) {
            throw ContractViolation::validation('Fees already charged exceed the cumulative fee.');
        }
        if ($fee >= $gross) {
            throw ContractViolation::validation("A leg's fee must be below its gross.");
        }

        return $fee;
    }
}
