<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Deployment;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Identifier\Id;

/**
 * Read-only lookup of deployments (contracts deployment/deployment), implemented by module-deploy.
 * Modules that react to a deployment (module-domain's `deployment_succeeded` guard) ask here instead of
 * reading another module's tables. Returns null for an unknown deployment or one in another Silo.
 */
interface Deployments
{
    /** @return array<string, mixed>|null contracts deployment/deployment */
    public function deployment(SiloContext $context, Id $deploymentId): ?array;
}
