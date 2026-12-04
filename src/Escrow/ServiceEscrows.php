<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Escrow;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Database\WorkTransaction;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Idempotency\IdempotencyKey;
use SiloKit\Contracts\Money\Money;

/**
 * Escrow for an application's own service (D41, amendment v12.1.12; rules service.*; operations
 * createServiceEscrow, recordServiceDelivery, releaseService, refundService). The financial engine
 * (module-ecommerce) implements it.
 *
 * The application's **operator** service principal drives it: it creates the escrows and records
 * delivery, releases and refunds, each under Policy (`DELIVER`, `RELEASE`, `REFUND` on `escrow`) and
 * audited (rule service.operator). Neither party can release or refund; either can open a dispute. The
 * expected amount comes from the product (Money\ProductPrice, rule service.amount); fee rule and provider
 * fee policy are pinned server-side when the escrow is created. A top-up is another escrow with the same
 * ServiceRef; all of a service's escrows are released or refunded together in one transaction, or none
 * move (rule service.together). A payer without an account is a guest PERSON with a `guest` PERSONA
 * (Identity\AuthRef::guest, rule service.payer).
 *
 * Methods run inside the caller's unit of work and never call a provider. Arrays are contracts
 * documents: escrow/escrow (with `service`), escrow/leg. Refusals throw; nothing is partly applied.
 */
interface ServiceEscrows
{
    /**
     * @param Money|null $chosenAmount only for a payer-chosen product
     * @param int $holdSeconds 0–7776000, the hold between delivery and release (rule service.hold)
     */
    public function create(WorkTransaction $tx, SiloContext $operator, ServiceRef $service, Id $payerPersonaId, Id $payeePersonaId,
        Id $productId, ?Money $chosenAmount, int $holdSeconds, \DateTimeImmutable $expiresAt, IdempotencyKey $key): array;

    /** The payer starts funding one escrow through a (test-mode) provider; HELD once the payment is verified. */
    public function startFunding(WorkTransaction $tx, SiloContext $payer, Id $escrowId, string $provider, Id $providerAccountId): array;

    /**
     * Sets `delivered_at` (server time) and `release_after` on every escrow of the service. Refused after
     * `expires_at` (rule service.expiry).
     *
     * @return list<array<string, mixed>> the escrows
     */
    public function recordDelivery(WorkTransaction $tx, SiloContext $operator, ServiceRef $service, string $deliveryRef, IdempotencyKey $key): array;

    /**
     * Releases everything held in every escrow of the service to the payee, after `release_after` and with
     * no open dispute. Platform and provider fees are applied per leg (Money\FeeRule, Money\ProviderFee).
     *
     * @return list<array<string, mixed>> the release legs
     */
    public function release(WorkTransaction $tx, SiloContext $operator, ServiceRef $service, IdempotencyKey $key): array;

    /**
     * Refunds everything held in every escrow of the service to its payer (rule provider-fee.unreturned
     * for the provider fee the provider keeps).
     *
     * @param string $reasonCode rejected, expired, withdrawn or other
     * @return list<array<string, mixed>> the refund legs
     */
    public function refund(WorkTransaction $tx, SiloContext $operator, ServiceRef $service, string $reasonCode, string $reason, IdempotencyKey $key): array;

    /** A party (payer or payee of the escrow) disputes it. Returns the dispute. */
    public function openDispute(WorkTransaction $tx, SiloContext $party, Id $escrowId, string $reason): array;

    /** @return list<array<string, mixed>> every escrow of the service in the context Silo, oldest first */
    public function escrowsOf(WorkTransaction $tx, ServiceRef $service): array;
}
