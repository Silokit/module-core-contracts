<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Escrow;

use SiloKit\Contracts\Error\ContractViolation;

/**
 * The application's own business object a service escrow pays for (contracts `escrow/service.service_ref`,
 * D41). Opaque to SiloKit: it is matched exactly and never interpreted. Fixed once set (rule
 * service.binding); escrows sharing one are released or refunded together (rule service.together).
 */
final class ServiceRef
{
    private function __construct(public readonly string $refType, public readonly string $refId)
    {
    }

    /** @throws ContractViolation VALIDATION_FAILED */
    public static function of(string $refType, string $refId): self
    {
        if (preg_match('/^[a-z][a-z0-9_]{1,63}$/D', $refType) !== 1) {
            throw ContractViolation::validation('A service ref_type is 2–64 lowercase letters, digits or underscores, starting with a letter.');
        }
        if (preg_match('/^.{1,200}$/Dsu', $refId) !== 1) { // 1–200 code points of valid UTF-8, as JSON Schema counts
            throw ContractViolation::validation('A service ref_id is 1–200 characters.');
        }

        return new self($refType, $refId);
    }

    /** @param array<string, mixed> $c */
    public static function fromContract(array $c): self
    {
        if (!\is_string($c['ref_type'] ?? null) || !\is_string($c['ref_id'] ?? null) || \count($c) !== 2) {
            throw ContractViolation::validation('A service_ref has exactly a ref_type and a ref_id.');
        }

        return self::of($c['ref_type'], $c['ref_id']);
    }

    /** @return array{ref_type: string, ref_id: string} */
    public function toContract(): array
    {
        return ['ref_type' => $this->refType, 'ref_id' => $this->refId];
    }

    public function equals(self $other): bool
    {
        return $this->refType === $other->refType && $this->refId === $other->refId;
    }
}
