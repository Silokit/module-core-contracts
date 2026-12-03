<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Money\FeeRule;

final class FeeRuleTest extends TestCase
{
    public function testLargeAmountsDoNotOverflowAndMatchExactArithmetic(): void
    {
        $rule = new FeeRule(9_999);
        $gross = 999_999_999_999_999_999; // the largest 18-digit amount
        // 999999999999999999 × 0.9999 = 999899999999999999.0001 → half up.
        self::assertSame(999_899_999_999_999_999, $rule->cumulative($gross));
    }

    public function testMinimumAppliesToTheCumulativeFigureAndFeesNeverDrift(): void
    {
        $rule = new FeeRule(100, 0, 300);
        self::assertSame(300, $rule->legFee(0, 0, 10_000), 'minimum on the first leg');
        self::assertSame(0, $rule->legFee(10_000, 300, 10_000), '1% of 20000 is 200, still under the 300 already charged by the minimum');
        self::assertSame(100, $rule->legFee(20_000, 300, 20_000));
        self::assertSame(400, (new FeeRule(100, 0, 300))->cumulative(40_000));
    }

    public function testRefusals(): void
    {
        foreach ([fn () => new FeeRule(10_001), fn () => new FeeRule(0, -1), fn () => new FeeRule(0, 0, 10, 5),
            fn () => (new FeeRule(0, 500))->legFee(0, 0, 500), fn () => (new FeeRule(100))->legFee(0, 0, 0),
            fn () => (new FeeRule(100))->legFee(0, 999, 100)] as $i => $bad) {
            try {
                $bad();
                self::fail("case {$i} accepted");
            } catch (ContractViolation) {
                self::addToAssertionCount(1);
            }
        }
    }
}
