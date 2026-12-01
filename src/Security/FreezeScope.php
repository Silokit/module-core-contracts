<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Security;

/** Contracts security/freeze `scope` (spec 10.2). Wider scopes cover everything inside them. */
enum FreezeScope: string
{
    case Account = 'account';
    case Wallet = 'wallet';
    case Order = 'order';
    case Silo = 'silo';
    case Platform = 'platform';
}
