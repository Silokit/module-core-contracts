<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Payment;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Database\WorkTransaction;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Idempotency\IdempotencyKey;
use SiloKit\Contracts\Money\Money;

/**
 * A PERSONA's links to accounts they hold at a provider, which they pay from (D75, amendment v12.1.40; contracts
 * payment 0.6.0, payment/payer-account). The money and the balance stay at the provider: nothing here holds,
 * stores or books a balance, and nothing tops up or cashes out (P6).
 *
 * Only the PERSON acts on their own PERSONA's payer accounts (Policy CREATE, READ and UPDATE on `payer_account`),
 * never an agent (D73 AG5, money). Methods taking a SiloContext call the provider outside any database transaction
 * and record the outcome in their own unit of work; a link or a balance is taken only from the provider's API.
 * The provider's token for an account is encrypted and never returned. Arrays are payment/payer-account documents.
 */
interface PayerAccounts
{
    /**
     * P2: starts linking. The payer signs in or consents on the provider's own page; nothing is linked until
     * completeLink() has read the result from the provider's API.
     *
     * @return array{payer_account_id: string, redirect_url: string|null} redirect_url null: the link was started
     *         before with this key (open it from the payer account)
     * @throws \SiloKit\Contracts\Error\SiloKitException VALIDATION_FAILED (the provider links no payer accounts),
     *         POLICY_DENIED, REAL_MONEY_BLOCKED
     */
    public function startLink(SiloContext $person, Id $personaId, string $provider, Id $providerAccountId, string $returnUrl, IdempotencyKey $key): array;

    /**
     * P2: reads the link from the provider's API: `linked` (any other linked account of the PERSONA at the same
     * provider is unlinked), `refused`, or still `linking`. Safe to call again.
     */
    public function completeLink(SiloContext $person, Id $payerAccountId): array;

    /** @throws \SiloKit\Contracts\Error\SiloKitException RESOURCE_NOT_FOUND */
    public function payerAccount(WorkTransaction $tx, Id $payerAccountId): array;

    /** @return list<array<string, mixed>> the PERSONA's linked accounts, newest first */
    public function linked(WorkTransaction $tx, Id $personaId): array;

    /**
     * P3: the balance, read now from the provider's API; never stored, never in the Ledger. The read is audited
     * without the amount.
     *
     * @throws \SiloKit\Contracts\Error\SiloKitException VALIDATION_FAILED (not linked, or the provider reads no
     *         balance), POLICY_DENIED, PROVIDER_OUTCOME_UNKNOWN (the provider did not answer)
     */
    public function balance(SiloContext $person, Id $payerAccountId): Money;

    /** P7: the PERSON unlinks; the provider's token is deleted. Unlinking twice changes nothing. */
    public function unlink(SiloContext $person, Id $payerAccountId): array;

    /**
     * Settled while building (amendment v12.1.40 §5): how many payer accounts the Silo has, by provider and status, for
     * the application's own Admins. A count only: no PERSONA, no account, no balance. A service principal asks, never a
     * person or an agent; Policy decides COUNT on `payer_account` (not sensitive).
     *
     * @return list<array{provider: string, status: string, count: int}> ordered by provider, then status
     * @throws \SiloKit\Contracts\Error\SiloKitException POLICY_DENIED
     */
    public function counts(SiloContext $operator): array;

    /**
     * P6, P8: the provider's own top-up and cash-out links or instructions, for the application to show; null when
     * the provider links no payer accounts.
     *
     * @return array{balance_read: bool, collect: string, top_up: array{url?: string, instructions: string}|null, cash_out: array{url?: string, instructions: string}|null}|null
     */
    public function options(string $provider): ?array;
}
