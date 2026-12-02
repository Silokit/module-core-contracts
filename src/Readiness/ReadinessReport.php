<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Readiness;

use SiloKit\Contracts\Deployment\Environment;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Identifier\IdType;
use SiloKit\Contracts\Identifier\SiloId;
use SiloKit\Contracts\Json\CanonicalJson;
use SiloKit\Contracts\Time\Timestamp;

/**
 * contracts `readiness/report`. The verdict is derived from the results, never supplied: a report can't
 * say ready while a blocking check failed or could not run. Loading a report verifies its verdict and its
 * digest, so an edited report is refused (rules readiness.binding, readiness.unknown).
 */
final class ReadinessReport
{
    public const GENERATED_BY = 'readiness-runner';

    /** @param list<CheckResult> $results */
    private function __construct(
        public readonly Id $reportId,
        public readonly ReadinessTarget $target,
        public readonly array $results,
        public readonly Timestamp $generatedAt,
        public readonly Timestamp $expiresAt,
        public readonly Id $auditId,
    ) {
        if ($reportId->type !== IdType::ReadinessReport || $auditId->type !== IdType::Audit) {
            throw ContractViolation::validation('A report has a readiness-report id and an audit id.');
        }
        if ($results === [] || !array_is_list($results)) {
            throw ContractViolation::validation('A readiness report has at least one result.');
        }
        foreach ($results as $result) {
            if (!$result instanceof CheckResult) {
                throw ContractViolation::validation('Results must be CheckResult values.');
            }
        }
        if ($expiresAt->value <= $generatedAt->value) {
            throw ContractViolation::validation('A report expires after it is generated.');
        }
    }

    /** @param list<CheckResult> $results */
    public static function issue(Id $reportId, ReadinessTarget $target, array $results, Timestamp $generatedAt, Timestamp $expiresAt, Id $auditId): self
    {
        return new self($reportId, $target, $results, $generatedAt, $expiresAt, $auditId);
    }

    public function ready(): bool
    {
        return $this->blockingFailures() === [];
    }

    /** @return list<string> keys of blocking checks that failed or could not run */
    public function blockingFailures(): array
    {
        return array_values(array_map(static fn (CheckResult $r): string => $r->checkKey,
            array_filter($this->results, static fn (CheckResult $r): bool => $r->blocksDeploy())));
    }

    /** Whether this report lets a deploy of exactly $target start at $now. */
    public function permits(ReadinessTarget $target, Timestamp $now): bool
    {
        return $this->ready() && $this->target->equals($target) && $now->value < $this->expiresAt->value && $now->value >= $this->generatedAt->value;
    }

    /** @return array<string, mixed> */
    public function toContract(): array
    {
        $body = $this->body();

        return $body + ['report_digest' => CanonicalJson::digest($body)];
    }

    /** @param array<string, mixed> $c */
    public static function fromContract(array $c): self
    {
        if (($c['generated_by'] ?? null) !== self::GENERATED_BY) {
            throw ContractViolation::validation('Readiness reports are written only by the readiness runner.');
        }
        $report = new self(Id::of(IdType::ReadinessReport, (string) $c['report_id']),
            new ReadinessTarget(SiloId::of((string) $c['silo_id']), Environment::from((string) $c['environment']), (string) $c['artifact_digest']),
            array_map(static fn (array $r): CheckResult => CheckResult::fromContract($r), array_values($c['results'])),
            Timestamp::parse((string) $c['generated_at']), Timestamp::parse((string) $c['expires_at']), Id::of(IdType::Audit, (string) $c['audit_id']));
        if (($c['verdict'] ?? null) !== $report->verdict()) {
            throw ContractViolation::validation('Report verdict does not follow from its results.');
        }
        $body = $c;
        unset($body['report_digest']);
        if (!hash_equals(CanonicalJson::digest($body), (string) ($c['report_digest'] ?? ''))) {
            throw ContractViolation::validation('Report digest does not match its contents.');
        }

        return $report;
    }

    private function verdict(): string
    {
        return $this->ready() ? 'ready' : 'not_ready';
    }

    /** @return array<string, mixed> */
    private function body(): array
    {
        return ['report_id' => $this->reportId->value, 'silo_id' => $this->target->siloId->value, 'environment' => $this->target->environment->value,
            'artifact_digest' => $this->target->artifactDigest, 'verdict' => $this->verdict(),
            'results' => array_map(static fn (CheckResult $r): array => $r->toContract(), $this->results),
            'generated_by' => self::GENERATED_BY, 'generated_at' => $this->generatedAt->toString(), 'expires_at' => $this->expiresAt->toString(),
            'audit_id' => $this->auditId->value];
    }
}
