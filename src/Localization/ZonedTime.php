<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Localization;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Time\Timestamp;

/**
 * A moment with the IANA time zone to show it in (rule localization.format: the PERSON's or the Silo's,
 * never the server's). The value a message's `date` and `time` arguments take.
 */
final class ZonedTime
{
    private function __construct(public readonly Timestamp $at, public readonly string $timeZone)
    {
    }

    public static function of(Timestamp $at, string $timeZone): self
    {
        if (!\in_array($timeZone, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true) && $timeZone !== 'UTC') {
            throw ContractViolation::validation("{$timeZone} is not an IANA time zone.");
        }

        return new self($at, $timeZone);
    }
}
