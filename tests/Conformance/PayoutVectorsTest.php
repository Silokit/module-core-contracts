<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Conformance;

use SiloKit\Contracts\Error\SiloKitException;
use SiloKit\Contracts\Payment\PayoutRule;

/** D58: PayoutRule against contracts' vectors payout.json, case by case. */
final class PayoutVectorsTest extends ContractsTestCase
{
    /** @return array<string, mixed> */
    private static function vectors(): array
    {
        return self::json('conformance/vectors/payout.json');
    }

    /** @param callable(): mixed $run @return array{mixed, string|null} */
    private static function attempt(callable $run): array
    {
        try {
            return [$run(), null];
        } catch (SiloKitException $e) {
            return [null, $e->errorCode->value];
        }
    }

    public function testBasisOnce(): void
    {
        self::assertNotEmpty(self::vectors()['basis']);
        foreach (self::vectors()['basis'] as $c) {
            [$out, $error] = self::attempt(static fn (): bool => PayoutRule::basisAllowed($c['existing'], $c['basis'], $c['payee_account_id']));
            isset($c['error']) ? self::assertSame($c['error'], $error, $c['name']) : self::assertSame($c['allowed'], $out, $c['name']);
        }
    }

    public function testNetting(): void
    {
        foreach (self::vectors()['netting'] as $c) {
            self::assertSame($c['out'], PayoutRule::net($c['amount'], $c['receivables'], $c['persona_id']), $c['name']);
        }
    }

    public function testPlatformFunds(): void
    {
        foreach (self::vectors()['funds'] as $c) {
            [$out, $error] = self::attempt(static fn (): bool => PayoutRule::platformFunds($c['custody'], $c['in_flight'], $c['send']));
            isset($c['error']) ? self::assertSame($c['error'], $error, $c['name']) : self::assertSame($c['allowed'], $out, $c['name']);
        }
    }
}
