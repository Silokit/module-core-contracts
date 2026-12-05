<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Localization;

use SiloKit\Contracts\Money\Money;
use SiloKit\Contracts\Time\Timestamp;

/**
 * Display formatting from a pinned CLDR version (D50; rule localization.format). Money comes from integer
 * minor units with the currency registry's scale, never floating point; times are shown in an explicit IANA
 * time zone (the PERSON's or the Silo's), never the server's. Formatted text is display only and is never
 * parsed back into a value.
 */
interface Formatter
{
    /** The CLDR version the output follows, e.g. "41". */
    public function cldrVersion(): string;

    /** @throws \SiloKit\Contracts\Error\ContractViolation VALIDATION_FAILED for a negative amount (show a sign yourself) */
    public function money(Money $money, string $locale): string;

    /** @param int|string $value a non-negative integer, or its decimal string (up to 18 digits) */
    public function integer(int|string $value, string $locale): string;

    public function date(Timestamp $at, string $timeZone, string $locale): string;

    public function time(Timestamp $at, string $timeZone, string $locale): string;
}
