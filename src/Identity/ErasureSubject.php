<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Identity;

use SiloKit\Contracts\Communications\Recipient;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Identifier\IdType;
use SiloKit\Contracts\Identifier\SiloId;

/**
 * Whom an eraser erases (D68 E2): the PERSON, the tombstone being applied, its scope, and for a Silo tombstone the
 * Silo and the PERSON's PERSONAs there, whatever their status. One erasure per PERSON, so no erasure id.
 */
final class ErasureSubject
{
    /**
     * @param list<Id> $personaIds
     * @param list<Recipient> $addresses for a Silo subject, the PERSON's phones (as sms and whatsapp recipients) and
     *     recovery email that module-auth still holds (ErasureAddresses), so that a Silo eraser can match what it keeps
     *     only by an address's fingerprint. Never stored, logged or reported.
     */
    public function __construct(
        public readonly Id $personId,
        public readonly Id $tombstoneId,
        public readonly string $scope,
        public readonly ?SiloId $siloId,
        public readonly array $personaIds,
        public readonly string $retentionPlanRef,
        #[\SensitiveParameter] public readonly array $addresses = [],
    ) {
        if ($personId->type !== IdType::Person || $tombstoneId->type !== IdType::Tombstone) {
            throw new \InvalidArgumentException('An erasure subject names a PERSON and a tombstone.');
        }
        if (($scope === PersonEraser::HUB) !== ($siloId === null) || !\in_array($scope, [PersonEraser::HUB, PersonEraser::SILO], true)) {
            throw new \InvalidArgumentException('A Hub subject has no Silo; a Silo subject has one.');
        }
        foreach ($personaIds as $p) {
            if (!$p instanceof Id || $p->type !== IdType::Persona) {
                throw new \InvalidArgumentException('PERSONA ids only.');
            }
        }
        if ($scope === PersonEraser::HUB && ($personaIds !== [] || $addresses !== [])) {
            throw new \InvalidArgumentException('A Hub subject carries no PERSONAs and no addresses.');
        }
        foreach ($addresses as $a) {
            if (!$a instanceof Recipient) {
                throw new \InvalidArgumentException('Addresses are recipients.');
            }
        }
    }

    /** @return list<string> */
    public function personaValues(): array
    {
        return array_map(static fn (Id $p): string => $p->value, $this->personaIds);
    }
}
