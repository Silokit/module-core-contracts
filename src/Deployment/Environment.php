<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Deployment;

/** contracts `deployment.environment` and `readiness` environments. */
enum Environment: string
{
    case Development = 'development';
    case Staging = 'staging';
    case Production = 'production';
}
