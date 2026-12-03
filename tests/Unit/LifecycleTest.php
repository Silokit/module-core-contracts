<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Error\ErrorCode;
use SiloKit\Contracts\Lifecycle\Machines;
use SiloKit\Contracts\Lifecycle\Transition;

final class LifecycleTest extends TestCase
{
    public function testApprovedAmendmentsAreLiveAndProposalsAreNot(): void
    {
        $escrow = Machines::get('escrow');
        self::assertTrue($escrow->allows('HELD', 'REVERSED'), 'F3 was approved on 3 Dec 2026');
        self::assertTrue($escrow->allows('DISPUTED', 'HELD'), 'F9 is an approved amendment');
        self::assertTrue((new Transition('A', 'B', 'x', 'proposed:F4'))->isProposed(), 'a proposal is never live by default');
        self::assertFalse((new Transition('A', 'B', 'x', 'amended:F3'))->isProposed());
    }

    public function testRequireReturnsGuardsAndRejectsUnknownMoves(): void
    {
        $escrow = Machines::get('escrow');
        self::assertSame(['release_evidence', 'no_active_freeze', 'sufficient_unblocked_held'],
            $escrow->require('HELD', 'RELEASE_PENDING', 'release_started')->guards);

        try {
            $escrow->require('CREATED', 'RELEASED', 'leg_succeeded');
            self::fail('Escrow cannot release before funding.');
        } catch (ContractViolation $e) {
            self::assertSame(ErrorCode::InvalidTransition, $e->errorCode);
        }
    }

    public function testTerminalStatesHaveNoLiveExits(): void
    {
        foreach (Machines::all() as $machine) {
            foreach ($machine->terminal as $state) {
                self::assertSame([], $machine->transitionsFrom($state, includeProposed: true), "{$machine->name}:{$state}");
            }
        }
    }
}
