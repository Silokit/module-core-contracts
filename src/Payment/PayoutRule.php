<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Payment;

use SiloKit\Contracts\Error\ErrorCode;
use SiloKit\Contracts\Error\SiloKitException;

/**
 * Supplier payouts (D58, amendment v12.1.24): the rules payout.basis-once, payout.netting and payout.platform-funds,
 * exactly as contracts' reference rules.py and vectors payout.json state them. Amounts are integer minor units of one
 * currency.
 */
final class PayoutRule
{
    /** A payout in one of these holds its basis: a new request for the same basis and payee account is refused. */
    public const LIVE_STATES = ['requested', 'reserved', 'submitted', 'unknown', 'succeeded'];

    /** Platform payouts not yet ended: what they send is spoken for in custody. */
    public const IN_FLIGHT_STATES = ['requested', 'reserved', 'submitted', 'unknown'];

    private function __construct()
    {
    }

    /**
     * Rule payout.basis-once. A retried request with the same idempotency key returns its own payout before this
     * check.
     *
     * @param list<array{basis: array<string, mixed>, payee_account_id: string, status: string}> $existing the Silo's platform payouts
     * @param array{service_ref: array{ref_type: string, ref_id: string}, purpose: string} $basis
     * @throws SiloKitException PAYOUT_BASIS_PAID
     */
    public static function basisAllowed(array $existing, array $basis, string $payeeAccountId): bool
    {
        foreach ($existing as $p) {
            if (self::sameBasis($p['basis'], $basis) && $p['payee_account_id'] === $payeeAccountId && \in_array($p['status'], self::LIVE_STATES, true)) {
                throw new SiloKitException(ErrorCode::PayoutBasisPaid, 'This basis is already paid, or being paid, to this payee account.');
            }
        }

        return true;
    }

    /**
     * Rule payout.netting: the payee PERSONA's open receivables, oldest due first as given, take up to the amount.
     *
     * @param list<array{receivable_id: string, payee_persona_id: string, outstanding: int}> $receivables
     * @return array{send: int, netted: list<array{receivable_id: string, amount: int}>, provider_call: bool}
     */
    public static function net(int $amount, array $receivables, string $personaId): array
    {
        $left = $amount;
        $netted = [];
        foreach ($receivables as $r) {
            if ($r['payee_persona_id'] !== $personaId || $left === 0 || $r['outstanding'] === 0) {
                continue;
            }
            $take = min($left, $r['outstanding']);
            $left -= $take;
            $netted[] = ['receivable_id' => $r['receivable_id'], 'amount' => $take];
        }

        return ['send' => $left, 'netted' => $netted, 'provider_call' => $left > 0];
    }

    /**
     * Rule payout.platform-funds: custody less what platform payouts in flight will send must cover what this one sends.
     *
     * @throws SiloKitException INSUFFICIENT_FUNDS
     */
    public static function platformFunds(int $custody, int $inFlight, int $send): bool
    {
        if ($send < 0 || $custody - $inFlight < $send) {
            throw new SiloKitException(ErrorCode::InsufficientFunds, 'The platform balance does not cover this payout after those in flight.');
        }

        return true;
    }

    /** @param array<string, mixed> $a @param array<string, mixed> $b */
    private static function sameBasis(array $a, array $b): bool
    {
        return ($a['purpose'] ?? null) === ($b['purpose'] ?? null)
            && ($a['service_ref']['ref_type'] ?? null) === ($b['service_ref']['ref_type'] ?? null)
            && ($a['service_ref']['ref_id'] ?? null) === ($b['service_ref']['ref_id'] ?? null);
    }
}
