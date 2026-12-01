<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Money;

use SiloKit\Contracts\Error\ContractViolation;

/**
 * Currency from contracts `schemas/common/currency-registry.json` (ISO 4217 minor-unit scale).
 */
final class Currency
{
    /** @var array<string, int> code => minor_unit_scale */
    public const REGISTRY = [
        'BWP' => 2, 'EUR' => 2, 'GBP' => 2, 'GHS' => 2, 'JPY' => 0, 'KES' => 2, 'MZN' => 2, 'NAD' => 2,
        'NGN' => 2, 'RWF' => 0, 'TZS' => 2, 'UGX' => 0, 'USD' => 2, 'ZAR' => 2, 'ZMW' => 2, 'ZWG' => 2,
    ];

    /** @var array<string, self> */
    private static array $instances = [];

    private function __construct(public readonly string $code, public readonly int $scale)
    {
    }

    public static function of(string $code): self
    {
        if (!isset(self::REGISTRY[$code])) {
            throw ContractViolation::validation("Unsupported currency '{$code}'.");
        }

        return self::$instances[$code] ??= new self($code, self::REGISTRY[$code]);
    }

    public function equals(self $other): bool
    {
        return $this->code === $other->code;
    }
}
