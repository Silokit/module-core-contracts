<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Money;

use SiloKit\Contracts\Error\ContractViolation;

/**
 * Contract rule `allocation.remainder`: split an integer total by weights using largest remainder;
 * ties go to the bytewise-lowest key. Uses bcmath so total × weight never overflows.
 */
final class Allocation
{
    /**
     * @param array<string, int> $weights
     * @return array<string, int> shares in the same key order as $weights
     */
    public static function largestRemainder(int $total, array $weights): array
    {
        $sum = '0';
        foreach ($weights as $weight) {
            if (!\is_int($weight) || $weight < 0) {
                throw ContractViolation::validation('Weights must be non-negative integers.');
            }
            $sum = bcadd($sum, (string) $weight, 0);
        }
        if ($total < 0 || bccomp($sum, '0', 0) <= 0) {
            throw ContractViolation::validation('Total must be non-negative and weights must sum above zero.');
        }

        $shares = [];
        $remainders = [];
        $allocated = 0;
        foreach ($weights as $key => $weight) {
            $key = (string) $key;
            $product = bcmul((string) $total, (string) $weight, 0);
            $shares[$key] = (int) bcdiv($product, $sum, 0);
            $remainders[$key] = bcmod($product, $sum, 0);
            $allocated += $shares[$key];
        }

        $keys = array_keys($remainders);
        usort($keys, static function (string $a, string $b) use ($remainders): int {
            $byRemainder = bccomp($remainders[$b], $remainders[$a], 0);

            return $byRemainder !== 0 ? $byRemainder : strcmp($a, $b);
        });

        foreach (\array_slice($keys, 0, $total - $allocated) as $key) {
            ++$shares[$key];
        }

        return $shares;
    }
}
