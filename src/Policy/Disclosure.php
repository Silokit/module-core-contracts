<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Policy;

use SiloKit\Contracts\Error\SiloKitException;

/**
 * Reading through Policy's field rules (D71, rule policy.field-disclosure). Core's implementation authorizes the
 * request and removes the fields the decision withholds. A withheld field is removed, never blanked. A read with a
 * viewer is audited with the relation, the viewer's PERSON and the names of the fields disclosed and withheld,
 * never their values.
 */
interface Disclosure
{
    /**
     * @param array<string, mixed> $record
     * @return array<string, mixed> the record with only the disclosed fields
     * @throws SiloKitException POLICY_DENIED or AUDIT_UNAVAILABLE
     */
    public function disclose(PolicyRequest $request, array $record): array;

    /**
     * As disclose(), but the caller needs these fields: if any is withheld it throws FIELD_WITHHELD and discloses nothing.
     *
     * @param array<string, mixed> $record
     * @param list<string> $fields
     * @return array<string, mixed>
     * @throws SiloKitException FIELD_WITHHELD, POLICY_DENIED or AUDIT_UNAVAILABLE
     */
    public function require(PolicyRequest $request, array $record, array $fields): array;
}
