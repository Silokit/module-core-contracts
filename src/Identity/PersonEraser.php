<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Identity;

use SiloKit\Contracts\Database\WorkTransaction;

/**
 * Erases one PERSON's data that a module or an application keeps (D68 E2, rule identity.erasure). Core calls it
 * inside the unit of work that marks the tombstone applied: Hub erasers in a Hub unit of work, Silo erasers in that
 * Silo's. Core has already authorized the erasure; an eraser does not ask Policy.
 *
 * An eraser with scope HUB_FINAL runs once every tombstone of the erasure is applied, in a Hub unit of work, with a
 * Hub subject. It erases what Silo erasers still need to find the PERSON's data: module-auth keeps the PERSON's
 * phones and recovery email (retired at the Hub step) until then, for ErasureAddresses (D68, settled while building).
 *
 * Idempotent: run again after a restore, it finds nothing left or erases it again. It never throws because there is
 * nothing to erase; any exception leaves the tombstone unapplied for the next run. It deletes or de-identifies,
 * never touches ledger, escrow or audit records, and writes no personal data anywhere, its report included.
 */
interface PersonEraser
{
    public const HUB = 'hub';
    public const SILO = 'silo';
    public const HUB_FINAL = 'hub_final';

    /** `module:<name>` or `app:<application id>`, as in the report. */
    public function name(): string;

    /** self::HUB, self::SILO or self::HUB_FINAL. */
    public function scope(): string;

    public function erase(WorkTransaction $tx, ErasureSubject $subject): ErasureReport;
}
