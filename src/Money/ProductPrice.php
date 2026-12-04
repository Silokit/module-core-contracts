<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Money;

use SiloKit\Contracts\Error\ContractViolation;

/**
 * A product's pricing (contracts `order/product`: `price`, `pricing_mode`, `maximum`, `step`; D41) and rule
 * service.amount: the expected amount comes from the product, never from the caller. A fixed product
 * costs its price and takes no chosen amount. A payer-chosen product takes a chosen amount of at least
 * the price (its minimum), at most `maximum` when set, and the minimum plus a whole number of `step`s
 * when set. Rule product.payer-chosen: only service escrows use payer-chosen products.
 */
final class ProductPrice
{
    private function __construct(
        public readonly Money $price,
        public readonly bool $payerChosen,
        public readonly ?Money $maximum,
        public readonly ?int $step,
    ) {
    }

    public static function fixed(Money $price): self
    {
        self::positive($price);

        return new self($price, false, null, null);
    }

    public static function payerChosen(Money $minimum, ?Money $maximum = null, ?int $step = null): self
    {
        self::positive($minimum);
        if ($maximum !== null && ($maximum->currency->code !== $minimum->currency->code || $maximum->compare($minimum) < 0)) {
            throw ContractViolation::validation('A payer-chosen maximum is in the price currency and not below the minimum.');
        }
        if ($step !== null && $step <= 0) {
            throw ContractViolation::validation('A step is a positive amount.');
        }

        return new self($minimum, true, $maximum, $step);
    }

    /** @param array<string, mixed> $product contracts order/product */
    public static function fromContract(array $product): self
    {
        $price = Money::fromContract($product['price'] ?? []);

        return match ($product['pricing_mode'] ?? null) {
            'fixed' => ($product['maximum'] ?? null) === null && ($product['step'] ?? null) === null
                ? self::fixed($price)
                : throw ContractViolation::validation('Only a payer-chosen product has a maximum and step.'),
            'payer_chosen' => self::payerChosen(
                $price,
                ($product['maximum'] ?? null) === null ? null : Money::fromContract($product['maximum']),
                ($product['step'] ?? null) === null ? null : self::amount($product['step']),
            ),
            default => throw ContractViolation::validation('Unknown pricing mode.'),
        };
    }

    /**
     * The amount a service escrow for this product expects (rule service.amount).
     *
     * @throws ContractViolation VALIDATION_FAILED, CURRENCY_MISMATCH
     */
    public function expected(?Money $chosen): Money
    {
        if (!$this->payerChosen) {
            if ($chosen !== null) {
                throw ContractViolation::validation('A fixed-price product takes no chosen amount.');
            }

            return $this->price;
        }
        if ($chosen === null) {
            throw ContractViolation::validation('A payer-chosen product needs a chosen amount.');
        }
        if ($chosen->compare($this->price) < 0) { // compare() refuses another currency
            throw ContractViolation::validation('The chosen amount is below the minimum.');
        }
        if ($this->maximum !== null && $chosen->compare($this->maximum) > 0) {
            throw ContractViolation::validation('The chosen amount is above the maximum.');
        }
        if ($this->step !== null && ($chosen->minor - $this->price->minor) % $this->step !== 0) {
            throw ContractViolation::validation('The chosen amount is the minimum plus a whole number of steps.');
        }

        return $chosen;
    }

    private static function positive(Money $m): void
    {
        if ($m->isZero()) {
            throw ContractViolation::validation('A price is positive.');
        }
    }

    private static function amount(mixed $digits): int
    {
        if (!\is_string($digits) || preg_match('/^[1-9][0-9]{0,17}$/D', $digits) !== 1) {
            throw ContractViolation::validation('A step is a positive amount string.');
        }

        return (int) $digits;
    }
}
