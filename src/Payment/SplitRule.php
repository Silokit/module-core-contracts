<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Payment;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Error\ErrorCode;
use SiloKit\Contracts\Error\SiloKitException;

/**
 * Collections split at the provider (D56, amendment v12.1.23): the rules split.plan, split.share-state,
 * split.refund, receivable.netting and receivable.overdue, exactly as contracts' reference rules.py and vectors
 * split.json state them. Amounts are integer minor units of one currency.
 */
final class SplitRule
{
    public const MAX_SHARES = 10;

    private function __construct()
    {
    }

    /**
     * Rule split.plan. No shares: the whole amount is the platform's, and the declaration is not checked (D59).
     *
     * @param list<array{payee_account_id: string, amount: int, hold: bool}> $shares
     * @param array<string, array{status: string, provider_account_id: string}> $accounts by payee_account_id
     * @param array{supported: bool, max_payees: int, hold_and_release: string, provider_account_id: string}|null $declaration
     *        the adapter's split_collection, with the intent's provider account
     * @return array{platform_share: int, states: list<string>}
     * @throws SiloKitException SPLIT_NOT_SUPPORTED, PAYEE_ACCOUNT_REQUIRED, VALIDATION_FAILED
     */
    public static function plan(int $amount, array $shares, array $accounts, ?array $declaration): array
    {
        if (\count($shares) > self::MAX_SHARES || $amount <= 0) {
            throw ContractViolation::validation('A split has 0–10 shares of a positive amount.');
        }
        if ($shares === []) {
            return ['platform_share' => $amount, 'states' => []]; // platform-only (D59): nothing is split, any provider may collect it
        }
        if ($declaration === null || ($declaration['supported'] ?? false) !== true || \count($shares) > (int) $declaration['max_payees']) {
            throw new SiloKitException(ErrorCode::SplitNotSupported, 'The provider cannot split this collection.');
        }
        $seen = [];
        $total = 0;
        foreach ($shares as $s) {
            if (!\is_int($s['amount']) || $s['amount'] <= 0 || isset($seen[$s['payee_account_id']])) {
                throw ContractViolation::validation('Each share is a positive whole amount, to a distinct payee account.');
            }
            $seen[$s['payee_account_id']] = true;
            $a = $accounts[$s['payee_account_id']] ?? null;
            if ($a === null || $a['status'] !== 'verified' || $a['provider_account_id'] !== $declaration['provider_account_id']) {
                throw new SiloKitException(ErrorCode::PayeeAccountRequired, 'A share goes only to a verified payee account of this provider account.');
            }
            if ($total > PHP_INT_MAX - $s['amount']) {
                throw ContractViolation::validation('The shares are too large.');
            }
            $total += $s['amount'];
        }
        if ($total > $amount) {
            throw ContractViolation::validation('The shares exceed the amount.');
        }

        return ['platform_share' => $amount - $total,
            'states' => array_map(static fn (array $s): string => self::shareInitial((bool) $s['hold'], (string) $declaration['hold_and_release']), $shares)];
    }

    /** Rule split.share-state: held only if the share asks to and the provider holds and releases by API. */
    public static function shareInitial(bool $hold, string $holdAndRelease): string
    {
        return $hold && $holdAndRelease === 'api' ? 'held' : 'settling';
    }

    /**
     * Rule receivable.netting: each payee's open receivables (oldest due first, as given) take up to the share.
     *
     * @param list<array{payee_account_id: string, amount: int, hold: bool}> $shares
     * @param list<array{receivable_id: string, payee_persona_id: string, outstanding: int}> $receivables
     * @param array<string, string> $payees payee_account_id => persona id
     * @return array{shares: list<array{payee_account_id: string, amount: int, hold: bool}>, platform_extra: int,
     *               netted: list<array{receivable_id: string, payee_account_id: string, amount: int}>}
     */
    public static function netReceivables(array $shares, array $receivables, array $payees): array
    {
        $left = [];
        foreach ($receivables as $r) {
            $left[$r['receivable_id']] = $r['outstanding'];
        }
        [$out, $netted, $extra] = [[], [], 0];
        foreach ($shares as $s) {
            $amount = $s['amount'];
            foreach ($receivables as $r) {
                if ($r['payee_persona_id'] !== ($payees[$s['payee_account_id']] ?? null) || $amount === 0 || $left[$r['receivable_id']] === 0) {
                    continue;
                }
                $take = min($amount, $left[$r['receivable_id']]);
                $left[$r['receivable_id']] -= $take;
                $amount -= $take;
                $extra += $take;
                $netted[] = ['receivable_id' => $r['receivable_id'], 'payee_account_id' => $s['payee_account_id'], 'amount' => $take];
            }
            if ($amount > 0) {
                $out[] = ['amount' => $amount] + $s;
            }
        }

        return ['shares' => $out, 'platform_extra' => $extra, 'netted' => $netted];
    }

    /**
     * Rule split.refund.
     *
     * @param array<string, array{status: string, left: int}> $shares by share id: what is left of each
     * @param array{platform: int, shares: array<string, int>} $allocation
     * @return array<string, string> share id => reverse | receivable
     * @throws SiloKitException VALIDATION_FAILED, PROVIDER_OUTCOME_UNKNOWN, SPLIT_NOT_SUPPORTED, INVALID_TRANSITION
     */
    public static function refund(int $refund, int $refundedBefore, int $intentAmount, int $platformLeft, array $shares, array $allocation, string $refundFromSettledShare): array
    {
        if ($refund <= 0 || $refundedBefore + $refund > $intentAmount) {
            throw ContractViolation::validation('A refund is positive and never more than was paid.');
        }
        if ($allocation['platform'] < 0 || $allocation['platform'] + array_sum($allocation['shares']) !== $refund || $allocation['platform'] > $platformLeft) {
            throw ContractViolation::validation('The allocation adds up to the refund, each part within what is left.');
        }
        $out = [];
        foreach ($allocation['shares'] as $sid => $amt) {
            $s = $shares[$sid] ?? null;
            if ($s === null || $amt <= 0 || $amt > $s['left']) {
                throw ContractViolation::validation('A share part is positive and within what is left of the share.');
            }
            $out[$sid] = match ($s['status']) {
                'releasing', 'reversing' => throw new SiloKitException(ErrorCode::ProviderOutcomeUnknown, 'A share is in flight; wait for its outcome.'),
                'held' => 'reverse',
                'settling', 'settled' => $refundFromSettledShare === 'platform_balance' ? 'receivable'
                    : throw new SiloKitException(ErrorCode::SplitNotSupported, 'The provider cannot refund a settled share.'),
                default => throw new SiloKitException(ErrorCode::InvalidTransition, "A {$s['status']} share cannot be refunded."),
            };
        }

        return $out;
    }

    /** Rule receivable.overdue: past due_at plus the grace days, payouts to the payee stop. */
    public static function overdue(\DateTimeImmutable $dueAt, int $graceDays, \DateTimeImmutable $now): bool
    {
        return $now >= $dueAt->modify("+{$graceDays} days");
    }
}
