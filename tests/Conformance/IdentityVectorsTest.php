<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Conformance;

use SiloKit\Contracts\Communications\Recipient;
use SiloKit\Contracts\Error\ErrorCode;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Identifier\IdType;
use SiloKit\Contracts\Identifier\SiloId;
use SiloKit\Contracts\Identity\ErasureReport;
use SiloKit\Contracts\Identity\ErasureRules;
use SiloKit\Contracts\Identity\ErasureSubject;
use SiloKit\Contracts\Identity\PersonEraser;

/** ErasureRules against contracts `conformance/vectors/identity.json` (rule identity.erasure, D68). */
final class IdentityVectorsTest extends ContractsTestCase
{
    public function testErasureOrdersStatusesAndOverdue(): void
    {
        $v = self::json('conformance/vectors/identity.json');
        foreach ($v['erasure_orders'] as $c) {
            self::assertSame($c['result'], ErasureRules::order($c), $c['name']);
        }
        foreach ($v['erasure_statuses'] as $c) {
            self::assertSame($c['result'], ErasureRules::status($c['tombstones']), $c['name']);
        }
        foreach ($v['erasure_overdue'] as $c) {
            self::assertSame($c['result'], ErasureRules::overdue($c['ordered_at'], $c['now'], $c['status']), $c['name']);
        }
        self::assertSame(503, ErrorCode::ErasureUnavailable->httpStatus());
        self::assertFalse(ErrorCode::ErasureUnavailable->retryable());
    }

    public function testAReportMatchesItsSchema(): void
    {
        $subject = new ErasureSubject(Id::generate(IdType::Person), Id::generate(IdType::Tombstone), PersonEraser::SILO, SiloId::of('SILO-ZA'),
            [Id::generate(IdType::Persona)], 'za-popia-2026');
        $report = (new ErasureReport('module:storage'))->erased('storage_object', 3)->retained('storage_object', 1)->deIdentified('payee_account', 1);
        $doc = $report->toContract($subject);
        self::assertSame([['kind' => 'storage_object', 'erased' => 3, 'de_identified' => 0, 'retained' => 1],
            ['kind' => 'payee_account', 'erased' => 0, 'de_identified' => 1, 'retained' => 0]], $doc['records']);
        $schema = self::json('schemas/identity/erasure-report.schema.json');
        self::assertSame($schema['required'], array_keys($doc), 'the report has exactly the schema\'s fields');

        $this->expectException(\InvalidArgumentException::class);
        new ErasureSubject(Id::generate(IdType::Person), Id::generate(IdType::Tombstone), PersonEraser::HUB, SiloId::of('SILO-ZA'), [], 'plan');
    }

    /** Addresses reach Silo erasers only (D68, settled while building: phones erased last). */
    public function testOnlyASiloSubjectCarriesAddresses(): void
    {
        $phone = Recipient::of('whatsapp', '+27821234511');
        $silo = new ErasureSubject(Id::generate(IdType::Person), Id::generate(IdType::Tombstone), PersonEraser::SILO, SiloId::of('SILO-ZA'), [], 'plan', [$phone]);
        self::assertSame([$phone], $silo->addresses);
        self::assertSame('hub_final', PersonEraser::HUB_FINAL);
        $this->expectException(\InvalidArgumentException::class);
        new ErasureSubject(Id::generate(IdType::Person), Id::generate(IdType::Tombstone), PersonEraser::HUB, null, [], 'plan', [$phone]);
    }
}
