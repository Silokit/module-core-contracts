<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Conformance;

use SiloKit\Contracts\Audit\AuditResult;
use SiloKit\Contracts\Context\AuthenticationAssurance;
use SiloKit\Contracts\Context\RiskLevel;
use SiloKit\Contracts\Error\ErrorCode;
use SiloKit\Contracts\Error\ProblemDetails;
use SiloKit\Contracts\Error\SiloKitException;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Idempotency\IdempotencyKey;
use SiloKit\Contracts\Identifier\IdType;
use SiloKit\Contracts\Identifier\SiloId;
use SiloKit\Contracts\Idempotency\IdempotencyStatus;
use SiloKit\Contracts\Money\Currency;
use SiloKit\Contracts\Policy\Effect;
use SiloKit\Contracts\Security\FreezeScope;
use SiloKit\Contracts\Time\Timestamp;

final class RegistriesConformanceTest extends ContractsTestCase
{
    public function testErrorCodesMatchContractExactly(): void
    {
        $expected = array_map(
            static fn (array $e): array => [$e['code'], $e['http_status'], $e['retryable']],
            self::json('schemas/common/error-codes.json')['errors'],
        );
        $actual = array_map(static fn (ErrorCode $c): array => [$c->value, $c->httpStatus(), $c->retryable()], ErrorCode::cases());
        self::assertSame($expected, $actual);
    }

    public function testCurrencyRegistryMatches(): void
    {
        $expected = array_map(static fn (array $c): int => $c['minor_unit_scale'], self::json('schemas/common/currency-registry.json')['currencies']);
        ksort($expected);
        $actual = Currency::REGISTRY;
        ksort($actual);
        self::assertSame($expected, $actual);
    }

    public function testEveryIdentifierSchemaHasAMatchingPrefix(): void
    {
        $schemas = [];
        foreach (glob(self::dir() . '/schemas/common/id-*.schema.json') as $file) {
            $name = substr(basename($file, '.schema.json'), 3);
            $schemas[$name] = json_decode((string) file_get_contents($file), true)['pattern'];
        }
        self::assertSame(SiloId::PATTERN, $schemas['silo']);
        unset($schemas['silo']);

        $actual = [];
        foreach (IdType::cases() as $type) {
            $actual[$type->value] = '^' . $type->prefix() . '[0-9A-HJKMNP-TV-Z]{26}$';
        }
        ksort($schemas);
        ksort($actual);
        self::assertSame($schemas, $actual);
    }

    public function testSecurityContextEnumsMatch(): void
    {
        $props = self::json('schemas/common/security-context.schema.json')['properties'];
        self::assertSame($props['authentication_assurance']['enum'], array_column(AuthenticationAssurance::cases(), 'value'));
        self::assertSame($props['risk_level']['enum'], array_column(RiskLevel::cases(), 'value'));
    }

    public function testIdempotencyStatusesMatch(): void
    {
        $machine = self::yaml('state-machines/idempotency-record.v1.yaml');
        self::assertEqualsCanonicalizing($machine['states'], array_column(IdempotencyStatus::cases(), 'value'));
    }

    public function testPolicyEffectsMatchVectors(): void
    {
        $effects = array_unique(array_column(self::json('conformance/vectors/policy-evaluation.json')['rules'], 'effect'));
        self::assertEqualsCanonicalizing(array_column(Effect::cases(), 'value'), array_values($effects));
    }

    public function testAuditResultsMatch(): void
    {
        $result = self::json('schemas/audit/record.schema.json')['properties']['result'];
        self::assertSame($result['enum'], array_column(AuditResult::cases(), 'value'));
    }

    public function testTimestampPatternMatches(): void
    {
        self::assertSame(Timestamp::PATTERN, self::json('schemas/common/timestamp.schema.json')['pattern']);
    }

    public function testIdempotencyKeyPatternMatches(): void
    {
        self::assertSame(IdempotencyKey::PATTERN, self::json('schemas/idempotency/key.schema.json')['pattern']);
    }

    public function testProblemDetailsMatchTheErrorFixtureAndSchemaShape(): void
    {
        $fixture = self::json('fixtures/valid/common__error__denied.json');
        $problem = ProblemDetails::for(new SiloKitException(ErrorCode::PolicyDenied),
            Id::of(IdType::Request, $fixture['request_id']), Id::of(IdType::Correlation, $fixture['correlation_id']));
        unset($fixture['title'], $problem['title']); // titles are prose
        self::assertSame($fixture, $problem);

        $schema = self::json('schemas/common/error.schema.json');
        $internal = ProblemDetails::for(new \RuntimeException('SQLSTATE secret dsn=pgsql:password=x'),
            Id::of(IdType::Request, $fixture['request_id']), Id::of(IdType::Correlation, $fixture['correlation_id']), 'leak');
        self::assertSame('INTERNAL_ERROR', $internal['code']);
        self::assertArrayNotHasKey('detail', $internal);
        self::assertStringNotContainsString('password', json_encode($internal));
        self::assertSame([], array_diff(array_keys($internal), array_keys($schema['properties'])));
        self::assertSame([], array_diff($schema['required'], array_keys($internal)));
    }

    public function testFreezeScopesMatch(): void
    {
        self::assertSame(self::json('schemas/security/freeze.schema.json')['properties']['scope']['enum'], array_column(FreezeScope::cases(), 'value'));
        self::assertSame(self::json('schemas/security/create-freeze-request.schema.json')['properties']['scope']['enum'], array_column(FreezeScope::cases(), 'value'));
    }
}
