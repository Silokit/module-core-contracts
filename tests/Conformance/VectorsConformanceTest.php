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
use SiloKit\Contracts\Storage\StorageKey;
use SiloKit\Contracts\Communications\CommunicationRules;
use SiloKit\Contracts\Configuration\SettingRules;
use SiloKit\Contracts\Secrets\SecretRules;
use SiloKit\Contracts\Communications\Recipient;
use SiloKit\Contracts\Storage\StorageRules;
use SiloKit\Contracts\Storage\SubjectRef;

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

    public function testAtomicIdempotencyVectors(): void
    {
        foreach (self::json('conformance/vectors/idempotency.json')['atomic_cases'] as $case) {
            $existing = $case['existing'];
            try {
                $r = IdempotencyRule::atomicAttempt(
                    $existing === null ? null : IdempotencyStatus::from($existing['status']),
                    $existing['request_hash'] ?? null,
                    $case['incoming_hash'],
                    $case['work_succeeds'],
                );
                $got = ['outcome' => $r['outcome']->value, 'work_runs' => $r['work_runs'], 'record_after' => $r['record_after']?->value];
            } catch (SiloKitException $e) {
                $got = ['outcome' => $e->errorCode->value, 'work_runs' => false, 'record_after' => $existing['status'] ?? null];
            }
            self::assertSame(['outcome' => $case['outcome'], 'work_runs' => $case['work_runs'], 'record_after' => $case['record_after']], $got, $case['name']);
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

    public function testStorageVectors(): void
    {
        $v = self::json('conformance/vectors/storage.json');
        $outcome = static function (callable $run): array {
            try {
                return [$run(), null];
            } catch (SiloKitException $e) { // ContractViolation is one
                return [null, $e->errorCode->value];
            }
        };
        $check = static function (array $case, string $field, callable $run) use ($outcome): void {
            [$result, $error] = $outcome($run);
            isset($case['error']) ? self::assertSame($case['error'], $error, $case['name']) : self::assertSame($case[$field], $result, $case['name']);
        };
        $ts = static fn (?string $t): ?Timestamp => $t === null ? null : Timestamp::parse($t);

        foreach ($v['keys'] as $case) {
            [$key, $error] = $outcome(static fn (): string => StorageKey::of($case['key'])->value);
            self::assertSame($case['valid'], $error === null, $case['name']);
        }
        foreach ($v['paths'] as $case) {
            $check($case, 'path', static fn (): string => StorageRules::path(SiloId::of($case['silo_id']), Id::of(IdType::StorageObject, $case['object_id'])));
        }
        foreach ($v['writes'] as $case) {
            $check($case, 'stored', static fn (): string => StorageRules::checkWrite($case['declared'], $case['accepted'], (string) hex2bin($case['first_bytes']), $case['size_bytes'], $case['limit_bytes']));
        }
        foreach ($v['deletes'] as $case) {
            $check($case, 'result', static fn (): string => StorageRules::delete($case['status'], $ts($case['retain_until']), Timestamp::parse($case['now'])));
        }
        foreach ($v['retention'] as $case) {
            $check($case, 'result', static fn (): string => StorageRules::extendRetention($ts($case['current']), Timestamp::parse($case['requested']), Timestamp::parse($case['now']))->toString());
        }
        self::assertSame(StorageRules::DEFAULT_SIZE_LIMIT, $v['writes'][0]['limit_bytes'], 'D44 S3 default');
    }

    public function testStorageObjectFixturesParse(): void
    {
        $object = self::json('fixtures/valid/storage__object__stored.json');
        self::assertSame($object['key'], StorageKey::of($object['key'])->value);
        self::assertSame($object['subject_ref'], SubjectRef::fromContract($object['subject_ref'])->toContract());
        self::assertSame($object['object_id'], Id::of(IdType::StorageObject, $object['object_id'])->value);
        $this->expectException(ContractViolation::class);
        StorageKey::of(self::json('fixtures/invalid/storage__key__dot-dot.json'));
    }

    public function testCommunicationsVectors(): void
    {
        $v = self::json('conformance/vectors/communications.json');
        $key = (string) hex2bin($v['fingerprint_key']);
        foreach ($v['recipients'] as $case) {
            try {
                $r = Recipient::of($case['channel'], $case['recipient']);
            } catch (ContractViolation $e) {
                self::assertSame($case['error'] ?? 'none', $e->errorCode->value, $case['name']);
                continue;
            }
            self::assertArrayNotHasKey('error', $case, $case['name']);
            self::assertSame([$case['normalised'], $case['masked'], $case['fingerprint']], [$r->value(), $r->masked(), $r->fingerprint($key)], $case['name']);
            self::assertStringNotContainsString($case['normalised'], print_r($r, true), 'dumps show only the masked form');
        }
        foreach ($v['seal_keys'] as $case) {
            self::assertSame($case['key'], bin2hex(CommunicationRules::sealKey((string) hex2bin($case['ikm']), SiloId::of($case['silo_id']))), $case['name']);
        }
        foreach ($v['associated_data'] as $case) {
            self::assertSame($case['associated_data'], CommunicationRules::associatedData($case['message']), $case['name']);
        }
        foreach ($v['caps'] as $case) {
            $today = \count(array_filter($case['admitted_at'], static fn (string $t): bool => substr($t, 0, 10) === substr($case['now'], 0, 10)));
            self::assertSame($case['admits'], CommunicationRules::capAdmits($today, $case['cap']), $case['name']);
        }
        foreach ($v['persons'] as $case) {
            try {
                CommunicationRules::assertPersonReachable($case['channel'], $case['bound_phone'], $case['holds_persona'], $case['has_written']);
                self::assertTrue($case['reachable'] ?? false, $case['name']);
            } catch (SiloKitException $e) {
                self::assertSame($case['error'] ?? 'none', $e->errorCode->value, $case['name']);
            }
        }
        foreach ($v['retries'] as $case) {
            try {
                $delay = CommunicationRules::retryDelay($case['failures']);
                self::assertArrayHasKey('delay_seconds', $case, $case['name']);
                self::assertSame($case['delay_seconds'], $delay, $case['name']);
            } catch (ContractViolation $e) {
                self::assertSame($case['error'] ?? 'none', $e->errorCode->value, $case['name']);
            }
        }
    }
    public function testConfigurationVectors(): void
    {
        $v = self::json('conformance/vectors/configuration.json');
        foreach ($v['keys'] as $case) {
            try {
                self::assertSame($case['owner'] ?? 'invalid', SettingRules::owner($case['key']), $case['name']);
            } catch (ContractViolation $e) {
                self::assertFalse($case['valid'], $case['name'] . ': ' . $e->getMessage());
            }
        }
        foreach ($v['definitions'] as $case) {
            try {
                SettingRules::checkDefinition($case['definition']);
                self::assertTrue($case['valid'], $case['name']);
            } catch (ContractViolation $e) {
                self::assertFalse($case['valid'], $case['name'] . ': ' . $e->getMessage());
            }
        }
        foreach ($v['values'] as $case) {
            $d = $v['definitions_by_key'][$case['definition']];
            try {
                self::assertSame($case['value'], SettingRules::checkValue($d, $case['value']), $case['name']);
                self::assertTrue($case['valid'], $case['name']);
            } catch (ContractViolation) {
                self::assertFalse($case['valid'], $case['name']);
            }
        }
        foreach ($v['resolutions'] as $case) {
            self::assertSame([$case['value'], $case['source']], SettingRules::resolve($v['definitions_by_key'][$case['definition']], $case['layers'], $case['scope'] ?? null), $case['name']);
        }
        foreach ($v['scope_refs'] as $case) {
            try {
                self::assertSame([$case['scope_type'] ?? 'invalid', $case['id'] ?? ''], SettingRules::scopeRef($case['ref']), $case['name']);
            } catch (ContractViolation) {
                self::assertFalse($case['valid'], $case['name']);
            }
        }
        foreach ($v['change_layers'] as $case) {
            try {
                self::assertSame($case['layer'] ?? 'error', SettingRules::changeLayer($v['definitions_by_key'][$case['definition']], $case['scope']), $case['name']);
            } catch (ContractViolation $e) {
                self::assertSame($case['error'] ?? 'none', $e->errorCode->value, $case['name']);
            }
        }
        foreach ($v['next_versions'] as $case) {
            self::assertSame($case['version'], SettingRules::nextVersion($case['history'], $case['key'], $case['scope']), $case['name']);
        }
        foreach ($v['change_digests'] as $case) {
            self::assertSame($case['digest'], SettingRules::changeDigest(SiloId::of($case['silo_id']), $case['key'], $case['value'], $case['scope'] ?? null), $case['name']);
        }
        foreach ($v['secret_keys'] as $case) {
            self::assertSame($case['key'], bin2hex(SecretRules::sealKey((string) hex2bin($case['master']), SiloId::of($case['silo_id']))), $case['name']);
        }
        foreach ($v['secret_associated_data'] as $case) {
            self::assertSame($case['associated_data'], SecretRules::associatedData($case['ref'], SiloId::of($case['silo_id']), $case['key_id']), $case['name']);
        }
        foreach ($v['secret_fingerprints'] as $case) {
            self::assertSame($case['fingerprint'], SecretRules::fingerprint((string) hex2bin($case['master']), SiloId::of($case['silo_id']), $case['value']), $case['name']);
        }
        foreach ($v['reveals'] as $case) {
            self::assertSame($case['allowed'], SecretRules::revealAllowed($case['declared'], $case['ref']), $case['name']);
        }
    }
}
