<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Idempotency;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Error\ErrorCode;

/** Client-generated Idempotency-Key header (contracts `idempotency/key`). Not a credential. */
final class IdempotencyKey implements \Stringable
{
    public const PATTERN = '^[A-Za-z0-9_-]{16,128}$';

    private function __construct(public readonly string $value)
    {
    }

    /** @throws ContractViolation IDEMPOTENCY_KEY_REQUIRED when absent, VALIDATION_FAILED when malformed */
    public static function of(?string $value): self
    {
        if ($value === null || $value === '') {
            throw new ContractViolation(ErrorCode::IdempotencyKeyRequired, 'Mutations need an Idempotency-Key header.');
        }
        if (preg_match('/' . self::PATTERN . '/D', $value) !== 1) {
            throw ContractViolation::validation('Idempotency-Key must be 16–128 characters of A–Z, a–z, 0–9, "_" or "-".');
        }

        return new self($value);
    }

    /** Stored form: keys are never persisted raw. */
    public function hash(): string
    {
        return 'sha256:' . hash('sha256', $this->value);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
