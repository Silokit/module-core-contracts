<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Error\ErrorCode;
use SiloKit\Contracts\Money\Allocation;
use SiloKit\Contracts\Money\Money;

final class MoneyTest extends TestCase
{
    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidMoney(): iterable
    {
        yield 'float amount' => [['amount' => 10.5, 'currency' => 'ZAR']];
        yield 'integer amount' => [['amount' => 100, 'currency' => 'ZAR']];
        yield 'leading zero' => [['amount' => '0100', 'currency' => 'ZAR']];
        yield 'negative' => [['amount' => '-1', 'currency' => 'ZAR']];
        yield 'decimal string' => [['amount' => '10.50', 'currency' => 'ZAR']];
        yield '19 digits' => [['amount' => '1000000000000000000', 'currency' => 'ZAR']];
        yield 'unknown currency' => [['amount' => '1', 'currency' => 'XXX']];
        yield 'lowercase currency' => [['amount' => '1', 'currency' => 'zar']];
        yield 'extra field' => [['amount' => '1', 'currency' => 'ZAR', 'scale' => 2]];
        yield 'trailing newline' => [['amount' => "1\n", 'currency' => 'ZAR']];
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('invalidMoney')]
    public function testRejectsInvalidContractMoney(array $data): void
    {
        $this->expectException(ContractViolation::class);
        Money::fromContract($data);
    }

    public function testArithmeticKeepsCurrencyAndBounds(): void
    {
        $a = Money::of(10_000, 'ZAR');
        self::assertSame(['amount' => '15000', 'currency' => 'ZAR'], $a->plus(Money::of(5_000, 'ZAR'))->toContract());
        self::assertSame(5_000, $a->minus(Money::of(5_000, 'ZAR'))->minor);

        try {
            $a->plus(Money::of(1, 'USD'));
            self::fail('Mixed currencies must fail.');
        } catch (ContractViolation $e) {
            self::assertSame(ErrorCode::CurrencyMismatch, $e->errorCode);
        }

        try {
            $a->minus(Money::of(10_001, 'ZAR'));
            self::fail('Negative results must fail.');
        } catch (ContractViolation $e) {
            self::assertSame(ErrorCode::InsufficientFunds, $e->errorCode);
        }

        $this->expectException(ContractViolation::class);
        Money::of(Money::MAX_MINOR, 'ZAR')->plus(Money::of(1, 'ZAR'));
    }

    public function testMaximumAmountRoundTrips(): void
    {
        $max = ['amount' => '999999999999999999', 'currency' => 'ZAR'];
        self::assertSame($max, Money::fromContract($max)->toContract());
    }

    public function testAllocationNeverOverflowsAndAlwaysSumsToTotal(): void
    {
        $shares = Allocation::largestRemainder(Money::MAX_MINOR, ['a' => PHP_INT_MAX, 'b' => 1, 'c' => 7]);
        self::assertSame(Money::MAX_MINOR, array_sum($shares));

        foreach ([[0, ['a' => 1]], [7, ['x' => 3, 'y' => 3, 'z' => 1]], [1, ['b' => 1, 'a' => 1, 'c' => 0]]] as [$total, $weights]) {
            self::assertSame($total, array_sum(Allocation::largestRemainder($total, $weights)));
        }
    }

    public function testAllocationRejectsBadWeights(): void
    {
        $this->expectException(ContractViolation::class);
        Allocation::largestRemainder(10, ['a' => 0, 'b' => 0]);
    }
}
