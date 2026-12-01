<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Identifier;

use SiloKit\Contracts\Error\ContractViolation;

/**
 * Silo identifier, e.g. SILO-MY-FAKA-ZA.
 * A SiloId supplied by a caller is only a *requested* Silo; it never proves authorization (spec 3.3).
 */
final class SiloId implements \Stringable
{
    public const PATTERN = '^SILO-[A-Z0-9]+(-[A-Z0-9]+)*$';
    public const MAX_LENGTH = 64;

    private function __construct(public readonly string $value)
    {
    }

    public static function of(string $value): self
    {
        if (\strlen($value) > self::MAX_LENGTH || preg_match('/' . self::PATTERN . '/D', $value) !== 1) {
            throw ContractViolation::validation('Invalid Silo identifier.');
        }

        return new self($value);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
