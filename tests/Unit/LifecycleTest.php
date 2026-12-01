<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Error\ErrorCode;
use SiloKit\Contracts\Lifecycle\Machines;

final class LifecycleTest extends TestCase
{
    public function testProposedTransitionsAreOffUnlessRequested(): void
    {
        $escrow = Machines::get('escrow');
        self::assertFalse($escrow->allows('HELD', 'REVERSED'), 'F3 is only proposed');
        self::assertTrue($escrow->allows('HELD', 'REVERSED', includeProposed: true));
        self::assertTrue($escrow->allows('DISPUTED', 'HELD'), 'F9 is an approved amendment');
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
