<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Payment;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Database\WorkTransaction;
use SiloKit\Contracts\Escrow\ServiceRef;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Idempotency\IdempotencyKey;

/**
 * Supplier payouts: the platform pays a payee from its own money (D58, amendment v12.1.24; rules payout.supplier,
 * payout.basis-once, payout.netting, payout.platform-funds, payout.provider-call). The financial engine
 * (module-ecommerce) implements it; only the application's **operator** service principal drives it, under Policy
 * `PAY_SUPPLIER` on `payout` (sensitive).
 *
 * A payout goes to the payee's verified payee account (D56) for a **basis**: the application's business object and
 * its purpose. One live payout per Silo, basis and payee account (`PAYOUT_BASIS_PAID`); a failed or cancelled one
 * may be replaced. Open receivables of the payee are netted from it, an overdue one stops it. Methods taking a
 * WorkTransaction run in the caller's unit of work and never call a provider; the others call the provider once,
 * outside any transaction, and an outcome that is unknown is never sent again, only read. Arrays are contracts
 * documents: payment/payout, payment/create-supplier-payout-request, payment/evidence-supplier-payout,
 * payment/supplier-payout-results. Refusals throw; nothing is partly applied.
 */
interface SupplierPayouts
{
    /**
     * Reserves a supplier payout (Ledger: supplier expense and a payable). Netted to nothing, it succeeds here
     * without a provider call. A repeated idempotency key returns the same payout.
     *
     * @param array<string, mixed> $request contracts payment/create-supplier-payout-request
     * @param array<string, mixed> $evidence contracts payment/evidence-supplier-payout
     * @return array<string, mixed> contracts payment/payout (source platform)
     */
    public function request(WorkTransaction $tx, SiloContext $operator, array $request, array $evidence, IdempotencyKey $key): array;

    /**
     * Rule D58 S7: each item in its own unit of work, with its own Policy decision, evidence and key; one refusal
     * never stops another. Not atomic.
     *
     * @param array{payouts: list<array{idempotency_key: string, request: array<string, mixed>, evidence: array<string, mixed>}>} $requests
     *        contracts payment/create-supplier-payouts-request
     * @return array{results: list<array{idempotency_key: string, payout: array<string, mixed>|null, error: array{code: string, message: string}|null}>}
     */
    public function requestMany(SiloContext $operator, array $requests): array;

    /**
     * Sends a reserved payout: `submitted` commits first, then the provider is called once. Refused: failed (the
     * reservation reversed). Accepted: submitted until read. Anything else: unknown. A payout that is not reserved
     * is returned as it is, so a sweep may call this again safely.
     *
     * @return array<string, mixed> contracts payment/payout
     */
    public function send(SiloContext $operator, Id $payoutId): array;

    /**
     * Reads a submitted or unknown payout from the provider's API and applies a definite outcome; anything else
     * leaves it as it is. Never sends it again.
     *
     * @return array<string, mixed> contracts payment/payout
     */
    public function refresh(SiloContext $operator, Id $payoutId): array;

    /** @return array<string, mixed> contracts payment/payout */
    public function payout(WorkTransaction $tx, Id $payoutId): array;

    /**
     * Every payout for this basis, oldest first: what an application's sweep reads to decide whether to ask again.
     *
     * @return list<array<string, mixed>> contracts payment/payout
     */
    public function forBasis(WorkTransaction $tx, ServiceRef $serviceRef, string $purpose): array;
}
