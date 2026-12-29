<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Payment;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Database\WorkTransaction;
use SiloKit\Contracts\Escrow\ServiceRef;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Idempotency\IdempotencyKey;
use SiloKit\Contracts\Money\Money;

/**
 * Collections split at the provider (D56, amendment v12.1.23; rules split.*, receivable.*, payee-account.verified).
 * The financial engine (module-ecommerce) implements it; an application's **operator** service principal drives it.
 *
 * A payee's share is the payee's money at the provider: never in custody, never in a wallet. Methods taking a
 * WorkTransaction run in the caller's unit of work and never call a provider. The others call the provider
 * outside any transaction and record the outcome in their own units of work: an outcome that is unknown is never
 * sent again. Arrays are contracts documents: payment/payee-account, payment/intent (with `split`),
 * payment/split-share, payment/refund, payment/receivable. Refusals throw; nothing is partly applied.
 */
interface SplitCollections
{
    /**
     * Creates or checks the payee's own account at the provider (rule payee-account.verified): only the
     * provider's code and a masked display are kept.
     *
     * @param array<string, string> $destination contracts payment/create-payee-account-request `destination`
     */
    public function createPayeeAccount(SiloContext $operator, Id $personaId, string $provider, Id $providerAccountId, array $destination, IdempotencyKey $key): array;

    public function payeeAccount(WorkTransaction $tx, Id $payeeAccountId): array;

    /**
     * Records a split intent for the application's own business object (rule split.plan), netting the payees'
     * open receivables (rule receivable.netting). No provider call.
     *
     * @param list<array{payee_account_id: Id, amount: Money, hold: bool}> $shares
     * @param Id|null $payerAccountId D75 P4: collect from this linked payer account (it must be linked, at the same
     *        provider and provider account); the payer approves on their own channel, no redirect. Null: checkout.
     */
    public function createIntent(WorkTransaction $tx, SiloContext $operator, ServiceRef $service, Money $amount, string $provider, Id $providerAccountId,
        array $shares, IdempotencyKey $key, ?Id $payerAccountId = null): array;

    /**
     * Starts the collection at the provider with its split. For a provider whose payer pays on the provider's own
     * page, the result carries `redirect_url`. An intent with a payer account (D75 P4) is collected by the provider's
     * push to the payer, and `redirect_url` is null.
     *
     * @param array{email?: string, return_url?: string} $payer what the provider's checkout needs
     * @return array{payment_intent_id: string, provider_reference: string, redirect_url: string|null}
     */
    public function startCollection(SiloContext $operator, Id $paymentIntentId, array $payer): array;

    /**
     * Reads the collection from the provider's API and applies it (a webhook only asks for this): a verified
     * collection posts the split journal (rule split.custody) and creates the shares.
     */
    public function verify(SiloContext $actor, Id $paymentIntentId): array;

    public function intent(WorkTransaction $tx, Id $paymentIntentId): array;

    /** @return list<array<string, mixed>> the intent's shares */
    public function shares(WorkTransaction $tx, Id $paymentIntentId): array;

    /** Releases a held share once the application's release rule is met (rule split.share-state). */
    public function release(SiloContext $operator, Id $shareId, ServiceRef $condition, IdempotencyKey $key): array;

    /**
     * Refunds part or all of a split collection with its allocation (rule split.refund): held parts are reversed
     * at the provider, settled parts are refunded from the platform's balance and opened as receivables.
     *
     * @param array<string, Money> $shareParts share id => amount
     * @param string $reason cancelled, rejected, not_delivered, dispute or other
     */
    public function refund(SiloContext $operator, Id $paymentIntentId, Money $amount, string $reason, Money $platformPart, array $shareParts, IdempotencyKey $key): array;

    /** @param string $reason direct_payment_commission, loss_recovery or other */
    public function openReceivable(WorkTransaction $tx, SiloContext $operator, Id $payeePersonaId, Money $amount, string $reason, ServiceRef $reference,
        \DateTimeImmutable $dueAt, IdempotencyKey $key): array;

    /** @return list<array<string, mixed>> the payee's receivables, oldest due first */
    public function receivables(WorkTransaction $tx, Id $payeePersonaId): array;

    /** Rule receivable.overdue: whether payouts to the payee are blocked now. */
    public function payoutsBlocked(WorkTransaction $tx, Id $payeePersonaId): bool;
}
