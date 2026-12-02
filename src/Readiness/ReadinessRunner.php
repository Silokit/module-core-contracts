<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Readiness;

use SiloKit\Contracts\Context\SiloContext;

/**
 * Runs every registered check that applies to the target and issues an audited report (rule
 * readiness.coverage: a check with no result is Unknown). Which component implements this is an open
 * question (docs/gates-3-4-touchpoints.md §3 Q1); the interface is the same either way.
 */
interface ReadinessRunner
{
    public function run(SiloContext $context, ReadinessTarget $target): ReadinessReport;
}
