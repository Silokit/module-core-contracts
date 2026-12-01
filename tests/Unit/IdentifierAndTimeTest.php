<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Identifier\IdType;
use SiloKit\Contracts\Identifier\SiloId;
use SiloKit\Contracts\Time\Timestamp;

final class IdentifierAndTimeTest extends TestCase
{
    public function testGeneratedIdsMatchTheirPatternAndSortByTime(): void
    {
        $earlier = Id::generate(IdType::Order, new \DateTimeImmutable('2026-12-01T10:00:00Z'));
        $later = Id::generate(IdType::Order, new \DateTimeImmutable('2026-12-01T10:00:01Z'));
        self::assertSame($earlier->value, Id::of(IdType::Order, $earlier->value)->value);
        self::assertLessThan(0, strcmp(substr($earlier->value, 4, 10), substr($later->value, 4, 10)));
    }

    public function testIdsRejectWrongPrefixAndAmbiguousLetters(): void
    {
        foreach (['psn_01J00000000000000000000001', 'ord_01J0000000000000000000000I', 'ord_01J00000000000000000000001x', "ord_01J00000000000000000000001\n"] as $bad) {
            try {
                Id::of(IdType::Order, $bad);
                self::fail("Accepted {$bad}");
            } catch (ContractViolation) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testSiloIds(): void
    {
        self::assertSame('SILO-MY-FAKA-ZA', (string) SiloId::of('SILO-MY-FAKA-ZA'));
        foreach (['silo-my-faka', 'SILO-', 'SILO--A', 'SILO-A-', 'SILO-' . str_repeat('A', 60), "SILO-A\n"] as $bad) {
            try {
                SiloId::of($bad);
                self::fail("Accepted {$bad}");
            } catch (ContractViolation) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testTimestamps(): void
    {
        self::assertSame('2026-11-30T12:00:00Z', Timestamp::parse('2026-11-30T12:00:00Z')->toString());
        self::assertSame('2026-11-30T12:00:00.5Z', Timestamp::parse('2026-11-30T12:00:00.500000Z')->toString());
        self::assertSame('2026-11-30T10:00:00Z', Timestamp::fromDateTime(new \DateTimeImmutable('2026-11-30T12:00:00+02:00'))->toString());
        foreach (['2026-11-30T12:00:00+00:00', '2026-11-30 12:00:00Z', '2026-02-30T12:00:00Z', '2026-11-30T25:00:00Z', '2026-11-30T12:00:00.1234567Z'] as $bad) {
            try {
                Timestamp::parse($bad);
                self::fail("Accepted {$bad}");
            } catch (ContractViolation) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
