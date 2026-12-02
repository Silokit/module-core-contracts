<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Conformance;

use PHPUnit\Framework\Attributes\DataProvider;
use SiloKit\Contracts\Deployment\Environment;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Readiness\CheckDefinition;
use SiloKit\Contracts\Readiness\CheckOutcome;
use SiloKit\Contracts\Readiness\CheckResult;
use SiloKit\Contracts\Readiness\ReadinessReport;

/** The D29 readiness touchpoint against the pinned contracts' schemas and golden fixtures. */
final class ReadinessConformanceTest extends ContractsTestCase
{
    public function testEnumsMatchTheSchemas(): void
    {
        $result = self::json('schemas/readiness/check-result.schema.json');
        self::assertSame($result['properties']['outcome']['enum'], array_map(static fn (CheckOutcome $o): string => $o->value, CheckOutcome::cases()));
        self::assertSame(self::json('schemas/readiness/report.schema.json')['properties']['environment']['enum'],
            array_map(static fn (Environment $e): string => $e->value, Environment::cases()));
        self::assertSame(self::json('schemas/deployment/deployment.schema.json')['properties']['environment']['enum'],
            array_map(static fn (Environment $e): string => $e->value, Environment::cases()));
        self::assertSame(self::json('schemas/readiness/report.schema.json')['properties']['generated_by']['const'], ReadinessReport::GENERATED_BY);
        self::assertSame($result['properties']['check_key']['pattern'], CheckDefinition::KEY_PATTERN);
    }

    public function testValidReportsLoadAndRebuildExactly(): void
    {
        foreach (['readiness__report__ready.json' => true, 'readiness__report__not-ready-unknown.json' => false] as $file => $ready) {
            $fixture = self::json("fixtures/valid/{$file}");
            $report = ReadinessReport::fromContract($fixture);
            self::assertSame($ready, $report->ready(), $file);
            self::assertEquals($fixture, $report->toContract(), "{$file} rebuilds with the same digest");
        }
        self::assertSame(['domain.dns_ok'], ReadinessReport::fromContract(self::json('fixtures/valid/readiness__report__not-ready-unknown.json'))->blockingFailures());
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidReports(): iterable
    {
        yield 'ready with an unknown blocker' => ['readiness__report__ready-with-unknown-blocker.json', 'verdict'];
        yield 'ready with a failed blocker' => ['readiness__report__ready-with-failed-blocker.json', 'verdict'];
        yield 'not ready without a cause' => ['readiness__report__not-ready-without-cause.json', 'verdict'];
    }

    #[DataProvider('invalidReports')]
    public function testInvalidReportsAreRefusedForTheirStatedReason(string $file, string $reason): void
    {
        $this->expectException(ContractViolation::class);
        $this->expectExceptionMessageMatches("/{$reason}/");
        ReadinessReport::fromContract(self::json("fixtures/invalid/{$file}"));
    }

    public function testPassedWithoutEvidenceIsRefused(): void
    {
        $this->expectException(ContractViolation::class);
        $this->expectExceptionMessageMatches('/without evidence/');
        CheckResult::fromContract(self::json('fixtures/invalid/readiness__check-result__passed-without-evidence.json'));
    }

    public function testCheckDefinitionFixtureRoundTrips(): void
    {
        $fixture = self::json('fixtures/valid/readiness__check-definition__dns.json');
        self::assertSame($fixture, CheckDefinition::fromContract($fixture)->toContract());
    }
}
