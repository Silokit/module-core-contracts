<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Change;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Identifier\Id;

/**
 * The `approved_change` guard for sensitive changes (v12.1.1 §11.3–11.4; contracts deployment/change,
 * rule change.digest): DNS changes, production deployments, migrations, payment configuration and
 * security policy. A change is approved for exactly the proposal it was approved on, and the approver
 * is never the proposer.
 *
 * approved() is true only when $changeId is in the context's Silo, of $type, at stage `authorized`
 * or later and not rejected, failed or rolled back, and its approval's `proposal_digest` equals
 * $proposalDigest. Implementations fail closed: if they can't tell, they throw.
 */
interface ApprovedChanges
{
    /** @param string $type contracts deployment/change type: dns, production_deployment, database_migration, payment_configuration, security_policy, configuration (D48) */
    public function approved(SiloContext $context, Id $changeId, string $type, string $proposalDigest): bool;
}
