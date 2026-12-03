<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Escrow;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Database\WorkTransaction;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Idempotency\IdempotencyKey;
use SiloKit\Contracts\Money\Money;

/**
 * How a module outside the financial engine pays for work through escrow (first user: module-gigs;
 * contracts rules gig.*). The financial engine (module-ecommerce, D31 C3) implements it.
 *
 * The port is narrow on purpose. Callers name an escrow, the gig it serves and an idempotency key; they
 * never supply evidence or assert financial facts. The engine builds release and refund evidence from
 * its own records and refuses when:
 *  - the escrow's `gig_id` is not $gigId (gig.release-binding);
 *  - the actor is not the escrow's payer (release) or payee (agreed refund);
 *  - Policy denies, a freeze applies, or money is paused after a restore.
 * Refusals throw; nothing is partly applied. All methods run inside the caller's unit of work, so a gig
 * transition and its money movement commit or roll back together (gig.approval-releases).
 *
 * Arrays are contracts documents: escrow/escrow, escrow/leg, escrow/dispute, payment/intent.
 */
interface ConditionalEscrows
{
    /** Opens the escrow for a gig: payer pays, payee is paid on release. Payer and payee differ. */
    public function open(WorkTransaction $tx, SiloContext $actor, Id $gigId, Id $payerPersonaId, Id $payeePersonaId, Money $expected): array;

    /** The payer starts funding through a (test-mode) provider. The escrow is HELD once the payment is verified. */
    public function startFunding(WorkTransaction $tx, SiloContext $payer, Id $escrowId, string $provider, Id $providerAccountId): array;

    public function escrow(WorkTransaction $tx, Id $escrowId): array;

    /** The payer approves the work: the full held amount is released to the payee. Returns the leg. */
    public function releaseForApproval(WorkTransaction $tx, SiloContext $payer, Id $escrowId, Id $gigId, IdempotencyKey $key): array;

    /** The payee agrees to return the money: the full held amount is refunded to the payer. Returns the leg. */
    public function refundByAgreement(WorkTransaction $tx, SiloContext $payee, Id $escrowId, Id $gigId, string $reason, IdempotencyKey $key): array;

    /** Either party disputes; resolution follows the financial engine's dispute rules. Returns the dispute. */
    public function openDispute(WorkTransaction $tx, SiloContext $party, Id $escrowId, Id $gigId, string $reason): array;

    /** Cancels an escrow that collected nothing (refused while a funding outcome is unknown). */
    public function cancelUnfunded(WorkTransaction $tx, SiloContext $actor, Id $escrowId, Id $gigId): array;
}
