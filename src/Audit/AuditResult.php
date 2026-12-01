<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Audit;

/** Contracts `schemas/audit/record` `result`. */
enum AuditResult: string
{
    case Success = 'success';
    case Denied = 'denied';
    case Failed = 'failed';
    case Unknown = 'unknown';
}
