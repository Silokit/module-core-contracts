<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Policy;

use SiloKit\Contracts\Identifier\Id;

final class PolicyDecision
{
    /** @param list<string> $matchedRules */
    public function __construct(
        public readonly Id $decisionId,
        public readonly Effect $effect,
        public readonly array $matchedRules,
        public readonly string $reason,
        /** Version of the policy document that decided, or null when no document applied. */
        public readonly ?string $policyVersion = null,
    ) {
    }

    public function allowed(): bool
    {
        return $this->effect === Effect::Allow;
    }
}
