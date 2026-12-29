<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SiloKit\Contracts\Authentication\AgentClientStatus;
use SiloKit\Contracts\Authentication\DelegationRules;
use SiloKit\Contracts\Authentication\DelegationScope;
use SiloKit\Contracts\Context\AuthenticationAssurance;
use SiloKit\Contracts\Context\InitiatedVia;
use SiloKit\Contracts\Context\Principal;
use SiloKit\Contracts\Context\RiskLevel;
use SiloKit\Contracts\Context\SecurityContext;
use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Error\ErrorCode;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Identifier\IdType;
use SiloKit\Contracts\Identifier\SiloId;
use SiloKit\Contracts\Mcp\Tool;
use SiloKit\Contracts\Mcp\ToolEffect;
use SiloKit\Contracts\Policy\PolicyDelegation;

/** D73: an agent acting for a person, in the security context, Policy and MCP tools. */
final class AgentContextTest extends TestCase
{
    public function testForAgentChangesOnlyTheSecurityContextAndIsDelegated(): void
    {
        $c = new SiloContext(SiloId::of('SILO-RANKINI-ZA'), Principal::persona(Id::generate(IdType::Person), Id::generate(IdType::Persona)),
            Id::generate(IdType::Request), Id::generate(IdType::Correlation),
            new SecurityContext(null, 'dev-1', AuthenticationAssurance::SingleFactor, RiskLevel::Low), ['client'], 'za', new \DateTimeImmutable());
        $client = Id::generate(IdType::AgentClient);
        $delegation = Id::generate(IdType::Delegation);
        $d = new PolicyDelegation($client, $delegation, AgentClientStatus::Unverified, ['rankini:orders'], [['action' => 'READ', 'resource_type' => 'order']]);
        $a = $c->forAgent($d);
        self::assertSame($d, $a->delegation);
        self::assertNull($c->delegation);
        self::assertSame([InitiatedVia::Agent, AuthenticationAssurance::Delegated, $client, $delegation],
            [$a->security->initiatedVia, $a->security->assurance, $a->security->agentClientId, $a->security->delegationId]);
        self::assertSame([$c->principal, $c->roles, $c->siloId], [$a->principal, $a->roles, $a->siloId], 'the actor stays the person');
        self::assertSame(['ip' => null, 'device_id' => 'dev-1', 'authentication_assurance' => 'delegated', 'risk_level' => 'low', 'initiated_via' => 'agent',
            'agent_client_id' => (string) $client, 'delegation_id' => (string) $delegation], $a->security->toContract());
        self::assertSame(['ip' => null, 'device_id' => 'dev-1', 'authentication_assurance' => 'single_factor', 'risk_level' => 'low'], $c->security->toContract(),
            'a direct request hashes as before D73');
        self::assertStringStartsWith('agc_', (string) $client);
        self::assertStringStartsWith('dlg_', (string) $delegation);
    }

    public function testOnlyAnAgentRequestNamesADelegation(): void
    {
        $refused = static function (callable $make): bool {
            try {
                $make();
            } catch (ContractViolation) {
                return true;
            }

            return false;
        };
        $agc = Id::generate(IdType::AgentClient);
        $dlg = Id::generate(IdType::Delegation);
        self::assertTrue($refused(static fn () => new SecurityContext(null, null, AuthenticationAssurance::SingleFactor, RiskLevel::Low, InitiatedVia::Direct, $agc, $dlg)));
        self::assertTrue($refused(static fn () => new SecurityContext(null, null, AuthenticationAssurance::Delegated, RiskLevel::Low, InitiatedVia::Agent, $agc)));
        self::assertTrue($refused(static fn () => new SecurityContext(null, null, AuthenticationAssurance::MultiFactor, RiskLevel::Low, InitiatedVia::Agent, $agc, $dlg)),
            'an agent is never raised by a step-up');
        self::assertTrue($refused(static fn () => new SecurityContext(null, null, AuthenticationAssurance::Delegated, RiskLevel::Low)));
        self::assertTrue($refused(static fn () => new SecurityContext(null, null, AuthenticationAssurance::Delegated, RiskLevel::Low, InitiatedVia::Agent, $dlg, $agc)),
            'agc_ and dlg_ in their places');
        $agent = (new SecurityContext(null, null, AuthenticationAssurance::SingleFactor, RiskLevel::Low))->withAgent($agc, $dlg);
        $other = new PolicyDelegation(Id::generate(IdType::AgentClient), $dlg, AgentClientStatus::Verified, ['rankini:orders'], []);
        self::assertTrue($refused(static fn () => new SiloContext(SiloId::of('SILO-RANKINI-ZA'), Principal::persona(Id::generate(IdType::Person), Id::generate(IdType::Persona)),
            Id::generate(IdType::Request), Id::generate(IdType::Correlation), $agent, [], 'za', new \DateTimeImmutable(), $other)), 'the delegation the context names');
        self::assertTrue($refused(static fn () => new SiloContext(SiloId::of('SILO-RANKINI-ZA'), Principal::persona(Id::generate(IdType::Person), Id::generate(IdType::Persona)),
            Id::generate(IdType::Request), Id::generate(IdType::Correlation), $agent, [], 'za', new \DateTimeImmutable())), 'an agent context carries its delegation');
        self::assertTrue($refused(static fn () => $agent->withInitiatedVia(InitiatedVia::Direct)), 'an agent request stays one');
    }

    public function testScopesToolsAndErrors(): void
    {
        $scope = new DelegationScope('rankini:orders', 'See your orders and make food orders for you to pay',
            [['action' => 'READ', 'resource_type' => 'order'], ['action' => 'CREATE', 'resource_type' => 'order']]);
        self::assertTrue($scope->covers('CREATE', 'order'));
        try {
            new DelegationScope('rankini:pay', 'Pay for you', [['action' => 'PAY', 'resource_type' => 'order']]);
            self::fail('a scope may not cover a payment');
        } catch (ContractViolation $e) {
            self::assertStringContainsString('agents never do', $e->getMessage());
        }
        $draft = new Tool('place_food_order', 'Make a food order', 'For the person to pay on their own channel.',
            ['type' => 'object', 'properties' => ['request_id' => ['type' => 'string']], 'required' => ['request_id']], ['type' => 'object'],
            'CREATE', 'order', 'rankini:orders', ToolEffect::Write);
        self::assertTrue($draft->registrable([$scope]));
        try {
            new Tool('cancel', 'Cancel', 'No request id.', ['type' => 'object'], ['type' => 'object'], 'CANCEL', 'order', 'rankini:orders', ToolEffect::Write);
            self::fail('a write tool takes request_id');
        } catch (ContractViolation) {
        }
        self::assertSame([403, false], [ErrorCode::ScopeNotGranted->httpStatus(), ErrorCode::ScopeNotGranted->retryable()]);
        self::assertSame(ErrorCode::ScopeNotGranted, DelegationRules::refusalCode(DelegationRules::SCOPE_NOT_GRANTED));
        $d = new PolicyDelegation(Id::generate(IdType::AgentClient), Id::generate(IdType::Delegation), AgentClientStatus::Verified, ['rankini:orders'], $scope->covers);
        self::assertSame('verified', $d->toContract()['client_status']);
    }
}
