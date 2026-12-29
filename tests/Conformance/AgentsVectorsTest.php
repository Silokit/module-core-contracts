<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Conformance;

use SiloKit\Contracts\Authentication\AgentClientStatus;
use SiloKit\Contracts\Authentication\AuthenticationRules;
use SiloKit\Contracts\Authentication\DelegationRules;
use SiloKit\Contracts\Authentication\DelegationScope;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Error\SiloKitException;
use SiloKit\Contracts\Mcp\Tool;
use SiloKit\Contracts\Mcp\ToolEffect;

/** DelegationRules, DelegationScope and Tool against contracts `agents.json`, `security/never-delegable.json` and the policy cases (D73). */
final class AgentsVectorsTest extends ContractsTestCase
{
    /** @var array<string, mixed> */
    private static array $v;

    public static function setUpBeforeClass(): void
    {
        self::$v = self::json('conformance/vectors/agents.json');
    }

    public function testTheNeverDelegableListIsTheContracts(): void
    {
        $nd = self::json('security/never-delegable.json');
        self::assertSame([$nd['resource_types'], $nd['actions'], $nd['allowed']],
            [DelegationRules::NEVER_RESOURCE_TYPES, DelegationRules::NEVER_ACTIONS, DelegationRules::ALLOWED]);
        foreach (self::$v['never_delegable'] as $c) {
            self::assertSame($c['never'], DelegationRules::neverDelegable($c['action'], $c['resource_type']), $c['name']);
        }
    }

    public function testScopes(): void
    {
        foreach (self::$v['scope_validity'] as $c) {
            try {
                new DelegationScope($c['scope']['scope'], $c['scope']['consent_text'], $c['scope']['covers']);
                $valid = true;
            } catch (ContractViolation) {
                $valid = false;
            }
            self::assertSame($c['valid'], $valid, $c['name']);
        }
    }

    public function testDelegationWindowAndLiveness(): void
    {
        $t = static fn (string $s): \DateTimeImmutable => new \DateTimeImmutable($s);
        foreach (self::$v['delegation_window'] as $c) {
            self::assertSame($c['valid'], DelegationRules::windowValid($t($c['created_at']), $t($c['expires_at'])), $c['name']);
        }
        foreach (self::$v['delegation_active'] as $c) {
            self::assertSame($c['active'], DelegationRules::active($c['revoked_at'] === null ? null : $t($c['revoked_at']), $t($c['expires_at']),
                AgentClientStatus::from($c['client_status']), $t($c['now'])), $c['name']);
        }
    }

    public function testToolRegistration(): void
    {
        $scopes = array_map(static fn (array $s): DelegationScope => new DelegationScope($s['scope'], $s['consent_text'], $s['covers']), self::$v['scopes']);
        foreach (self::$v['tool_registration'] as $c) {
            $t = $c['tool'];
            $write = $t['effect'] === 'write';
            $tool = new Tool('t', 'T', 'A tool.', ['type' => 'object'] + ($write ? ['properties' => ['request_id' => ['type' => 'string']], 'required' => ['request_id']] : []),
                ['type' => 'object'], $t['action'], $t['resource_type'], $t['scope'], ToolEffect::from($t['effect']));
            self::assertSame($c['valid'], $tool->registrable($scopes), $c['name']);
        }
    }

    public function testRefusalCodesAndAssurance(): void
    {
        foreach (self::$v['refusal_codes'] as $c) {
            self::assertSame($c['code'], DelegationRules::refusalCode($c['reason'])->value, $c['name']);
        }
        foreach (self::$v['assurance'] as $c) {
            try {
                AuthenticationRules::assuranceAdmits($c['required'], $c['actual']);
                $error = null;
            } catch (SiloKitException $e) {
                $error = $e->errorCode->value;
            }
            self::assertSame($c['error'] ?? null, $error, $c['name']);
        }
    }

    /** policy.agent-client: Core's checks before any rule, on the contracts' D73 policy cases that stop there. */
    public function testPrecheckOnThePolicyCases(): void
    {
        $checked = 0;
        foreach (self::json('conformance/vectors/policy-evaluation.json')['cases'] as $c) {
            $r = $c['request'];
            if (($r['security']['initiated_via'] ?? null) !== 'agent') {
                continue;
            }
            $d = $r['delegation'] ?? null;
            $reason = DelegationRules::precheck($d === null ? null : AgentClientStatus::from($d['client_status']), $d['covers'] ?? null, $r['action'], $r['resource_type']);
            self::assertSame(\in_array($c['reason'], ['delegation_missing', 'agent_client_blocked', 'never_delegable', 'scope_not_granted'], true) ? $c['reason'] : null,
                $reason, $c['name']);
            ++$checked;
        }
        self::assertSame(6, $checked);
    }
}
