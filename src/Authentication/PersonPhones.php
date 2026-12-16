<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Authentication;

use SiloKit\Contracts\Communications\Recipient;
use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Identifier\Id;

/**
 * What module-communications asks module-auth to reach a PERSON named as a message's recipient (D62, rule
 * communications.person). Both modules are SiloKit's; an application never calls it, and nothing here returns a
 * phone to one. module-communications authorizes SEND first and never stores, seals or logs the phone.
 */
interface PersonPhones
{
    /**
     * The PERSON's active bound phone as a recipient on `sms` or `whatsapp`, or null when they have none (never
     * bound, retired, erased, or no such PERSON).
     *
     * @throws \SiloKit\Contracts\Error\ContractViolation VALIDATION_FAILED for another channel or a non-PERSON id
     */
    public function phoneOf(SiloContext $context, Id $personId, string $channel): ?Recipient;

    /**
     * Whether the PERSON holds a PERSONA, in any status but erased, in the context's Silo, asked as the context's
     * principal: false when its Policy may not read PERSONAs there.
     */
    public function holdsPersona(SiloContext $context, Id $personId): bool;
}
