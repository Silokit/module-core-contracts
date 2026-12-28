<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Policy;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Identifier\Id;

/**
 * Who a read will be shown to (D71, rule policy.field-disclosure): the viewer's relation to the record, as the
 * application names it, and the PERSON if there is one. Policy sets attribute `viewer.relation` from it, never from
 * the caller's attributes. SiloKit can't check the relation: the application is trusted to name it truthfully.
 */
final class Viewer
{
    private const RELATION = '/^[a-z][a-z0-9_]{1,31}$/D';

    public function __construct(public readonly string $relation, public readonly ?Id $personId = null)
    {
        if (preg_match(self::RELATION, $relation) !== 1) {
            throw ContractViolation::validation("A viewer's relation is lower snake case, 2 to 32 characters: '{$relation}'.");
        }
    }
}
