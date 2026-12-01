<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Context;

use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Identifier\IdType;

/**
 * Who is acting: a PERSON through one active PERSONA, or a scoped service principal (spec 2.2, 3.4).
 * A PERSON alone is never a principal.
 */
final class Principal
{
    private function __construct(
        public readonly ?Id $personId,
        public readonly ?Id $personaId,
        public readonly ?Id $servicePrincipalId,
    ) {
    }

    public static function persona(Id $personId, Id $personaId): self
    {
        self::expect($personId, IdType::Person);
        self::expect($personaId, IdType::Persona);

        return new self($personId, $personaId, null);
    }

    public static function service(Id $servicePrincipalId): self
    {
        self::expect($servicePrincipalId, IdType::ServicePrincipal);

        return new self(null, null, $servicePrincipalId);
    }

    public function isService(): bool
    {
        return $this->servicePrincipalId !== null;
    }

    public function id(): Id
    {
        return $this->servicePrincipalId ?? $this->personaId;
    }

    private static function expect(Id $id, IdType $type): void
    {
        if ($id->type !== $type) {
            throw new \InvalidArgumentException("Expected a {$type->value} identifier.");
        }
    }
}
