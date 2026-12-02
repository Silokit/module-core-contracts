<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Readiness;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Identifier\IdType;
use SiloKit\Contracts\Time\Timestamp;

/**
 * contracts `readiness/check-result`. Evidence-based (v12.1.1 P15): Passed needs evidence; every other
 * outcome needs a reason. `detail` is shown to people and logged, so it must never hold a secret.
 */
final class CheckResult
{
    public function __construct(
        public readonly string $checkKey,
        public readonly string $providerModule,
        public readonly bool $blocking,
        public readonly CheckOutcome $outcome,
        public readonly ?string $evidenceRef,
        public readonly ?string $detail,
        public readonly Timestamp $checkedAt,
        public readonly ?Id $fixChangeId = null,
    ) {
        CheckDefinition::key($checkKey);
        CheckDefinition::module($providerModule);
        if ($outcome === CheckOutcome::Passed && ($evidenceRef === null || $evidenceRef === '')) {
            throw ContractViolation::validation("Check {$checkKey} passed without evidence.");
        }
        if ($outcome !== CheckOutcome::Passed && ($detail === null || $detail === '')) {
            throw ContractViolation::validation("Check {$checkKey} is {$outcome->value} without a reason.");
        }
        if (($evidenceRef !== null && \strlen($evidenceRef) > 200) || ($detail !== null && mb_strlen($detail) > 500)) {
            throw ContractViolation::validation('Evidence reference at most 200 characters, detail at most 500.');
        }
        if ($fixChangeId !== null && $fixChangeId->type !== IdType::Change) {
            throw ContractViolation::validation('A fix is proposed as a sensitive change.');
        }
    }

    /** The result for a check that could not run (timeout, adapter error, missing result). */
    public static function unknown(CheckDefinition $check, string $why, Timestamp $at): self
    {
        return new self($check->checkKey, $check->providerModule, $check->blocking, CheckOutcome::Unknown, null, $why, $at);
    }

    public function blocksDeploy(): bool
    {
        return $this->blocking && $this->outcome->blocks();
    }

    /** @param array<string, mixed> $c */
    public static function fromContract(array $c): self
    {
        return new self((string) $c['check_key'], (string) $c['provider_module'], (bool) $c['blocking'], CheckOutcome::from((string) $c['outcome']),
            $c['evidence_ref'] ?? null, $c['detail'] ?? null, Timestamp::parse((string) $c['checked_at']),
            isset($c['fix_change_id']) ? Id::of(IdType::Change, (string) $c['fix_change_id']) : null);
    }

    /** @return array<string, mixed> */
    public function toContract(): array
    {
        return ['check_key' => $this->checkKey, 'provider_module' => $this->providerModule, 'blocking' => $this->blocking, 'outcome' => $this->outcome->value,
            'evidence_ref' => $this->evidenceRef, 'detail' => $this->detail, 'fix_change_id' => $this->fixChangeId?->value, 'checked_at' => $this->checkedAt->toString()];
    }
}
