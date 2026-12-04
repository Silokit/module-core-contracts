<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Storage;

use SiloKit\Contracts\Error\ContractViolation;

/**
 * The application's name for a stored file (contracts `storage/key`; rule storage.key): lowercase
 * segments of letters, digits, `-` and `_` separated by `/`, ending in a 2–5 character extension, at
 * most 255 characters. Unique among a Silo's objects that are not deleted. Metadata only: it never
 * becomes a provider path (StorageRules::path builds that from ids).
 */
final class StorageKey implements \Stringable
{
    public const PATTERN = '^[a-z0-9_-]+(/[a-z0-9_-]+)*\.[a-z0-9]{2,5}$';
    public const MAX_LENGTH = 255;

    private function __construct(public readonly string $value)
    {
    }

    /** @throws ContractViolation VALIDATION_FAILED */
    public static function of(string $value): self
    {
        if (\strlen($value) > self::MAX_LENGTH || preg_match('#' . self::PATTERN . '#D', $value) !== 1) {
            throw ContractViolation::validation('A storage key is lowercase path segments ending in an extension, at most 255 characters.');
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
