<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Escrow\ServiceRef;
use SiloKit\Contracts\Identity\AuthRef;
use SiloKit\Contracts\Money\Money;
use SiloKit\Contracts\Money\ProductPrice;
use SiloKit\Contracts\Money\ProviderFee;

final class AdoptionTrackValuesTest extends TestCase
{
    public function testAuthRefsAreExactAndKnowGuests(): void
    {
        $guest = AuthRef::guest('shop', 'g-77');
        self::assertTrue($guest->isGuest());
        self::assertSame(['provider' => 'app-guest:shop', 'subject' => 'g-77'], $guest->toContract());
        self::assertFalse(AuthRef::application('shop', 'g-77')->equals($guest));
        self::assertFalse(AuthRef::of('google', 'A1')->equals(AuthRef::of('google', 'a1')), 'no case folding');
    }

    /** @return iterable<string, array{string, string}> */
    public static function badAuthRefs(): iterable
    {
        yield 'empty subject' => ['app:shop', ''];
        yield 'space in subject' => ['app:shop', 'a b'];
        yield 'trailing newline in provider' => ["google\n", 'x'];
        yield 'upper-case provider' => ['Google', 'x'];
        yield 'app without id' => ['app:', 'x'];
        yield 'long subject' => ['app:shop', str_repeat('x', 201)];
    }

    #[DataProvider('badAuthRefs')]
    public function testMalformedAuthRefsAreRefused(string $provider, string $subject): void
    {
        $this->expectException(ContractViolation::class);
        AuthRef::of($provider, $subject);
    }

    public function testServiceRefsFollowTheSchema(): void
    {
        self::assertTrue(ServiceRef::of('paid_request', 'r-1')->equals(ServiceRef::of('paid_request', 'r-1')));
        self::assertSame(400, \strlen(ServiceRef::of('ab', str_repeat('é', 200))->refId), '200 code points are allowed, though 400 bytes');
        foreach ([['a', 'x'], ['Ab', 'x'], ["ab\n", 'x'], ['ab', ''], ['ab', str_repeat('x', 201)], ['ab', "\xff"]] as [$type, $id]) {
            try {
                ServiceRef::of($type, $id);
                self::fail("accepted {$type}/{$id}");
            } catch (ContractViolation) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testPayerChosenAmountsKeepToMinimumMaximumAndStep(): void
    {
        $price = ProductPrice::payerChosen(Money::of(2_000, 'ZAR'), Money::of(500_000, 'ZAR'), 500);
        self::assertSame(2_500, $price->expected(Money::of(2_500, 'ZAR'))->minor);
        self::assertSame(500_000, $price->expected(Money::of(500_000, 'ZAR'))->minor);
        foreach ([null, Money::of(1_999, 'ZAR'), Money::of(2_100, 'ZAR'), Money::of(500_500, 'ZAR')] as $bad) {
            try {
                $price->expected($bad);
                self::fail('accepted ' . ($bad?->minor ?? 'null'));
            } catch (ContractViolation) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testAFixedProductCostsItsPriceAndTakesNoChosenAmount(): void
    {
        $price = ProductPrice::fixed(Money::of(9_900, 'ZAR'));
        self::assertSame(9_900, $price->expected(null)->minor);
        $this->expectException(ContractViolation::class);
        $price->expected(Money::of(9_900, 'ZAR'));
    }

    public function testProviderFeeIsExactForEighteenDigitAmountsAndAFullReleaseCarriesAllOfIt(): void
    {
        $funded = 999_999_999_999_999_999;
        $fee = 29_000_000_000_000_000;
        self::assertSame($fee, ProviderFee::cumulative($fee, $funded, $funded));
        $half = intdiv($funded, 2);
        $shares = ProviderFee::legShares($fee, $funded, [$half, $funded - $half], [0, 0]);
        self::assertSame($fee, array_sum($shares));
        self::assertSame(0, ProviderFee::cumulative(0, 100, 100), 'no fee reported, none carried');
    }
}
