<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SiloKit\Contracts\Deployment\Environment;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Identifier\IdType;
use SiloKit\Contracts\Identifier\SiloId;
use SiloKit\Contracts\Readiness\CheckDefinition;
use SiloKit\Contracts\Readiness\CheckOutcome;
use SiloKit\Contracts\Readiness\CheckResult;
use SiloKit\Contracts\Readiness\ReadinessReport;
use SiloKit\Contracts\Readiness\ReadinessTarget;
use SiloKit\Contracts\Time\Timestamp;

final class ReadinessTest extends TestCase
{
    private static function target(string $digestChar = 'a', Environment $env = Environment::Production, string $silo = 'SILO-A'): ReadinessTarget
    {
        return new ReadinessTarget(SiloId::of($silo), $env, 'sha256:' . str_repeat($digestChar, 64));
    }

    private static function at(string $time): Timestamp
    {
        return Timestamp::parse("2026-12-02T{$time}Z");
    }

    private static function checked(string $key, CheckOutcome $outcome, bool $blocking = true): CheckResult
    {
        return new CheckResult($key, 'module-launch', $blocking, $outcome, $outcome === CheckOutcome::Passed ? 'ev:1' : null,
            $outcome === CheckOutcome::Passed ? null : 'reason', self::at('12:00:00'));
    }

    /** @param list<CheckResult> $results */
    private static function report(array $results): ReadinessReport
    {
        return ReadinessReport::issue(Id::generate(IdType::ReadinessReport), self::target(), $results, self::at('12:00:00'), self::at('13:00:00'), Id::generate(IdType::Audit));
    }

    public function testVerdictIsDerivedAndUnknownBlocksLikeFailed(): void
    {
        self::assertTrue(self::report([self::checked('launch.legal', CheckOutcome::Passed), self::checked('launch.app_store', CheckOutcome::NotApplicable)])->ready());
        self::assertTrue(self::report([self::checked('launch.growth', CheckOutcome::Failed, blocking: false)])->ready(), 'a non-blocking failure only warns');
        foreach ([CheckOutcome::Failed, CheckOutcome::Unknown] as $outcome) {
            $report = self::report([self::checked('launch.legal', CheckOutcome::Passed), self::checked('domain.dns_ok', $outcome)]);
            self::assertFalse($report->ready(), $outcome->value);
            self::assertSame(['domain.dns_ok'], $report->blockingFailures());
            self::assertSame('not_ready', $report->toContract()['verdict']);
        }
    }

    public function testPermitsOnlyTheExactTargetBeforeExpiry(): void
    {
        $report = self::report([self::checked('launch.legal', CheckOutcome::Passed)]);
        self::assertTrue($report->permits(self::target(), self::at('12:30:00')));
        self::assertFalse($report->permits(self::target('b'), self::at('12:30:00')), 'a rebuilt artifact needs a new report');
        self::assertFalse($report->permits(self::target(env: Environment::Staging), self::at('12:30:00')));
        self::assertFalse($report->permits(self::target(silo: 'SILO-B'), self::at('12:30:00')));
        self::assertFalse($report->permits(self::target(), self::at('13:00:00')), 'expired');
        self::assertFalse($report->permits(self::target(), self::at('11:59:59')), 'not yet issued');
        self::assertFalse(self::report([self::checked('domain.dns_ok', CheckOutcome::Unknown)])->permits(self::target(), self::at('12:30:00')));
    }

    public function testRoundTripsAndRefusesTampering(): void
    {
        $contract = self::report([self::checked('launch.legal', CheckOutcome::Passed), self::checked('domain.dns_ok', CheckOutcome::Unknown)])->toContract();
        self::assertEquals($contract, ReadinessReport::fromContract($contract)->toContract());

        $flipped = $contract;
        $flipped['results'][1]['outcome'] = 'passed';
        $flipped['results'][1]['evidence_ref'] = 'forged';
        $flipped['verdict'] = 'ready';
        try {
            ReadinessReport::fromContract($flipped);
            self::fail('an edited report loaded');
        } catch (ContractViolation $e) {
            self::assertStringContainsString('digest', $e->getMessage());
        }

        $otherWriter = $contract;
        $otherWriter['generated_by'] = 'module-deploy';
        $this->expectException(ContractViolation::class);
        ReadinessReport::fromContract($otherWriter);
    }

    public function testResultsNeedEvidenceOrAReason(): void
    {
        $at = self::at('12:00:00');
        foreach ([fn () => new CheckResult('launch.legal', 'module-launch', true, CheckOutcome::Passed, null, null, $at),
            fn () => new CheckResult('launch.legal', 'module-launch', true, CheckOutcome::Unknown, null, '', $at),
            fn () => new CheckResult('Launch.Legal', 'module-launch', true, CheckOutcome::Failed, null, 'x', $at),
            fn () => new CheckResult('launch.legal', 'evil', true, CheckOutcome::Failed, null, 'x', $at),
            fn () => self::report([]),
            fn () => ReadinessReport::issue(Id::generate(IdType::ReadinessReport), self::target(), [self::checked('a.b', CheckOutcome::Passed)], $at, $at, Id::generate(IdType::Audit)),
        ] as $i => $bad) {
            try {
                $bad();
                self::fail("case {$i} accepted");
            } catch (ContractViolation) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testUnknownHelperAndDefinitionScope(): void
    {
        $check = new CheckDefinition('domain.dns_ok', 'module-domain', 'Domain resolves', true, [Environment::Staging, Environment::Production], 'Domain OK?');
        self::assertTrue($check->appliesTo(Environment::Production));
        self::assertFalse($check->appliesTo(Environment::Development));
        $unknown = CheckResult::unknown($check, 'timed out', self::at('12:00:00'));
        self::assertTrue($unknown->blocksDeploy());
        $this->expectException(ContractViolation::class);
        new CheckDefinition('domain.dns_ok', 'module-domain', 'x', true, [Environment::Staging, Environment::Staging]);
    }
}
