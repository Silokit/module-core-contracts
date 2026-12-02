<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Readiness;

use SiloKit\Contracts\Context\SiloContext;

/**
 * One readiness check, registered by the module that owns what it checks (D29 touchpoint). The runner
 * calls run() only for targets whose environment the definition covers. A check that cannot decide
 * returns CheckResult::unknown(); if it throws, the runner records Unknown. Checks read; they never fix.
 * A fix is proposed as a sensitive change and referenced by fixChangeId.
 */
interface ReadinessCheck
{
    public function definition(): CheckDefinition;

    public function run(SiloContext $context, ReadinessTarget $target): CheckResult;
}
