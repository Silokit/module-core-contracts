<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Time;

use SiloKit\Contracts\Error\ContractViolation;

/** RFC 3339 UTC timestamp with a Z suffix and up to microsecond precision (contracts `timestamp`). */
final class Timestamp implements \Stringable
{
    public const PATTERN = '^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?Z$';

    private function __construct(public readonly \DateTimeImmutable $value)
    {
    }

    public static function parse(string $value): self
    {
        if (preg_match('/' . self::PATTERN . '/D', $value) !== 1) {
            throw ContractViolation::validation('Timestamp must be RFC 3339 UTC with a Z suffix.');
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.u\Z', str_contains($value, '.') ? $value : substr($value, 0, -1) . '.0Z', new \DateTimeZone('UTC'));
        $errors = \DateTimeImmutable::getLastErrors();
        if ($parsed === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            throw ContractViolation::validation('Timestamp is not a real date and time.');
        }

        return new self($parsed);
    }

    public static function fromDateTime(\DateTimeInterface $at): self
    {
        return new self(\DateTimeImmutable::createFromInterface($at)->setTimezone(new \DateTimeZone('UTC')));
    }

    /** Seconds when there is no fraction; otherwise microseconds with trailing zeros removed. */
    public function toString(): string
    {
        $micro = $this->value->format('u');
        $fraction = rtrim($micro, '0');

        return $this->value->format('Y-m-d\TH:i:s') . ($fraction === '' ? '' : '.' . $fraction) . 'Z';
    }

    public function __toString(): string
    {
        return $this->toString();
    }
}
