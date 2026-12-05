<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Secrets;

use SiloKit\Contracts\Context\SiloContext;

/**
 * The secret behind a `vault://` reference (D48 G3, G4; rule configuration.secrets). Core gives each
 * module an instance scoped to the prefixes its manifest declares under `permissions.secrets`; a
 * reference outside them is refused, whichever store holds it. Stores are tried in the configured order
 * (for example the Silo's sealed store, then the environment, then a key directory).
 *
 * Never log, return, serialize or put into an exception what reveal() gives back.
 */
interface Secrets
{
    /**
     * @param SiloContext|null $context the Silo whose sealed store to look in; null: deployment-wide stores only
     * @return string|null null when no store holds the reference
     * @throws \SiloKit\Contracts\Error\SiloKitException POLICY_DENIED outside the declared prefixes; VALIDATION_FAILED for a malformed reference
     */
    public function reveal(string $ref, ?SiloContext $context = null): ?string;
}
