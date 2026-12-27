<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Identity;

use SiloKit\Contracts\Communications\Recipient;
use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Identifier\Id;

/**
 * What Core asks module-auth before applying a PERSON's Silo tombstone (D68, settled while building): every address
 * the PERSON was reached at, so that a Silo eraser can match what it keeps only by an address's fingerprint
 * (module-channels senders, module-communications messages sent by address). The Hub tombstone is applied first and
 * ends the PERSON's sessions; module-auth retires their phones then but deletes them, and the recovery email, only
 * at the final Hub step (PersonEraser::HUB_FINAL), once every Silo tombstone is applied.
 *
 * Asked as the operator, outside any unit of work. Core passes the answer to Silo erasers in ErasureSubject and
 * never stores or logs it. After the final step it is empty.
 */
interface ErasureAddresses
{
    /** @return list<Recipient> each phone the PERSON bound, active or retired, as sms and whatsapp; the recovery email as email */
    public function erasureAddresses(SiloContext $operator, Id $personId): array;
}
