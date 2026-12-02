<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Domain;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Identifier\Id;

/**
 * The domain-connection touchpoint (D29): module-domain implements it, module-deploy calls it. Arrays
 * are contracts `domain/connection` documents. Lifecycle: state-machines/domain-connection.v1.yaml.
 *
 * Guards the implementation enforces (rules domain.connection, domain.rollback):
 *  - connect: the domain is active, the deployment succeeded, $changeId is an approved DNS change;
 *    at most one live connection per hostname and environment;
 *  - connected only with an issued certificate and the hostname serving that deployment;
 *  - repoint never disconnects. A rollback passes its own approved change.
 */
interface DomainConnections
{
    /** @return array<string, mixed> the connection, `pointing` or later */
    public function connect(SiloContext $context, Id $domainId, Id $deploymentId, Id $changeId): array;

    /**
     * Repoints every live connection on $fromDeploymentId to $toDeploymentId. A deployment may reach
     * rolled_back only after this returns with every connection `connected` to $toDeploymentId.
     *
     * @return list<array<string, mixed>>
     */
    public function repoint(SiloContext $context, Id $fromDeploymentId, Id $toDeploymentId, Id $changeId): array;

    /** @return list<array<string, mixed>> live connections serving $deploymentId */
    public function servingDeployment(SiloContext $context, Id $deploymentId): array;
}
