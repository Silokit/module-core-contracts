<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Security;

enum SignalDecision: string
{
    case Allow = 'allow';
    case RequireApproval = 'require_approval';
    case Block = 'block';
}
