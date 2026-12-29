<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Mcp;

use SiloKit\Contracts\Authentication\DelegationRules;
use SiloKit\Contracts\Authentication\DelegationScope;
use SiloKit\Contracts\Error\ContractViolation;

/**
 * Contracts `mcp/tool` (D73 MC1; rule mcp.tool-registration): a tool an application registers with `silokit/mcp`.
 * Each call is one unit of work under Policy `action` on `resourceType`; a write tool takes `request_id` and is
 * idempotent on it. A never-delegable tool, a public write, or a scope that is undeclared or doesn't cover the action
 * can't be registered.
 */
final class Tool
{
    private const NAME = '/^[a-z][a-z0-9_]{0,63}$/D';

    /**
     * @param array<string, mixed> $inputSchema JSON Schema, type object
     * @param array<string, mixed> $outputSchema JSON Schema, type object
     */
    public function __construct(
        public readonly string $name,
        public readonly string $title,
        public readonly string $description,
        public readonly array $inputSchema,
        public readonly array $outputSchema,
        public readonly string $action,
        public readonly string $resourceType,
        public readonly ?string $scope,
        public readonly ToolEffect $effect,
    ) {
        if (preg_match(self::NAME, $name) !== 1 || ($inputSchema['type'] ?? null) !== 'object' || ($outputSchema['type'] ?? null) !== 'object') {
            throw ContractViolation::validation("A tool has a lower snake case name and object input and output schemas: '{$name}'.");
        }
        if ($effect === ToolEffect::Write && (!\array_key_exists('request_id', $inputSchema['properties'] ?? [])
            || !\in_array('request_id', $inputSchema['required'] ?? [], true))) {
            throw ContractViolation::validation("Write tool {$name} takes a required request_id and is idempotent on it (D73 MC5).");
        }
    }

    /**
     * Rule mcp.tool-registration against the application's declared scopes.
     *
     * @param list<DelegationScope> $scopes
     */
    public function registrable(array $scopes): bool
    {
        if (DelegationRules::neverDelegable($this->action, $this->resourceType)) {
            return false;
        }
        if ($this->scope === null) {
            return $this->effect === ToolEffect::Read;
        }
        foreach ($scopes as $s) {
            if ($s->scope === $this->scope) {
                return $s->covers($this->action, $this->resourceType);
            }
        }

        return false;
    }

    /** @return array<string, mixed> contracts mcp/tool */
    public function toContract(): array
    {
        return ['name' => $this->name, 'title' => $this->title, 'description' => $this->description, 'input_schema' => $this->inputSchema,
            'output_schema' => $this->outputSchema, 'action' => $this->action, 'resource_type' => $this->resourceType, 'scope' => $this->scope,
            'effect' => $this->effect->value];
    }
}
