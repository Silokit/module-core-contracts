<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SiloKit\Contracts\Identifier\SiloId;
use SiloKit\Contracts\Money\Money;
use SiloKit\Contracts\Security\SecurityEvent;
use SiloKit\Contracts\Security\SecuritySignals;
use SiloKit\Contracts\Security\SignalDecision;

final class SecurityEventTest extends TestCase
{
    public function testEveryConstructorProducesItsCatalogEntry(): void
    {
        $r = new \ReflectionClass(SecurityEvent::class);
        $seen = [];
        foreach (array_filter($r->getMethods(\ReflectionMethod::IS_PUBLIC), static fn (\ReflectionMethod $m): bool => $m->isStatic()) as $m) {
            $args = array_map(static fn (\ReflectionParameter $p): mixed => match ((string) $p->getType()) {
                'SiloKit\Contracts\Money\Money' => Money::of(100, 'ZAR'),
                default => "v-{$p->getName()}",
            }, $m->getParameters());
            $event = $m->invokeArgs(null, $args);
            self::assertArrayHasKey($event->type, SecurityEvent::CATALOG);
            self::assertSame([], array_diff(SecurityEvent::CATALOG[$event->type], array_keys($event->attributes)), $m->getName());
            $seen[] = $event->type;
        }
        self::assertEqualsCanonicalizing(array_keys(SecurityEvent::CATALOG), $seen, 'one constructor per type, no orphans');
    }

    public function testOptionalAttributesAppearOnlyWhenKnownAndValuesAreBounded(): void
    {
        self::assertSame(['account' => 'acc', 'ip' => '1.2.3.4'], SecurityEvent::orderCreated('acc', '1.2.3.4')->attributes);
        self::assertSame(['account' => 'acc', 'ip' => '1.2.3.4', 'device' => 'd'], SecurityEvent::orderCreated('acc', '1.2.3.4', 'd')->attributes);
        foreach ([fn () => SecurityEvent::otpFailed('', '1.2.3.4'), fn () => SecurityEvent::loginFailed(str_repeat('a', 257), 'ip'), fn () => SecurityEvent::request('ip', ' ')] as $bad) {
            try {
                $bad();
                $accepted = true;
            } catch (\InvalidArgumentException) {
                $accepted = false;
            }
            self::assertFalse($accepted);
        }
    }

    public function testReportToPassesEverythingThrough(): void
    {
        $signals = new class () implements SecuritySignals {
            public array $calls = [];

            public function observe(string $type, ?SiloId $siloId, array $attributes, ?Money $amount = null): SignalDecision
            {
                $this->calls[] = [$type, $siloId?->value, $attributes, $amount?->minor];

                return SignalDecision::RequireApproval;
            }
        };
        self::assertSame(SignalDecision::RequireApproval, SecurityEvent::payoutRequested('per_1', Money::of(5, 'ZAR'), 'wal_1')->reportTo($signals, SiloId::of('SILO-SHOP-ZA')));
        self::assertSame([['payout_requested', 'SILO-SHOP-ZA', ['principal' => 'per_1', 'wallet' => 'wal_1'], 5]], $signals->calls);
    }
}
