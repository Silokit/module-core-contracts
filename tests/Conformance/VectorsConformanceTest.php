<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Conformance;

use SiloKit\Contracts\Audit\AuditChain;
use SiloKit\Contracts\Event\EventEnvelope;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Identifier\IdType;
use SiloKit\Contracts\Identifier\SiloId;
use SiloKit\Contracts\Idempotency\Scope;
use SiloKit\Contracts\Time\Timestamp;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Error\SiloKitException;
use SiloKit\Contracts\Idempotency\IdempotencyRule;
use SiloKit\Contracts\Idempotency\IdempotencyStatus;
use SiloKit\Contracts\Idempotency\RequestFingerprint;
use SiloKit\Contracts\Json\CanonicalJson;
use SiloKit\Contracts\Ledger\Direction;
use SiloKit\Contracts\Ledger\JournalLine;
use SiloKit\Contracts\Ledger\JournalRules;
use SiloKit\Contracts\Money\Allocation;
use SiloKit\Contracts\Money\FeeRule;
use SiloKit\Contracts\Money\Money;
use SiloKit\Contracts\Money\ProductPrice;
use SiloKit\Contracts\Money\ProviderFee;
use SiloKit\Contracts\Escrow\ServiceRef;
use SiloKit\Contracts\Identity\AuthRef;

