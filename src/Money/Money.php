<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Money;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Error\ErrorCode;

/**
 * Non-negative money in integer minor units (contracts `money` + `amount`).
 * Serialized as {"amount": "<digits>", "currency": "ZAR"}. Never a float.
 */
final class Money
{
    /** 18 digits, the contract maximum. Fits in a 64-bit integer. */
    public const MAX_MINOR = 999_999_999_999_999_999;

    private function __construct(public readonly int $minor, public readonly Currency $currency)
    {
    }

    public static function of(int $minor, Currency|string $currency): self
    {
        if ($minor < 0 || $minor > self::MAX_MINOR) {
            throw ContractViolation::validation('Amount must be between 0 and 18 digits of minor units.');
        }

        return new self($minor, \is_string($currency) ? Currency::of($currency) : $currency);
    }

    public static function zero(Currency|string $currency): self
    {
        return self::of(0, $currency);
    }

    /** @param array{amount: mixed, currency: mixed} $data */
    public static function fromContract(array $data): self
    {
        $amount = $data['amount'] ?? null;
        $currency = $data['currency'] ?? null;
        if (!\is_string($amount) || preg_match('/^(0|[1-9][0-9]{0,17})$/D', $amount) !== 1 || !\is_string($currency)) {
            throw ContractViolation::validation('Money must be {"amount": "<minor units>", "currency": "<code>"}.');
        }
        if (\count($data) !== 2) {
            throw ContractViolation::validation('Money has unexpected fields.');
        }

        return self::of((int) $amount, $currency);
    }

    /** @return array{amount: string, currency: string} */
    public function toContract(): array
    {
        return ['amount' => (string) $this->minor, 'currency' => $this->currency->code];
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);
        if ($this->minor > self::MAX_MINOR - $other->minor) {
            throw ContractViolation::validation('Amount exceeds 18 digits.');
        }

        return new self($this->minor + $other->minor, $this->currency);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);
        if ($other->minor > $this->minor) {
            throw new ContractViolation(ErrorCode::InsufficientFunds, 'Result would be negative.');
        }

        return new self($this->minor - $other->minor, $this->currency);
    }

    public function isZero(): bool
    {
        return $this->minor === 0;
    }

    public function equals(self $other): bool
    {
        return $this->minor === $other->minor && $this->currency->equals($other->currency);
    }

    public function compare(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->minor <=> $other->minor;
    }

    private function assertSameCurrency(self $other): void
    {
        if (!$this->currency->equals($other->currency)) {
            throw new ContractViolation(ErrorCode::CurrencyMismatch, 'Currencies differ.');
        }
    }
}
