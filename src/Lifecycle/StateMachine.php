<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Lifecycle;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Error\ErrorCode;

/**
 * A lifecycle from contracts `state-machines/<name>.v1.yaml`. It answers which transitions exist;
 * the caller enforces each transition's guards. Proposed transitions are excluded unless asked for.
 */
final class StateMachine
{
    /**
     * @param list<string> $states
     * @param list<string> $terminal
     * @param list<Transition> $transitions
     */
    public function __construct(
        public readonly string $name,
        public readonly string $version,
        public readonly string $initial,
        public readonly array $terminal,
        public readonly array $states,
        public readonly array $transitions,
    ) {
    }

    /** @return list<Transition> */
    public function transitionsFrom(string $state, bool $includeProposed = false): array
    {
        return array_values(array_filter(
            $this->transitions,
            static fn (Transition $t): bool => $t->from === $state && ($includeProposed || !$t->isProposed()),
        ));
    }

    public function allows(string $from, string $to, bool $includeProposed = false): bool
    {
        foreach ($this->transitionsFrom($from, $includeProposed) as $t) {
            if ($t->to === $to) {
                return true;
            }
        }

        return false;
    }

    /**
     * The transition for `$trigger` from `$from` to `$to`. The caller must then enforce its guards.
     *
     * @throws ContractViolation INVALID_TRANSITION
     */
    public function require(string $from, string $to, string $trigger, bool $includeProposed = false): Transition
    {
        foreach ($this->transitionsFrom($from, $includeProposed) as $t) {
            if ($t->to === $to && $t->trigger === $trigger) {
                return $t;
            }
        }

        throw new ContractViolation(ErrorCode::InvalidTransition, "{$this->name}: {$from} -> {$to} ({$trigger}) is not allowed.");
    }

    public function isTerminal(string $state): bool
    {
        return \in_array($state, $this->terminal, true);
    }
}