final class VectorsConformanceTest extends ContractsTestCase
{
    public function testCanonicalHashVectors(): void
    {
        $vectors = self::json('conformance/vectors/canonical-hash.json', false);
        foreach ($vectors->cases as $case) {
            $request = ['operation' => $case->operation, 'path_params' => $case->path_params, 'body' => $case->body];
            self::assertSame($case->canonical, CanonicalJson::encode($request), $case->name);
            self::assertSame($case->hash, RequestFingerprint::of($case->operation, $case->path_params, $case->body), $case->name);
        }
        foreach ($vectors->rejected_bodies as $body) {
            try {
                CanonicalJson::encode($body);
                self::fail('Floats must be rejected.');
            } catch (ContractViolation) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testIdempotencyVectors(): void
    {
        foreach (self::json('conformance/vectors/idempotency.json')['cases'] as $case) {
            $existing = $case['existing'];
            try {
                $outcome = IdempotencyRule::decide(
                    $existing === null ? null : IdempotencyStatus::from($existing['status']),
                    $existing['request_hash'] ?? null,
                    $case['incoming_hash'],
                )->value;
            } catch (SiloKitException $e) {
                $outcome = $e->errorCode->value;
            }
            self::assertSame($case['outcome'], $outcome, $case['name']);
        }
    }

    public function testLedgerBalanceVectors(): void
    {
        $vectors = self::json('conformance/vectors/ledger-balance.json');
        foreach ($vectors['cases'] as $case) {
            $error = null;
            try {
                $lines = array_map(static fn (array $l): JournalLine => new JournalLine(
                    $l['account_id'], Direction::from($l['direction']), Money::fromContract($l['amount'])), $case['lines']);
                JournalRules::assertBalanced($lines, $vectors['accounts']);
            } catch (SiloKitException $e) {
                $error = $e->errorCode->value;
            }
            self::assertSame($case['error'], $error, $case['name']);
        }
    }

    public function testFeeVectors(): void
    {
        foreach (self::json('conformance/vectors/fee-and-allocation.json')['fees'] as $case) {
            $r = $case['rule'];
            $rule = new FeeRule((int) ($r['basis_points'] ?? 0), (int) ($r['fixed'] ?? 0), isset($r['minimum']) ? (int) $r['minimum'] : null,
                isset($r['maximum']) ? (int) $r['maximum'] : null);
            [$released, $charged, $fees, $error] = [0, 0, [], null];
            try {
                foreach ($case['release_grosses'] as $gross) {
                    $fees[] = $fee = $rule->legFee($released, $charged, $gross);
                    [$released, $charged] = [$released + $gross, $charged + $fee];
                }
            } catch (ContractViolation $e) {
                $error = $e->errorCode->value;
            }
            isset($case['error']) ? self::assertSame($case['error'], $error, $case['name']) : self::assertSame($case['fees'], $fees, $case['name']);
        }
        self::assertSame(1000, FeeRule::fromContract(self::json('fixtures/valid/fee__rule__ten-percent.json'))->legFee(0, 0, 10_000));
    }

    public function testProviderFeeVectors(): void
    {
        $cases = self::json('conformance/vectors/fee-and-allocation.json')['provider_fees'];
        self::assertNotEmpty($cases);
        foreach ($cases as $case) {
            [$shares, $error] = [null, null];
            try {
                $shares = ProviderFee::legShares($case['provider_fee'], $case['funded'], $case['release_grosses'], $case['platform_fees']);
            } catch (ContractViolation $e) {
                $error = $e->errorCode->value;
            }
            isset($case['error']) ? self::assertSame($case['error'], $error, $case['name']) : self::assertSame($case['shares'], $shares, $case['name']);
        }
    }

    public function testProductPricingFollowsTheProductFixtures(): void
    {
        $chosen = ProductPrice::fromContract(self::json('fixtures/valid/order__product__payer-chosen.json'));
        self::assertTrue($chosen->payerChosen);
        $min = $chosen->price;
        self::assertTrue($min->equals($chosen->expected($min)));
        $this->expectException(ContractViolation::class);
        ProductPrice::fromContract(self::json('fixtures/invalid/order__product__fixed-with-step.json'));
    }

    public function testServiceRefsAndAuthRefsParseTheRequestFixtures(): void
    {
        $create = self::json('fixtures/valid/escrow__service-create-request__fixed-price.json');
        self::assertSame($create['service_ref'], ServiceRef::fromContract($create['service_ref'])->toContract());
        $link = self::json('fixtures/valid/identity__link-auth-ref-request__basic.json');
        self::assertSame($link['auth_ref'], AuthRef::fromContract($link['auth_ref'])->toContract());
        foreach (self::json('fixtures/valid/identity__person__active.json')['auth_refs'] as $ref) {
            self::assertSame($ref, AuthRef::fromContract($ref)->toContract());
        }
    }

    public function testAllocationVectors(): void
    {
        foreach (self::json('conformance/vectors/fee-and-allocation.json')['allocations'] as $case) {
            $shares = Allocation::largestRemainder($case['total'], $case['weights']);
            ksort($shares);
            $expected = $case['shares'];
            ksort($expected);
            self::assertSame($expected, $shares, $case['name']);
        }
    }

    public function testAuditChainVectors(): void
    {
        $vectors = self::json('conformance/vectors/audit-chain.json');
        foreach ($vectors['cases'] as $case) {
            self::assertSame($case['valid'], AuditChain::verify($case['records'], $vectors['checkpoint']), $case['name']);
        }
    }

    public function testValidMoneyFixturesParseAndRoundTrip(): void
    {
        $fixture = self::json('fixtures/valid/common__money__zar.json');
        self::assertSame($fixture, Money::fromContract($fixture)->toContract());
    }

    public function testEnvelopeRebuildsTheGoldenFixtureExactly(): void
    {
        $fixture = self::json('fixtures/valid/event__envelope__order-created.json');
        $envelope = new EventEnvelope(
            Id::of(IdType::Event, $fixture['event_id']), $fixture['event_type'], $fixture['event_version'],
            Scope::silo(SiloId::of($fixture['scope']['silo_id'])),
            $fixture['aggregate']['type'], $fixture['aggregate']['id'], $fixture['aggregate']['sequence'],
            Timestamp::parse($fixture['occurred_at']), $fixture['producer'],
            Id::of(IdType::Correlation, $fixture['correlation_id']), $fixture['causation_id'],
            Id::of(IdType::Request, $fixture['request_id']), $fixture['data'],
        );
        self::assertSame($fixture, $envelope->toContract());
    }
}
