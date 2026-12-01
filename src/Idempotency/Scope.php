<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Idempotency;

use SiloKit\Contracts\Identifier\SiloId;

/** Hub or one-Silo scope (contracts `common/scope`, amendment F8). Never a wildcard. */
final class Scope
{
    private function __construct(public readonly ?SiloId $siloId)
    {
    }

    public static function hub(): self
    {
        return new self(null);
    }

    public static function silo(SiloId $siloId): self
    {
        return new self($siloId);
    }

    public function isHub(): bool
    {
        return $this->siloId === null;
    }

    /** @return array{type: string, silo_id?: string} */
    public function toContract(): array
    {
        return $this->siloId === null ? ['type' => 'hub'] : ['type' => 'silo', 'silo_id' => $this->siloId->value];
    }
}
