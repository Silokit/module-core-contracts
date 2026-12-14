<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Conformance;

use SiloKit\Contracts\Error\SiloKitException;
use SiloKit\Contracts\Payment\SplitRule;

/** D56: SplitRule against contracts' vectors split.json, case by case. */
final class SplitVectorsTest extends ContractsTestCase
{
    /** @return array<string, mixed> */
    private static function vectors(): array
    {
        return self::json('conformance/vectors/split.json');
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

    public function testPlans(): void
    {
        $v = self::vectors();
        self::assertNotEmpty($v['plans']);
        foreach ($v['plans'] as $c) {
            [$out, $error] = self::attempt(static fn (): array => SplitRule::plan($c['amount'], $c['shares'], $v['accounts'], $c['declaration']));
            isset($c['error']) ? self::assertSame($c['error'], $error, $c['name'])
                : self::assertSame(['platform_share' => $c['platform_share'], 'states' => $c['states']], $out, $c['name']);
        }
    }

    public function testNetting(): void
    {
        foreach (self::vectors()['netting'] as $c) {
            $out = SplitRule::netReceivables($c['shares'], $c['receivables'], $c['payees']);
            self::assertEquals($c['out'], $out, $c['name']);
            self::assertSame(array_sum(array_column($c['shares'], 'amount')), array_sum(array_column($out['shares'], 'amount')) + $out['platform_extra'], $c['name']);
        }
    }

    public function testRefunds(): void
    {
        foreach (self::vectors()['refunds'] as $c) {
            [$out, $error] = self::attempt(static fn (): array => SplitRule::refund($c['refund'], $c['refunded_before'], $c['intent_amount'], $c['platform_left'],
                $c['shares'], $c['allocation'], $c['refund_from_settled_share']));
            isset($c['error']) ? self::assertSame($c['error'], $error, $c['name']) : self::assertSame($c['out'], $out, $c['name']);
        }
    }

    public function testOverdue(): void
    {
        foreach (self::vectors()['overdue'] as $c) {
            self::assertSame($c['overdue'], SplitRule::overdue(new \DateTimeImmutable($c['due_at']), $c['grace_days'], new \DateTimeImmutable($c['now'])), $c['name']);
        }
    }
}
