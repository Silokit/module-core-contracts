<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SiloKit\Contracts\Error\ErrorCode;
use SiloKit\Contracts\Error\SiloKitException;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Identifier\IdType;
use SiloKit\Contracts\Policy\Effect;
use SiloKit\Contracts\Policy\PolicyDecision;
use SiloKit\Contracts\Policy\Viewer;

/** D71, rule policy.field-disclosure: the viewer's relation and what a decision discloses. */
final class FieldDisclosureTest extends TestCase
{
    public function testAViewersRelationIsLowerSnakeCase(): void
    {
        self::assertSame('pickup_runner', (new Viewer('pickup_runner'))->relation);
        foreach (['', 'x', 'Runner', 'pickup-runner', str_repeat('a', 33)] as $bad) {
            try {
                new Viewer($bad);
                self::fail("'{$bad}' was accepted");
            } catch (SiloKitException $e) {
                self::assertSame(ErrorCode::ValidationFailed, $e->errorCode);
            }
        }
    }

    public function testWhatADecisionDiscloses(): void
    {
        $id = Id::generate(IdType::Decision);
        $listed = new PolicyDecision($id, Effect::Allow, ['p3'], 'allow_rule_matched', '1.0.0', ['label', 'receiver_name']);
        self::assertTrue($listed->discloses('label'));
        self::assertFalse($listed->discloses('value'));
        $allBut = new PolicyDecision($id, Effect::Allow, ['p6', 'p7'], 'allow_rule_matched', '1.0.0', null, ['code']);
        self::assertTrue($allBut->discloses('value'));
        self::assertFalse($allBut->discloses('code'));
        self::assertFalse((new PolicyDecision($id, Effect::Deny, [], 'no_matching_allow', '1.0.0'))->discloses('label'));
        self::assertSame(403, ErrorCode::FieldWithheld->httpStatus());
        self::assertFalse(ErrorCode::FieldWithheld->retryable());
    }
}
