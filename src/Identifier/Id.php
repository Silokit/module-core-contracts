<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Identifier;

use SiloKit\Contracts\Error\ContractViolation;

/** An opaque identifier: type prefix + Crockford-base32 ULID (26 characters). */
final class Id implements \Stringable
{
    public const ULID_PATTERN = '[0-9A-HJKMNP-TV-Z]{26}';
    private const CROCKFORD = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    private function __construct(public readonly IdType $type, public readonly string $value)
    {
    }

    public static function of(IdType $type, string $value): self
    {
        if (preg_match('/^' . preg_quote($type->prefix(), '/') . self::ULID_PATTERN . '$/D', $value) !== 1) {
            throw ContractViolation::validation("Invalid {$type->value} identifier.");
        }

        return new self($type, $value);
    }

    /** New identifier from the current time (ms) and 80 random bits. */
    public static function generate(IdType $type, ?\DateTimeImmutable $at = null): self
    {
        $ms = (int) (($at ?? new \DateTimeImmutable())->format('Uv'));
        $time = '';
        for ($i = 0; $i < 10; ++$i) {
            $time = self::CROCKFORD[$ms % 32] . $time;
            $ms = intdiv($ms, 32);
        }
        $random = '';
        foreach (str_split(random_bytes(16)) as $byte) {
            $random .= self::CROCKFORD[\ord($byte) % 32];
        }

        return new self($type, $type->prefix() . $time . $random);
    }

    public function equals(self $other): bool
    {
        return $this->type === $other->type && $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
