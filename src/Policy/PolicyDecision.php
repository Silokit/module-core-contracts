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
        /** D71: null discloses every field not withheld; otherwise only these. Null for a DENY. @var list<string>|null */
        public readonly ?array $fields = null,
        /** D71: fields a matching DENY rule withholds, removed whatever $fields says. @var list<string> */
        public readonly array $withheld = [],
    ) {
    }

    /** D71: whether this decision lets the viewer see a field (rule policy.field-disclosure). */
    public function discloses(string $field): bool
    {
        return $this->allowed() && ($this->fields === null || \in_array($field, $this->fields, true)) && !\in_array($field, $this->withheld, true);
    }

    public function allowed(): bool
    {
        return $this->effect === Effect::Allow;
    }
}
