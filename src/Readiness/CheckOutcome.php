<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Readiness;

/** contracts `readiness/check-result.outcome`. A check that could not run is Unknown, never Passed. */
enum CheckOutcome: string
{
    case Passed = 'passed';
    case Failed = 'failed';
    case Unknown = 'unknown';
    case NotApplicable = 'not_applicable';

    /** Whether this outcome blocks a deploy when the check is blocking (rule readiness.unknown). */
    public function blocks(): bool
    {
        return $this === self::Failed || $this === self::Unknown;
    }
}
