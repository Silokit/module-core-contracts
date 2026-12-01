<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Module;

final class ModuleScanResult
{
    /** @param list<array<string, mixed>> $findings contract security/finding records */
    public function __construct(public readonly bool $passed, public readonly array $findings, public readonly string $reportRef)
    {
    }
}
