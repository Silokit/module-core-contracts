<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SiloKit\Contracts\Context\AuthenticationAssurance;
use SiloKit\Contracts\Context\InitiatedVia;
use SiloKit\Contracts\Context\Principal;
use SiloKit\Contracts\Context\RiskLevel;
use SiloKit\Contracts\Context\SecurityContext;
use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Identifier\IdType;
use SiloKit\Contracts\Identifier\SiloId;

/** D64, rule policy.initiated-via. */
final class InitiatedViaTest extends TestCase
{
    public function testDirectIsTheDefaultAndIsLeftOutOfTheContract(): void
    {
        $s = new SecurityContext('192.0.2.10', null, AuthenticationAssurance::PhishingResistant, RiskLevel::Low);
        self::assertSame(InitiatedVia::Direct, $s->initiatedVia);
        self::assertSame(['ip' => '192.0.2.10', 'device_id' => null, 'authentication_assurance' => 'phishing_resistant', 'risk_level' => 'low'],
            $s->toContract(), 'records made before D64 hash the same');
        self::assertSame('assistant', $s->withInitiatedVia(InitiatedVia::Assistant)->toContract()['initiated_via']);
    }

    public function testViaAssistantChangesOnlyTheSecurityContext(): void
    {
        $c = new SiloContext(SiloId::of('SILO-RANKINI-ZA'), Principal::persona(Id::generate(IdType::Person), Id::generate(IdType::Persona)),
            Id::generate(IdType::Request), Id::generate(IdType::Correlation),
            new SecurityContext(null, 'dev-1', AuthenticationAssurance::PhishingResistant, RiskLevel::Low), ['operator_admin'], 'za', new \DateTimeImmutable());
        $a = $c->viaAssistant();
        self::assertSame(InitiatedVia::Assistant, $a->security->initiatedVia);
        self::assertSame(InitiatedVia::Direct, $c->security->initiatedVia, 'the original is untouched');
        self::assertSame([$c->siloId, $c->principal, $c->requestId, $c->roles, 'dev-1', AuthenticationAssurance::PhishingResistant],
            [$a->siloId, $a->principal, $a->requestId, $a->roles, $a->security->deviceId, $a->security->assurance]);
    }
}
