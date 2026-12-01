<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Ledger;

enum Direction: string
{
    case Debit = 'debit';
    case Credit = 'credit';
}
