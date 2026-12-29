<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Authentication;

use SiloKit\Contracts\Error\ContractViolation;

/**
 * Contracts `authentication/delegation-scope` (D73 AG4): a scope the application declares, the Policy actions it covers
 * and the sentence its consent page shows. A scope covering a never-delegable action can't be made (AG5).
 */
final class DelegationScope
{
    public const NAME = '/^[a-z][a-z0-9_]{0,31}:[a-z][a-z0-9_.]{0,63}$/D';
    private const ACTION = '/^[A-Z][A-Z0-9_]{1,63}$/D';
    private const RESOURCE = '/^[a-z][a-z0-9_]{0,63}$/D';

    /** @param list<array{action: string, resource_type: string}> $covers */
    public function __construct(public readonly string $scope, public readonly string $consentText, public readonly array $covers)
    {
        $length = mb_strlen($consentText);
        if (preg_match(self::NAME, $scope) !== 1 || $length < 1 || $length > 120 || $covers === []) {
            throw ContractViolation::validation("A scope is <application>:<name>, with a consent sentence of 1–120 characters and what it covers: '{$scope}'.");
        }
        foreach ($covers as $c) {
            if (preg_match(self::ACTION, $c['action']) !== 1 || preg_match(self::RESOURCE, $c['resource_type']) !== 1) {
                throw ContractViolation::validation("Scope {$scope} covers a Policy action on a resource type.");
            }
            if (DelegationRules::neverDelegable($c['action'], $c['resource_type'])) {
                throw ContractViolation::validation("Scope {$scope} would let an agent {$c['action']} {$c['resource_type']}, which agents never do (D73 AG5).");
            }
        }
    }

    public function covers(string $action, string $resourceType): bool
    {
        return \in_array(['action' => $action, 'resource_type' => $resourceType], $this->covers, true);
    }

    /** @return array{scope: string, consent_text: string, covers: list<array{action: string, resource_type: string}>} */
    public function toContract(): array
    {
        return ['scope' => $this->scope, 'consent_text' => $this->consentText, 'covers' => $this->covers];
    }
}
