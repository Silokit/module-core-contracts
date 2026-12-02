<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Readiness;

use SiloKit\Contracts\Context\SiloContext;

/**
 * The deploy side of the readiness touchpoint: read-only (rule readiness.writer). A production deploy
 * starts only when latestFor($target)?->permits($target, $now) is true, and records the report's id.
 */
interface ReadinessReports
{
    public function latestFor(SiloContext $context, ReadinessTarget $target): ?ReadinessReport;
}
