<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Policy;

enum Effect: string
{
    case Allow = 'ALLOW';
    case Deny = 'DENY';
}
